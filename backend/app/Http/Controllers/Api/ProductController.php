<?php

namespace App\Http\Controllers\Api;

use App\Models\DeliveryItem;
use App\Models\Product;
use App\Models\StockMovement;
use App\Services\AuditService;
use Illuminate\Http\Request;

class ProductController extends ApiController
{
    public function __construct(private readonly AuditService $audit)
    {
    }

    public function index(Request $request)
    {
        $companyId = $this->companyId($request);

        return Product::where('company_id', $companyId)
            ->when($request->search, fn ($query, $search) => $query->where(
                fn ($inner) => $inner
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('sku', 'like', "%{$search}%")
            ))
            ->orderBy('name')
            ->paginate($request->integer('per_page', 50));
    }

    public function store(Request $request)
    {
        $companyId = $this->companyId($request);
        $data = $request->validate($this->rules());
        $request->validate(['sku' => "unique:products,sku,NULL,id,company_id,{$companyId}"]);

        $product = Product::create(['company_id' => $companyId, ...$data]);
        $this->audit->log($request, 'product.created', $product);

        return response()->json($product, 201);
    }

    public function show(Request $request, Product $product)
    {
        $this->ensureTenantRecord($this->companyId($request), $product);

        return $product->load('balances.location');
    }

    public function update(Request $request, Product $product)
    {
        $companyId = $this->companyId($request);
        $this->ensureTenantRecord($companyId, $product);
        $data = $request->validate($this->rules(true));

        if (isset($data['sku'])) {
            $request->validate([
                'sku' => "unique:products,sku,{$product->id},id,company_id,{$companyId}",
            ]);
        }

        $product->update($data);
        $this->audit->log($request, 'product.updated', $product, $data);

        return $product->fresh();
    }

    public function destroy(Request $request, Product $product)
    {
        $this->ensureTenantRecord($this->companyId($request), $product);

        abort_if(
            $product->balances()->where('quantity', '!=', 0)->exists(),
            422,
            'This product still has stock. Make it inactive instead of deleting it.'
        );

        abort_if(
            DeliveryItem::where('product_id', $product->id)->exists()
                || StockMovement::where('product_id', $product->id)->exists(),
            422,
            'This product has history. Make it inactive instead of deleting it.'
        );

        $this->audit->log($request, 'product.deleted', $product);
        $product->delete();

        return response()->noContent();
    }

    private function rules(bool $updating = false): array
    {
        $required = $updating ? 'sometimes|required' : 'required';

        return [
            'sku' => "{$required}|string|max:100",
            'name' => "{$required}|string|max:190",
            'description' => 'nullable|string',
            'unit' => "{$required}|string|max:30",
            'package_size' => 'nullable|numeric|min:0',
            'package_unit' => 'nullable|string|max:20',
            'low_stock_threshold' => 'nullable|numeric|min:0',
            'track_inventory' => 'boolean',
            'active' => 'boolean',
        ];
    }
}
