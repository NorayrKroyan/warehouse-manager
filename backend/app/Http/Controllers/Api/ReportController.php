<?php

namespace App\Http\Controllers\Api;

use App\Models\Delivery;
use App\Models\Product;
use App\Models\StockMovement;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReportController extends ApiController
{
    public function sales(Request $request)
    {
        $companyId = $this->companyId($request);
        $data = $request->validate([
            'date_from' => 'nullable|date',
            'date_to' => 'nullable|date|after_or_equal:date_from',
        ]);

        $from = isset($data['date_from'])
            ? Carbon::parse($data['date_from'])->startOfDay()
            : now()->startOfMonth();
        $to = isset($data['date_to'])
            ? Carbon::parse($data['date_to'])->endOfDay()
            : now()->endOfDay();

        $sales = StockMovement::where('stock_movements.company_id', $companyId)
            ->where('stock_movements.type', 'delivery')
            ->whereBetween('stock_movements.moved_at', [$from, $to]);

        $totalSold = (float) (clone $sales)->sum('quantity');

        $products = (clone $sales)
            ->selectRaw('product_id, SUM(quantity) AS quantity')
            ->groupBy('product_id')
            ->orderByDesc('quantity')
            ->get();
        $productMap = Product::whereIn('id', $products->pluck('product_id'))
            ->get(['id', 'sku', 'name', 'unit', 'package_size', 'package_unit'])
            ->keyBy('id');
        $productRows = $products->map(function ($row) use ($productMap) {
            $product = $productMap->get($row->product_id);
            return [
                'product_id' => $row->product_id,
                'sku' => $product?->sku,
                'name' => $product?->name,
                'unit' => $product?->unit,
                'package_size' => $product?->package_size,
                'package_unit' => $product?->package_unit,
                'quantity' => (float) $row->quantity,
            ];
        })->values();

        $stores = (clone $sales)
            ->join('stock_locations as destinations', 'destinations.id', '=', 'stock_movements.destination_location_id')
            ->join('business_customers as stores', 'stores.id', '=', 'destinations.business_customer_id')
            ->selectRaw('stores.id, stores.code, stores.name, SUM(stock_movements.quantity) AS quantity')
            ->groupBy('stores.id', 'stores.code', 'stores.name')
            ->orderByDesc('quantity')
            ->get()
            ->map(fn ($row) => [
                'id' => $row->id,
                'code' => $row->code,
                'name' => $row->name,
                'quantity' => (float) $row->quantity,
            ]);

        $daily = (clone $sales)
            ->selectRaw('DATE(moved_at) AS sale_date, SUM(quantity) AS quantity')
            ->groupBy(DB::raw('DATE(moved_at)'))
            ->orderBy('sale_date')
            ->get()
            ->map(fn ($row) => ['date' => $row->sale_date, 'quantity' => (float) $row->quantity]);

        $deliveredOrders = Delivery::where('company_id', $companyId)
            ->where('status', 'delivered')
            ->whereBetween('delivered_at', [$from, $to])
            ->count();

        $recentSales = (clone $sales)
            ->with([
                'product:id,sku,name,unit,package_size,package_unit',
                'destination:id,name,type,business_customer_id',
                'creator:id,name',
            ])
            ->latest('moved_at')
            ->limit(25)
            ->get();

        return response()->json([
            'period' => [
                'date_from' => $from->toDateString(),
                'date_to' => $to->toDateString(),
            ],
            'summary' => [
                'total_sold' => $totalSold,
                'delivered_orders' => $deliveredOrders,
                'stores_served' => $stores->count(),
                'products_sold' => $products->count(),
            ],
            'products' => $productRows,
            'stores' => $stores,
            'daily' => $daily,
            'recent_sales' => $recentSales,
        ]);
    }
}
