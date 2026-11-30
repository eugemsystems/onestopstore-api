<?php

namespace App\Exports;

use App\Support\RegionCurrencyFilter;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Events\AfterSheet;

/**
 * One row per order line item (admin: Orders → Export). Filters mirror the
 * Orders list page's own filters (status, search, date range, branch, city)
 * plus item_status (multi-select, line-item level only) and currency, which
 * filters by product region the same way CustomFeedGenerator does - see
 * RegionCurrencyFilter. An Excel AutoFilter is added to the header row so
 * the downloaded file can also be filtered/sorted directly in Excel.
 */
class OrderProductsExport implements FromQuery, WithHeadings, WithMapping, WithChunkReading, WithEvents
{
    public function __construct(private array $filters = [])
    {
    }

    public function query()
    {
        $branchFilters = [
            'Harare'       => ['Harare', 'Rhodesville'],
            'Bulawayo'     => ['Bulawayo'],
            'Mutare'       => ['Mutare'],
            'Zambia'       => ['Zambia'],
            'HomeDelivery' => ['15km radius', 'Standard Delivery'],
            'Digital'      => ['Digital'],
        ];

        $query = DB::table('order_products')
            ->join('orders', 'orders.id', '=', 'order_products.order_id')
            ->leftJoin('order_status', 'order_status.id', '=', 'orders.order_status_id')
            ->leftJoin('products', 'products.id', '=', 'order_products.product_id')
            ->leftJoin('addresses', 'addresses.id', '=', 'orders.shipping_address_id')
            ->whereNull('order_products.deleted_at')
            ->whereNull('orders.parent_id')
            ->select([
                'orders.order_number',
                'order_products.product_name',
                'order_products.product_sku',
                'order_products.single_price',
                'order_products.item_status',
                'orders.created_at as order_date',
                'order_status.name as order_status_name',
                'products.zambia_only',
                'products.zimbabwe_only',
                'products.sa_only',
            ]);

        if (!empty($this->filters['order_status_id'])) {
            $query->where('orders.order_status_id', $this->filters['order_status_id']);
        }

        if (!empty($this->filters['item_status'])) {
            $query->whereIn('order_products.item_status', (array) $this->filters['item_status']);
        }

        if (!empty($this->filters['search'])) {
            $search = $this->filters['search'];
            $query->where(function ($q) use ($search) {
                $q->where('orders.order_number', 'LIKE', "%{$search}%")
                    ->orWhere('order_products.product_name', 'LIKE', "%{$search}%")
                    ->orWhere('order_products.product_sku', 'LIKE', "%{$search}%");
            });
        }

        if (!empty($this->filters['start_date'])) {
            $query->whereDate('orders.created_at', '>=', $this->filters['start_date']);
        }

        if (!empty($this->filters['end_date'])) {
            $query->whereDate('orders.created_at', '<=', $this->filters['end_date']);
        }

        if (!empty($this->filters['branch']) && isset($branchFilters[$this->filters['branch']])) {
            $patterns = $branchFilters[$this->filters['branch']];
            $query->where(function ($q) use ($patterns) {
                foreach ($patterns as $pattern) {
                    $q->orWhere('orders.delivery_description', 'LIKE', "%{$pattern}%");
                }
            });
        }

        if (!empty($this->filters['currency'])) {
            foreach (RegionCurrencyFilter::excludedColumns($this->filters['currency']) as $column) {
                $query->where("products.{$column}", false);
            }
        }

        if (!empty($this->filters['city'])) {
            $cities = array_values(array_filter(array_map('trim', (array) $this->filters['city'])));
            if (!empty($cities)) {
                $lowerCities = array_map('strtolower', $cities);
                $query->whereIn(DB::raw('LOWER(addresses.city)'), $lowerCities);
            }
        }

        return $query->orderByDesc('orders.id');
    }

    public function headings(): array
    {
        return [
            'Order Number',
            'Product Name',
            'SKU',
            'Price',
            'Order Product Status',
            'Order Date',
            'Order Status',
            'Zambia Only',
            'Zimbabwe Only',
            'SA Only',
        ];
    }

    public function map($row): array
    {
        return [
            $row->order_number,
            $row->product_name,
            $row->product_sku,
            $row->single_price,
            $row->item_status,
            $row->order_date,
            $row->order_status_name,
            $row->zambia_only ? 'Yes' : 'No',
            $row->zimbabwe_only ? 'Yes' : 'No',
            $row->sa_only ? 'Yes' : 'No',
        ];
    }

    public function chunkSize(): int
    {
        return 1000;
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $sheet->setAutoFilter($sheet->calculateWorksheetDimension());
            },
        ];
    }
}
