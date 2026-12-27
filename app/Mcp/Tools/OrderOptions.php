<?php

namespace App\Mcp\Tools;

use App\Helpers\Helpers;
use App\Models\Country;
use App\Models\Currency;
use App\Models\State;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('The choices needed to create an order: delivery methods, payment methods, currencies and countries. Pass country_id to get its states or provinces.')]
#[IsReadOnly]
class OrderOptions extends Tool
{
    public function handle(Request $request): Response
    {
        if (!$request->user()?->can('order.create')) {
            return Response::error("You need the 'order.create' permission.");
        }

        $data = $request->validate(['country_id' => 'nullable|integer']);

        if (!empty($data['country_id'])) {
            return Response::json([
                'states' => State::where('country_id', $data['country_id'])->orderBy('name')->get(['id', 'name'])
                    ->map(fn ($s) => ['state_id' => $s->id, 'name' => $s->name])->all(),
            ]);
        }

        $settings = Helpers::getSettings();

        return Response::json([
            'delivery_methods' => array_values($settings['delivery']['shipping_options'] ?? []),
            'payment_methods' => array_values(array_filter(
                CreateOrder::PAYMENT_METHODS,
                fn ($m) => !empty($settings['payment_methods'][$m]['status'])
            )),
            'currencies' => Currency::where('status', 1)->pluck('code')->all(),
            'countries' => Country::orderBy('name')->get(['id', 'name'])
                ->map(fn ($c) => ['country_id' => $c->id, 'name' => $c->name])->all(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return ['country_id' => $schema->integer()->description('Return the states of this country instead.')];
    }
}
