<?php

namespace App\Http\Controllers\Api;

use App\Models\Product;
use App\Models\StockBalance;
use App\Models\StockLocation;
use App\Models\StockMovement;
use App\Services\AuditService;
use App\Services\InventoryService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class InventoryController extends ApiController
{
    public function __construct(
        private readonly InventoryService $inventory,
        private readonly AuditService $audit
    ) {
    }

    public function balances(Request $request)
    {
        $companyId = $this->companyId($request);
        $query = StockBalance::where('company_id', $companyId)
            ->with([
                'product:id,sku,name,unit,package_size,package_unit,low_stock_threshold',
                'location:id,code,name,type,is_main,user_id,business_customer_id',
            ]);

        $this->applyUserLocationScope($query, $request, $companyId);

        return $query
            ->when($request->location_id, fn ($q, $value) => $q->where('stock_location_id', $value))
            ->when($request->product_id, fn ($q, $value) => $q->where('product_id', $value))
            ->when($request->type, fn ($q, $value) => $q->whereHas('location', fn ($location) => $location->where('type', $value)))
            ->orderByDesc('quantity')
            ->paginate($request->integer('per_page', 200));
    }

    public function movements(Request $request)
    {
        $companyId = $this->companyId($request);
        $role = $this->roleFor($request, $companyId);

        $query = StockMovement::where('company_id', $companyId)
            ->with([
                'product:id,sku,name,unit,package_size,package_unit',
                'source:id,code,name,type,user_id,business_customer_id',
                'destination:id,code,name,type,user_id,business_customer_id',
                'creator:id,name',
            ]);

        if ($role === 'driver') {
            $locationId = $request->user()->driverLocationFor($companyId)?->id;
            abort_unless($locationId, 403, 'No vehicle stock location is assigned to this driver in this company.');
            $query->where(fn ($q) => $q
                ->where('source_location_id', $locationId)
                ->orWhere('destination_location_id', $locationId));
        }

        if ($role === 'customer_user') {
            $storeId = $this->customerIdFor($request, $companyId);
            abort_unless($storeId, 403, 'No store is assigned to this user.');

            $locationIds = StockLocation::where('company_id', $companyId)
                ->where('business_customer_id', $storeId)
                ->pluck('id');

            $query->where(fn ($q) => $q
                ->whereIn('source_location_id', $locationIds)
                ->orWhereIn('destination_location_id', $locationIds));
        }

        return $query
            ->when($request->product_id, fn ($q, $value) => $q->where('product_id', $value))
            ->when($request->location_id, fn ($q, $value) => $q->where(fn ($inner) => $inner
                ->where('source_location_id', $value)
                ->orWhere('destination_location_id', $value)))
            ->when($request->type, fn ($q, $value) => $q->where('type', $value))
            ->latest('moved_at')
            ->paginate($request->integer('per_page', 100));
    }

    /** Normal stock entry/correction, limited to the main warehouse. */
    public function adjust(Request $request)
    {
        $companyId = $this->companyId($request);
        $data = $request->validate([
            'product_id' => 'required|integer',
            'quantity' => 'required|numeric|min:0.001',
            'direction' => 'required|in:in,out',
            'notes' => 'nullable|string|max:1000',
        ]);

        $product = Product::where('company_id', $companyId)->findOrFail($data['product_id']);
        $mainWarehouse = $this->mainWarehouse($companyId);

        $movement = $this->inventory->adjust(
            $companyId,
            $product,
            $mainWarehouse,
            (float) $data['quantity'],
            $data['direction'],
            $request->user(),
            $data['notes'] ?? null
        );

        $this->audit->log($request, 'inventory.main_warehouse_adjusted', $movement, $data);

        return response()->json($movement->load('product', 'source', 'destination'), 201);
    }

    /** Visible direct sale: main warehouse to a store only. */
    public function transfer(Request $request)
    {
        $companyId = $this->companyId($request);
        $data = $request->validate([
            'product_id' => 'required|integer',
            'destination_location_id' => 'required|integer',
            'quantity' => 'required|numeric|min:0.001',
            'notes' => 'nullable|string|max:1000',
        ]);

        $product = Product::where('company_id', $companyId)->findOrFail($data['product_id']);
        $source = $this->mainWarehouse($companyId);
        $destination = StockLocation::where('company_id', $companyId)
            ->where('type', 'customer')
            ->where('active', true)
            ->findOrFail($data['destination_location_id']);

        $movement = $this->inventory->move(
            $companyId,
            $product,
            $source,
            $destination,
            (float) $data['quantity'],
            'delivery',
            $request->user(),
            null,
            trim('Direct sale to store. '.($data['notes'] ?? ''))
        );

        $this->audit->log($request, 'inventory.direct_store_sale', $movement, $data);

        return response()->json($movement->load('product', 'source', 'destination'), 201);
    }

    /** Hidden administrator correction for exceptional cases. */
    public function advancedAdjust(Request $request)
    {
        $companyId = $this->companyId($request);
        $data = $request->validate([
            'product_id' => 'required|integer',
            'location_id' => 'required|integer',
            'quantity' => 'required|numeric|min:0.001',
            'direction' => 'required|in:in,out',
            'notes' => 'required|string|max:1000',
        ]);

        $product = Product::where('company_id', $companyId)->findOrFail($data['product_id']);
        $location = StockLocation::where('company_id', $companyId)->findOrFail($data['location_id']);

        $movement = $this->inventory->adjust(
            $companyId,
            $product,
            $location,
            (float) $data['quantity'],
            $data['direction'],
            $request->user(),
            'Advanced correction: '.$data['notes']
        );

        $this->audit->log($request, 'inventory.advanced_adjusted', $movement, $data);

        return response()->json($movement->load('product', 'source', 'destination'), 201);
    }

    /** Hidden administrator transfer between any two locations. */
    public function advancedTransfer(Request $request)
    {
        $companyId = $this->companyId($request);
        $data = $request->validate([
            'product_id' => 'required|integer',
            'source_location_id' => 'required|different:destination_location_id|integer',
            'destination_location_id' => 'required|integer',
            'quantity' => 'required|numeric|min:0.001',
            'notes' => 'required|string|max:1000',
        ]);

        $product = Product::where('company_id', $companyId)->findOrFail($data['product_id']);
        $source = StockLocation::where('company_id', $companyId)->findOrFail($data['source_location_id']);
        $destination = StockLocation::where('company_id', $companyId)->findOrFail($data['destination_location_id']);

        $movement = $this->inventory->move(
            $companyId,
            $product,
            $source,
            $destination,
            (float) $data['quantity'],
            'transfer',
            $request->user(),
            null,
            'Advanced transfer: '.$data['notes']
        );

        $this->audit->log($request, 'inventory.advanced_transferred', $movement, $data);

        return response()->json($movement->load('product', 'source', 'destination'), 201);
    }

    private function mainWarehouse(int $companyId): StockLocation
    {
        return StockLocation::where('company_id', $companyId)
            ->where('type', 'warehouse')
            ->where('is_main', true)
            ->where('active', true)
            ->firstOrFail();
    }

    private function applyUserLocationScope(
        Builder $query,
        Request $request,
        int $companyId
    ): void {
        $role = $this->roleFor($request, $companyId);

        if ($role === 'driver') {
            $locationId = $request->user()->driverLocationFor($companyId)?->id;
            abort_unless($locationId, 403, 'No vehicle stock location is assigned to this driver in this company.');
            $query->where('stock_location_id', $locationId);
        }

        if ($role === 'customer_user') {
            $storeId = $this->customerIdFor($request, $companyId);
            abort_unless($storeId, 403, 'No store is assigned to this user.');
            $query->whereHas('location', fn ($location) => $location
                ->where('business_customer_id', $storeId));
        }
    }
}
