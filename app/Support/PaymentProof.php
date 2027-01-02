<?php

namespace App\Support;

use App\Helpers\Helpers;
use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/** Anyone can send us a "paid" message, so we always ask the payment company itself. */
class PaymentProof
{
    private const PESEPAY = 'https://api.pesepay.com/api/payments-engine/v1/payments/check-payment';

    /** What Pesepay itself says about a payment, or null when it does not know it. */
    public static function pesepay(?string $reference): ?array
    {
        $reference = trim((string) $reference);
        if (!preg_match('/^[A-Za-z0-9_-]{4,100}$/', $reference)) {
            return null;
        }

        $response = Http::withHeaders(['key' => (string) config('pesepay.integration_key')])->acceptJson()
            ->timeout(30)->retry(2, 500, throw: false)->get(self::PESEPAY, ['referenceNumber' => $reference]);
        if ($response->serverError()) {
            throw new \RuntimeException('Pesepay could not be reached to check a payment.');
        }

        $secret = (string) config('pesepay.encryption_key');
        $plain = openssl_decrypt(base64_decode((string) $response->json('payload')), 'AES-256-CBC', $secret, OPENSSL_RAW_DATA, substr($secret, 0, 16));
        $data = json_decode((string) $plain, true);

        return is_array($data) && ($data['referenceNumber'] ?? null) === $reference ? $data : null;
    }

    /** The order number that we gave Pesepay when the payment page was made. */
    public static function pesepayOrderNumber(array $proof): ?int
    {
        return preg_match('/order\s*(?:number)?\s*[:#-]?\s*(\d+)/i', (string) ($proof['reasonForPayment'] ?? ''), $m) ? (int) $m[1] : null;
    }

    /** True when PayFast confirms that it sent this message, and that the money went to our account. */
    public static function payfast(Request $request): bool
    {
        if ((string) $request->post('merchant_id') !== (string) config('payfast.merchant_id')) {
            return false;
        }
        $fields = '';
        foreach ($request->post() as $name => $value) {
            if ($name === 'signature') {
                break;   // PayFast's own rule: everything before the signature, empty fields too
            }
            $fields .= $name . '=' . urlencode(trim(is_scalar($value) ? (string) $value : '')) . '&';
        }
        $host = config('payfast.sandbox', false) ? 'sandbox.payfast.co.za' : 'www.payfast.co.za';
        $response = Http::withBody(rtrim($fields, '&'), 'application/x-www-form-urlencoded')
            ->timeout(30)->post("https://{$host}/eng/query/validate");

        return trim($response->body()) === 'VALID';
    }

    /** Remembers which order a DPO payment page was made for. */
    public static function rememberDpo(string $token, string $orderNumber, $amount, string $currency): void
    {
        Cache::put('dpo-token:' . $token, ['order' => $orderNumber, 'amount' => (float) $amount, 'currency' => strtoupper($currency)], now()->addDays(14));
    }

    /** DPO sends the payment page's number under different names. We take the one that we made ourselves. */
    public static function dpoToken(Request $request): string
    {
        $sent = array_filter(array_map(fn ($name) => $request->input($name), ['TransactionToken', 'TransToken', 'TransID', 'Token']), 'is_string');
        foreach ($sent as $token) {
            if ($token !== '' && Cache::has('dpo-token:' . $token)) {
                return $token;
            }
        }

        return (string) (array_values($sent)[0] ?? '');
    }

    /** True when this DPO payment page was made for this order, and for enough money. */
    public static function dpoBelongsTo(string $token, Order $order): bool
    {
        $known = $token === '' ? null : Cache::get('dpo-token:' . $token);

        return is_array($known) && $known['order'] === (string) $order->order_number
            && self::isEnough($order, $known['amount'], $known['currency'], 'DPO');
    }

    /** The amount is part of the address of some payment pages, so a customer could lower it. */
    public static function isEnough(Order $order, $paid, ?string $currency, string $gateway): bool
    {
        return self::amountIsEnough((float) ($order->total ?? 0), $paid, $currency, $gateway, $order->order_number);
    }

    public static function amountIsEnough(float $usd, $paid, ?string $currency, string $gateway, $what): bool
    {
        $currency = strtoupper((string) ($currency ?: 'USD'));
        $rate = $currency === 'USD' ? 1.0 : (float) (Helpers::getCurrencyExchangeRate($currency === 'ZMK' ? 'ZMW' : $currency) ?? 0);
        $expected = $usd * $rate;
        // 5% room, because the exchange rate can move between checkout and payment.
        if ($rate > 0 && (float) $paid >= $expected * 0.95 - 0.01) {
            return true;
        }
        Log::critical('PAYMENT TOO LOW: not marked as paid, check it by hand', [
            'gateway' => $gateway, 'order' => $what, 'paid' => $paid, 'currency' => $currency, 'expected' => round($expected, 2),
        ]);

        return false;
    }
}
