<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Distributor;
use App\Models\Supplement;
use App\Models\SupplementScan;
use App\Services\ProductLookup;
use App\Support\Barcode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Supplement verification by FitSync QR code (FR 7) or shop barcode, and the admin registry of
 * trusted distributors and their products.
 */
class SupplementController extends Controller
{
    /**
     * Athlete scans a QR code. Result: authentic | expired |
     * unverified_distributor | unknown. Every scan is saved in the history.
     */
    public function verify(Request $request, ProductLookup $lookup): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:255']]);

        $code = self::extractCode($data['code']);
        $supplement = $code ? Supplement::with('distributor')->where('qr_code', $code)->first() : null;
        if (! $supplement && Barcode::looksLike($data['code'])) {
            return $this->verifyBarcode($request, $lookup, $data['code']);
        }
        $today = now(config('fitsync.timezone'))->toDateString();

        $result = match (true) {
            ! $supplement => 'unknown',
            $supplement->distributor?->approval_status !== 'approved' => 'unverified_distributor',
            $supplement->expiry_date->format('Y-m-d') < $today => 'expired',
            default => 'authentic',
        };

        $scan = SupplementScan::create([
            'athlete_id' => $request->user()->athlete->athlete_id,
            'supplement_id' => $supplement?->supplement_id,
            'scanned_code' => mb_substr($data['code'], 0, 255),
            'scan_date' => now(),
            'verification_result' => $result,
        ]);

        $messages = [
            'authentic' => 'Authentic product from a verified distributor.',
            'expired' => 'Warning: this product is past its expiry date. Do not use it.',
            'unverified_distributor' => 'Warning: the distributor of this product is not verified by FitSync.',
            'unknown' => 'This code is not registered on FitSync, so the product cannot be verified. Ask your pharmacist before using it.',
        ];

