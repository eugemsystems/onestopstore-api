<?php

namespace App\Mcp\Tools;

use App\Models\Address;
use App\Models\Point;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Find existing customers by name, email or phone, with their saved addresses, wallet balance and points. Use before create-order so an existing customer is not created again.')]
#[IsReadOnly]
class FindCustomers extends Tool
{
    public function handle(Request $request): Response
    {
        if (!$request->user()?->can('order.create')) {
            return Response::error("You need the 'order.create' permission.");
        }

        $data = $request->validate(['search' => 'required|string|min:3|max:100']);
        $term = addcslashes(mb_strtolower(trim($data['search'])), '%_\\');

        $users = User::query()->where(function ($q) use ($term) {
            $q->whereRaw('LOWER(name) LIKE ?', ["%{$term}%"])
                ->orWhereRaw('LOWER(email) LIKE ?', ["%{$term}%"])
                ->orWhere('phone', 'LIKE', "%{$term}%");
        })->orderBy('name')->limit(10)->get(['id', 'name', 'email', 'country_code', 'phone']);

        $customers = $users->map(fn (User $u) => [
            'customer_id' => $u->id,
            'name' => $u->name,
            'email' => $u->email,
            'phone' => trim(($u->country_code ? '+' . ltrim($u->country_code, '+') . ' ' : '') . $u->phone),
            'wallet_balance_usd' => (float) (Wallet::where('consumer_id', $u->id)->value('balance') ?? 0),
            'points' => (float) (Point::where('consumer_id', $u->id)->value('balance') ?? 0),
            'addresses' => Address::where('user_id', $u->id)->get()->map(fn (Address $a) => [
                'address_id' => $a->id,
                'title' => $a->title,
                'street' => $a->street,
                'city' => $a->city,
                'state' => $a->state?->name,
                'country' => $a->country?->name,
                'pincode' => $a->pincode,
                'phone' => $a->phone,
            ])->all(),
        ])->all();

        return Response::json(['count' => count($customers), 'customers' => $customers]);
    }

    public function schema(JsonSchema $schema): array
    {
        return ['search' => $schema->string()->description('Name, email or phone (at least 3 characters).')->required()];
    }
}
