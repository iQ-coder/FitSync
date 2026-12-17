<?php

namespace App\Services;

use Illuminate\Support\Str;

/**
 * Simulated card payment gateway.
 *
 * Real gateways (Stripe etc.) are not available in Syria, so FitSync ships
 * with this sandbox gateway behind a small interface; a real provider can
 * replace it later. It validates the card like a real gateway would
 * (Luhn checksum, expiry date, CVC) and never stores the card number:
 * only the last 4 digits and the brand are returned.
 *
 * Test cards:
 *   4242 4242 4242 4242  -> approved
 *   4000 0000 0000 0002  -> declined (card_declined)
 *   4000 0000 0000 9995  -> declined (insufficient_funds)
 */
class PaymentGateway
{
    private const DECLINED = [
        '4000000000000002' => 'Your card was declined.',
        '4000000000009995' => 'Your card has insufficient funds.',
    ];

    /**
     * @param  array{number: string, exp_month: int|string, exp_year: int|string, cvc: string, name?: string}  $card
     * @return array{success: bool, transaction_id: ?string, card_last4: ?string, card_brand: ?string, message: string}
     */
    public function charge(float $amount, array $card): array
    {
        $number = preg_replace('/\D/', '', (string) ($card['number'] ?? ''));
        $last4 = strlen($number) >= 4 ? substr($number, -4) : null;
        $brand = $this->brand($number);

        $fail = fn (string $message) => [
            'success' => false,
            'transaction_id' => null,
            'card_last4' => $last4,
            'card_brand' => $brand,
            'message' => $message,
        ];

        if ($amount <= 0) {
            return $fail('Invalid amount.');
        }

        if (strlen($number) < 13 || strlen($number) > 19 || ! $this->luhn($number)) {
            return $fail('The card number is invalid.');
        }

        $month = (int) ($card['exp_month'] ?? 0);
        $year = (int) ($card['exp_year'] ?? 0);
        if ($year < 100) {
            $year += 2000;
        }

        if ($month < 1 || $month > 12 || $year < 2000) {
            return $fail('The expiry date is invalid.');
        }

        $endOfExpiryMonth = now()->setDate($year, $month, 1)->endOfMonth();
        if ($endOfExpiryMonth->isPast()) {
            return $fail('The card has expired.');
        }

        if (! preg_match('/^\d{3,4}$/', (string) ($card['cvc'] ?? ''))) {
            return $fail('The security code (CVC) is invalid.');
        }

        if (isset(self::DECLINED[$number])) {
            return $fail(self::DECLINED[$number]);
        }

        return [
            'success' => true,
            'transaction_id' => 'txn_'.Str::lower(Str::random(24)),
            'card_last4' => $last4,
            'card_brand' => $brand,
            'message' => 'Payment approved.',
        ];
    }

    /** Full or partial refund. Always accepted by the sandbox. */
    public function refund(?string $transactionId, float $amount): bool
    {
        return $transactionId !== null && $amount > 0;
    }

    private function luhn(string $number): bool
    {
        $sum = 0;
        $alt = false;

        for ($i = strlen($number) - 1; $i >= 0; $i--) {
            $n = (int) $number[$i];
            if ($alt) {
                $n *= 2;
                if ($n > 9) {
                    $n -= 9;
                }
            }
            $sum += $n;
            $alt = ! $alt;
        }

        return $sum % 10 === 0;
    }

    private function brand(string $number): ?string
    {
        return match (true) {
            str_starts_with($number, '4') => 'visa',
            (bool) preg_match('/^5[1-5]/', $number) => 'mastercard',
            (bool) preg_match('/^3[47]/', $number) => 'amex',
            $number === '' => null,
            default => 'card',
        };
    }
}
