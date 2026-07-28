<?php

namespace App\Http\Controllers\Api;

use App\Models\Delivery;
use App\Models\StockLocation;
use App\Models\StockMovement;
use App\Services\AuditService;
use Illuminate\Http\Request;

class LocationController extends ApiController
{
    public function __construct(private readonly AuditService $audit)
    {
    }

    public function index(Request $request)
    {
        $companyId = $this->companyId($request);

        return StockLocation::where('company_id', $companyId)
            ->with(['user:id,name', 'customer:id,name'])
            ->when($request->type, fn ($query, $type) => $query->where('type', $type))
            ->orderBy('type')
            ->orderBy('name')
            ->get();
    }

    public function store(Request $request)
    {
        $companyId = $this->companyId($request);
        $data = $request->validate([
            'code' => 'required|string|max:100',
            'name' => 'required|string|max:190',
            'type' => 'required|in:warehouse',
            'is_main' => 'boolean',
            'active' => 'boolean',
        ]);

        $request->validate([
            'code' => "unique:stock_locations,code,NULL,id,company_id,{$companyId}",
        ]);

        if ($data['is_main'] ?? false) {
            StockLocation::where('company_id', $companyId)
                ->where('type', 'warehouse')
                ->update(['is_main' => false]);
        }

        $location = StockLocation::create(['company_id' => $companyId, ...$data]);
        $this->audit->log($request, 'location.created', $location);

        return response()->json($location, 201);
    }

    public function update(Request $request, StockLocation $location)
    {
        $companyId = $this->companyId($request);
        $this->ensureTenantRecord($companyId, $location);

        abort_if(
            $location->type !== 'warehouse',
            422,
            'Driver and customer locations are managed through their records.'
        );

        $data = $request->validate([
            'code' => 'sometimes|required|string|max:100',
            'name' => 'sometimes|required|string|max:190',
            'is_main' => 'boolean',
            'active' => 'boolean',
        ]);

        if (isset($data['code'])) {
            $request->validate([
                'code' => "unique:stock_locations,code,{$location->id},id,company_id,{$companyId}",
            ]);
        }

        if ($data['is_main'] ?? false) {
            StockLocation::where('company_id', $companyId)
                ->where('type', 'warehouse')
                ->whereKeyNot($location->id)
                ->update(['is_main' => false]);
        }

        $location->update($data);
        $this->audit->log($request, 'location.updated', $location, $data);

        return $location;
    }

    public function destroy(Request $request, StockLocation $location)
    {
        $companyId = $this->companyId($request);
        $this->ensureTenantRecord($companyId, $location);

        abort_if($location->type !== 'warehouse', 422, 'Delete drivers or stores from their own pages.');
        abort_if($location->is_main, 422, 'The main warehouse cannot be deleted.');
        abort_if(
            $location->balances()->where('quantity', '!=', 0)->exists(),
            422,
            'This warehouse still has stock. Move or adjust the stock to zero first.'
        );

        $hasHistory = Delivery::where('source_location_id', $location->id)->exists()
            || Delivery::where('driver_location_id', $location->id)->exists()
            || StockMovement::where('source_location_id', $location->id)->exists()
            || StockMovement::where('destination_location_id', $location->id)->exists();

        abort_if($hasHistory, 422, 'This warehouse has stock or delivery history. Disable it instead.');

        $this->audit->log($request, 'location.deleted', $location);
        $location->delete();

        return response()->noContent();
    }
}
