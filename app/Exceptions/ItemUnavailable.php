<?php

namespace App\Exceptions;

use App\Models\Product;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;

/**
 * An item in the cart cannot be ordered: sold out, switched off, or a choice is missing. That is not a fault
 * in the shop, so the customer gets the reason instead of "Server Error".
 */
class ItemUnavailable extends Exception
{
    public static function from(JsonResponse $refusal): self
    {
        $message = (string) ($refusal->getData(true)['message'] ?? '');

        // The check names products by their number. Customers know them by name.
        $message = preg_replace_callback('/\bproduct (\d+)/i', function ($m) {
            $name = Product::withTrashed()->where('id', (int) $m[1])->value('name');

            return $name ? '"' . $name . '"' : $m[0];
        }, $message);

        return new self($message !== '' ? $message : 'An item in your cart cannot be ordered right now.', 400);
    }

    public function report(): void
    {
        Log::info('Order not placed: ' . $this->getMessage(), ['user' => auth()->id()]);
    }

    public function render($request)
    {
        return $request->is('api/*') || $request->expectsJson()
            ? response()->json(['message' => $this->getMessage(), 'success' => false], 400)
            : back()->withInput()->with('error', $this->getMessage());
    }
}
