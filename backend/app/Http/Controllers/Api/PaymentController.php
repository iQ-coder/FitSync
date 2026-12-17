<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** "Payments & invoices" screen for athletes. */
class PaymentController extends Controller
{
    private const RELATIONS = ['invoice', 'booking.trainer.user', 'booking.nutritionist.user', 'booking.gym', 'membership.gym'];

    public function index(Request $request): JsonResponse
    {
        $payments = Payment::where('athlete_id', $request->user()->athlete->athlete_id)
            ->with(self::RELATIONS)
            ->latest('payment_id')
            ->get();

        return response()->json([
            'data' => $payments->map(fn (Payment $p) => $p->toApiArray())->values(),
            'total_paid' => round($payments->sum(fn (Payment $p) => $p->keptAmount()), 2),
            'currency' => config('fitsync.currency'),
        ]);
    }

    /** Printable invoice data. */
    public function invoice(Request $request, string $id): JsonResponse
    {
        $payment = Payment::where('athlete_id', $request->user()->athlete->athlete_id)
            ->with(self::RELATIONS)
            ->findOrFail($id);

        abort_unless($payment->invoice, 404, 'No invoice was issued for this payment yet.');

        $user = $request->user();

        return response()->json(['data' => [
            'invoice_number' => $payment->invoice->invoice_number,
            'issued_at' => $payment->invoice->issued_at->toIso8601String(),
            'billed_to' => ['name' => $user->name, 'email' => $user->email],
            'description' => $payment->description(),
            'amount' => (float) $payment->invoice->amount,
            'refunded_amount' => (float) $payment->refunded_amount,
            'currency' => config('fitsync.currency'),
            'method' => $payment->method,
            'card_last4' => $payment->card_last4,
            'transaction_id' => $payment->transaction_id,
            'status' => $payment->status,
        ]]);
    }
}