        return response()->json([
            'result' => $result,
            'message' => $messages[$result],
            'supplement' => $supplement?->toApiArray(),
            'scan_id' => $scan->scan_id,
            'scanned_at' => $scan->scan_date->toIso8601String(),
        ]);
    }

    /**
     * A shop barcode says which product it should be, never that this package is
     * genuine: copies carry the same barcode. Result: identified | unknown | unavailable.
     */
    private function verifyBarcode(Request $request, ProductLookup $lookup, string $raw): JsonResponse
    {
        $barcode = Barcode::normalize($raw);
        if (! $barcode) {
            throw ValidationException::withMessages(['code' => ['This barcode number is not valid. Check the digits or take another photo.']]);
        }

        $registered = Supplement::with('distributor')->where('barcode', $barcode)->latest('supplement_id')->get();
        $product = $lookup->find($barcode);

        if (! $product && $registered->isNotEmpty()) {
            $first = $registered->first();
            $product = ['name' => $first->name, 'brand' => $first->brand, 'quantity' => null, 'ingredients' => null,
                'image_urls' => [], 'off_market' => false, 'source' => 'FitSync', 'source_url' => null];
        }

        $result = match (true) {
            is_array($product) => 'identified',
            $product === false => 'unavailable',
            default => 'unknown',
        };

        // Nothing was learned when the databases are down, so it is not saved.
        $scan = $result === 'unavailable' ? null : SupplementScan::create([
            'athlete_id' => $request->user()->athlete->athlete_id,
            'scanned_code' => $barcode,
            'product_name' => $product['name'] ?? null,
            'product_brand' => $product['brand'] ?? null,
            'scan_date' => now(),
            'verification_result' => $result,
        ]);

        return response()->json([
            'result' => $result,
            'message' => [
                'identified' => 'We found the product for this barcode. Now compare it with the package in your hand.',
                'unknown' => 'No product is known for this barcode. Some real products are missing from the databases, so ask your pharmacist before using it.',
                'unavailable' => 'The product databases cannot be reached right now. Try again in a minute.',
            ][$result],
            'supplement' => null,
            'product' => $product ? $product + ['barcode' => $barcode] : null,
            // Approved distributors that registered this product on FitSync.
            'sellers' => $registered->pluck('distributor')->filter(fn ($d) => $d?->approval_status === 'approved')->pluck('name')->unique()->values(),
            'scan_id' => $scan?->scan_id,
            'scanned_at' => $scan?->scan_date->toIso8601String(),
        ]);
    }

    /** The athlete's own look at the package after a barcode scan. */
    public function saveChecks(Request $request, string $id): JsonResponse
    {
        $data = $request->validate([
            'matches' => ['required', 'boolean'],
            'sealed' => ['required', 'boolean'],
            'batch' => ['required', 'boolean'],
            'expiry_date' => ['present', 'nullable', 'date_format:Y-m-d'], // null: none printed
        ]);
        $scan = $request->user()->athlete->supplementScans()
            ->whereIn('verification_result', ['identified', 'checks_passed', 'checks_failed'])
            ->findOrFail($id);

        $today = now(config('fitsync.timezone'))->toDateString();
        $problems = array_keys(array_filter([
            'matches' => ! $data['matches'],
            'sealed' => ! $data['sealed'],
            'batch' => ! $data['batch'],
            'no_expiry' => ! $data['expiry_date'],
            'expired' => $data['expiry_date'] && $data['expiry_date'] < $today,
        ]));
        $scan->update(['verification_result' => $problems ? 'checks_failed' : 'checks_passed']);

        return response()->json(['result' => $scan->verification_result, 'problems' => $problems]);
    }

    public function history(Request $request): JsonResponse
    {
        $scans = $request->user()->athlete->supplementScans()
            ->with('supplement.distributor')
            ->latest('scan_date')
            ->limit(100)
            ->get();

        return response()->json(['data' => $scans->map(fn (SupplementScan $s) => [
            'scan_id' => $s->scan_id,
            'scanned_code' => $s->scanned_code,
            'product_name' => $s->supplement?->name ?? $s->product_name,
            'product_brand' => $s->supplement?->brand ?? $s->product_brand,
            'scan_date' => $s->scan_date->toIso8601String(),
            'verification_result' => $s->verification_result,
            'supplement' => $s->supplement?->toApiArray(),
        ])->values()]);
    }

    /** QR content may be the bare code or a link ending with it. */
    public static function extractCode(string $raw): ?string
    {
        $raw = trim($raw);

        if (preg_match('/(FS-SUP-[A-Z0-9]{16})/i', $raw, $m)) {
            return strtoupper($m[1]);
        }

        return $raw === '' ? null : $raw;
    }

    private static function barcodeRule(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) {
            if (! Barcode::normalize((string) $value)) {
                $fail('This barcode number is not valid. Check the digits or take another photo.');
            }
        };
    }

    public static function newCode(): string
    {
        do {
            $code = 'FS-SUP-'.strtoupper(Str::random(16));
        } while (Supplement::where('qr_code', $code)->exists());

        return $code;
    }

    // ------------------------------------------------------------- admin

    public function distributors(): JsonResponse
    {
        return response()->json([
            'data' => Distributor::withCount('supplements')->orderBy('name')->get(),
        ]);
    }

    public function storeDistributor(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'contact_info' => ['nullable', 'string', 'max:255'],
            'approval_status' => ['sometimes', Rule::in(['pending', 'approved', 'rejected'])],
        ]);

        $distributor = Distributor::create($data + ['approval_status' => 'pending']);

        return response()->json(['message' => 'Distributor added.', 'data' => $distributor], 201);
    }

    public function updateDistributor(Request $request, string $id): JsonResponse
    {
        $distributor = Distributor::findOrFail($id);

        $distributor->update($request->validate([
            'name' => ['sometimes', 'string', 'max:150'],
            'contact_info' => ['sometimes', 'nullable', 'string', 'max:255'],
            'approval_status' => ['sometimes', Rule::in(['pending', 'approved', 'rejected'])],
        ]));

        return response()->json(['message' => 'Distributor updated.', 'data' => $distributor]);
    }

    public function supplements(Request $request): JsonResponse
    {
        $data = $request->validate(['distributor_id' => ['sometimes', 'integer']]);

        $items = Supplement::with('distributor')
            ->when(isset($data['distributor_id']), fn ($q) => $q->where('distributor_id', $data['distributor_id']))
            ->withCount('scans')
            ->latest('supplement_id')
            ->get();

        return response()->json(['data' => $items->map(fn (Supplement $s) => $s->toApiArray(withCode: true) + [
            'scans_count' => $s->scans_count,
        ])->values()]);
    }

    public function storeSupplement(Request $request): JsonResponse
    {
        $data = $request->validate([
            'distributor_id' => ['required', 'integer', Rule::exists('distributors', 'distributor_id')],
            'name' => ['required', 'string', 'max:150'],
            'brand' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'max:60'],
            'batch_number' => ['nullable', 'string', 'max:60'],
            'barcode' => ['sometimes', 'nullable', 'string', 'max:20', self::barcodeRule()],
            'expiry_date' => ['required', 'date_format:Y-m-d'],
        ]);
        $data['barcode'] = Barcode::normalize($data['barcode'] ?? '');

        $supplement = Supplement::create($data + [
            'qr_code' => self::newCode(),
            'registered_by_user_id' => $request->user()->id,
        ]);

        return response()->json([
            'message' => 'Product registered. Print its QR code on the package.',
            'data' => $supplement->load('distributor')->toApiArray(withCode: true),
        ], 201);
    }

    public function updateSupplement(Request $request, string $id): JsonResponse
    {
        $supplement = Supplement::findOrFail($id);

        $data = $request->validate([
            'barcode' => ['sometimes', 'nullable', 'string', 'max:20', self::barcodeRule()],
            'name' => ['sometimes', 'string', 'max:150'],
            'brand' => ['sometimes', 'nullable', 'string', 'max:100'],
            'category' => ['sometimes', 'nullable', 'string', 'max:60'],
            'batch_number' => ['sometimes', 'nullable', 'string', 'max:60'],
            'expiry_date' => ['sometimes', 'date_format:Y-m-d'],
        ]);
        if (array_key_exists('barcode', $data)) {
            $data['barcode'] = Barcode::normalize($data['barcode'] ?? '');
        }
        $supplement->update($data);

        return response()->json(['message' => 'Product updated.', 'data' => $supplement->fresh('distributor')->toApiArray(withCode: true)]);
    }
}
