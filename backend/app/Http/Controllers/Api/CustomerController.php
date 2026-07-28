<?php

namespace App\Http\Controllers\Api;

use App\Models\BusinessCustomer;
use App\Models\Delivery;
use App\Models\StockLocation;
use App\Services\AuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CustomerController extends ApiController
{
    public function __construct(private readonly AuditService $audit)
    {
    }

    public function index(Request $request)
    {
        $companyId = $this->companyId($request);

        return BusinessCustomer::where('company_id', $companyId)
            ->with(['location.balances.product:id,sku,name,unit,package_size,package_unit'])
            ->when($request->search, fn ($query, $search) => $query->where(
                fn ($inner) => $inner
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
            ))
            ->orderBy('name')
            ->paginate($request->integer('per_page', 50));
    }

    public function store(Request $request)
    {
        $companyId = $this->companyId($request);
        $data = $request->validate([
            'code' => 'required|string|max:100',
            'name' => 'required|string|max:190',
            'contact_person' => 'nullable|string|max:190',
            'email' => 'nullable|email|max:190',
            'phone' => 'nullable|string|max:50',
            'address' => 'nullable|string|max:1000',
            'active' => 'boolean',
        ]);
        $request->validate(['code' => "unique:business_customers,code,NULL,id,company_id,{$companyId}"]);

        $store = DB::transaction(function () use ($companyId, $data) {
            $store = BusinessCustomer::create(['company_id' => $companyId, ...$data]);
            StockLocation::create([
                'company_id' => $companyId,
                'business_customer_id' => $store->id,
                'code' => 'STORE-'.$store->id,
                'name' => $store->name,
                'type' => 'customer',
                'active' => true,
            ]);
            return $store;
        });

        $this->audit->log($request, 'store.created', $store);

        return response()->json($store->load('location'), 201);
    }

    public function show(Request $request, BusinessCustomer $customer)
    {
        $this->ensureTenantRecord($this->companyId($request), $customer);

        return $customer->load(['location.balances.product']);
    }

    public function update(Request $request, BusinessCustomer $customer)
    {
        $companyId = $this->companyId($request);
        $this->ensureTenantRecord($companyId, $customer);
        $data = $request->validate([
            'code' => 'sometimes|required|string|max:100',
            'name' => 'sometimes|required|string|max:190',
            'contact_person' => 'nullable|string|max:190',
            'email' => 'nullable|email|max:190',
            'phone' => 'nullable|string|max:50',
            'address' => 'nullable|string|max:1000',
            'active' => 'boolean',
        ]);

        if (isset($data['code'])) {
            $request->validate(['code' => "unique:business_customers,code,{$customer->id},id,company_id,{$companyId}"]);
        }

        $customer->update($data);
        if (isset($data['name'])) {
            $customer->location?->update(['name' => $data['name']]);
        }
        $this->audit->log($request, 'store.updated', $customer, $data);

        return $customer->fresh('location');
    }

    public function destroy(Request $request, BusinessCustomer $customer)
    {
        $this->ensureTenantRecord($this->companyId($request), $customer);
        abort_if($customer->location?->balances()->where('quantity', '!=', 0)->exists(), 422, 'This store has delivered stock and cannot be deleted.');
        abort_if(Delivery::where('business_customer_id', $customer->id)->exists(), 422, 'This store has delivery history. Make it inactive instead.');

        $this->audit->log($request, 'store.deleted', $customer);
        $customer->delete();

        return response()->noContent();
    }
}
