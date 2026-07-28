<?php

namespace App\Http\Controllers\Api;

use App\Models\BusinessCustomer;
use App\Models\Delivery;
use App\Models\Product;
use App\Models\StockBalance;
use App\Models\StockMovement;
use Illuminate\Http\Request;

class DashboardController extends ApiController
{
    public function __invoke(Request $request)
    {
        $companyId = $this->companyId($request);
        $user = $request->user();
        $role = $this->roleFor($request, $companyId);

        $deliveries = Delivery::where('company_id', $companyId);
        $balances = StockBalance::where('company_id', $companyId);
        $sales = StockMovement::where('company_id', $companyId)
            ->where('type', 'delivery');

        if ($role === 'driver') {
            $deliveries->where('driver_id', $user->id);
            $locationId = $user->driverLocationFor($companyId)?->id;
            $balances->where('stock_location_id', $locationId ?: 0);
            $sales->whereHasMorph(
                'reference',
                [Delivery::class],
                fn ($query) => $query->where('driver_id', $user->id)
            );
        }

        if ($role === 'customer_user') {
            $customerId = $this->customerIdFor($request, $companyId);
            abort_unless($customerId, 403, 'No store is assigned to this user.');

            $deliveries->where('business_customer_id', $customerId);
            $balances->whereHas('location', fn ($query) => $query
                ->where('business_customer_id', $customerId));
            $sales->whereHas('destination', fn ($query) => $query
                ->where('business_customer_id', $customerId));
        }

        $mainWarehouseStock = (float) StockBalance::where('company_id', $companyId)
            ->whereHas('location', fn ($query) => $query->where('is_main', true))
            ->sum('quantity');

        $vehicleStock = (float) StockBalance::where('company_id', $companyId)
            ->whereHas('location', fn ($query) => $query->where('type', 'driver'))
            ->sum('quantity');

        $visibleStock = (float) (clone $balances)->sum('quantity');

        $statusCounts = (clone $deliveries)
            ->selectRaw('status, count(*) total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return response()->json([
            'role' => $role,
            'counts' => [
                'products' => Product::where('company_id', $companyId)->where('active', true)->count(),
                'stores' => BusinessCustomer::where('company_id', $companyId)->where('active', true)->count(),
                'active_deliveries' => (clone $deliveries)->whereIn('status', ['draft', 'loaded', 'in_transit'])->count(),
                'main_warehouse_stock' => $mainWarehouseStock,
                'vehicle_stock' => $vehicleStock,
                'visible_stock' => $visibleStock,
                'sold_today' => (float) (clone $sales)->whereDate('moved_at', today())->sum('quantity'),
                'sold_this_month' => (float) (clone $sales)
                    ->whereBetween('moved_at', [now()->startOfMonth(), now()->endOfDay()])
                    ->sum('quantity'),
                'delivered_today' => (clone $deliveries)
                    ->where('status', 'delivered')
                    ->whereDate('delivered_at', today())
                    ->count(),
            ],
            'delivery_statuses' => $statusCounts,
            'low_stock' => StockBalance::where('company_id', $companyId)
                ->with('product', 'location')
                ->whereHas('location', fn ($query) => $query->where('is_main', true))
                ->whereHas('product', fn ($query) => $query
                    ->whereColumn('stock_balances.quantity', '<=', 'products.low_stock_threshold')
                    ->where('low_stock_threshold', '>', 0))
                ->limit(10)
                ->get(),
            'recent_sales' => (clone $sales)
                ->with('product', 'destination', 'creator')
                ->latest('moved_at')
                ->limit(10)
                ->get(),
            'upcoming_deliveries' => (clone $deliveries)
                ->with('customer', 'driver', 'items.product')
                ->whereIn('status', ['draft', 'loaded', 'in_transit'])
                ->orderByRaw('planned_at IS NULL, planned_at')
                ->limit(10)
                ->get(),
        ]);
    }
}
