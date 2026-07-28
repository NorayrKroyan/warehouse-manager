<?php

namespace App\Http\Controllers\Api;

use App\Models\BusinessCustomer;
use App\Models\CompanyUserMembership;
use App\Models\Delivery;
use App\Models\Product;
use App\Models\StockLocation;
use App\Models\User;
use App\Services\AuditService;
use App\Services\DeliveryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class DeliveryController extends ApiController
{
    public function __construct(
        private readonly DeliveryService $service,
        private readonly AuditService $audit
    ) {
    }

    private function scopeFor(Request $request)
    {
        $companyId = $this->companyId($request);
        $role = $this->roleFor($request, $companyId);
        $query = Delivery::where('company_id', $companyId);

        if ($role === 'driver') {
            $query->where('driver_id', $request->user()->id);
        }

        if ($role === 'customer_user') {
            $customerId = $this->customerIdFor($request, $companyId);
            abort_unless($customerId, 403, 'No store is assigned to this user.');
            $query->where('business_customer_id', $customerId);
        }

        return $query;
    }

    private function access(Request $request, Delivery $delivery): int
    {
        $companyId = $this->companyId($request);
        $role = $this->roleFor($request, $companyId);
        $this->ensureTenantRecord($companyId, $delivery);

        if ($role === 'driver') {
            abort_unless((int) $delivery->driver_id === (int) $request->user()->id, 403);
        }

        if ($role === 'customer_user') {
            abort_unless(
                (int) $delivery->business_customer_id === (int) $this->customerIdFor($request, $companyId),
                403
            );
        }

        return $companyId;
    }

    public function index(Request $request)
    {
        return $this->scopeFor($request)
            ->with([
                'customer:id,code,name',
                'driver:id,name',
                'sourceLocation:id,name,is_main',
                'items.product:id,sku,name,unit,package_size,package_unit',
                'documents',
            ])
            ->when($request->status, fn ($query, $status) => $query->where('status', $status))
            ->latest()
            ->paginate($request->integer('per_page', 30));
    }

    public function show(Request $request, Delivery $delivery)
    {
        $this->access($request, $delivery);

        return $delivery->load([
            'customer.location.balances.product',
            'driver',
            'sourceLocation',
            'driverLocation.balances.product',
            'items.product',
            'documents.uploader',
        ]);
    }

    public function store(Request $request)
    {
        $companyId = $this->companyId($request);
        $data = $request->validate([
            'business_customer_id' => 'required|integer',
            'driver_id' => 'required|integer',
            'planned_at' => 'nullable|date',
            'notes' => 'nullable|string|max:2000',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|integer|distinct',
            'items.*.quantity' => 'required|numeric|min:0.001',
            'items.*.notes' => 'nullable|string|max:255',
        ]);

        BusinessCustomer::where('company_id', $companyId)
            ->where('active', true)
            ->findOrFail($data['business_customer_id']);

        $driver = $this->findActiveDriver($companyId, (int) $data['driver_id']);
        $mainWarehouse = $this->mainWarehouse($companyId);
        $driverLocation = $driver->driverLocationFor($companyId);

        abort_unless($driverLocation, 422, 'The selected driver has no vehicle stock location in this company.');

        foreach ($data['items'] as $item) {
            Product::where('company_id', $companyId)
                ->where('active', true)
                ->findOrFail($item['product_id']);
        }

        $delivery = DB::transaction(function () use (
            $companyId,
            $data,
            $driverLocation,
            $mainWarehouse,
            $request
        ) {
            $delivery = Delivery::create([
                'company_id' => $companyId,
                'delivery_number' => 'DLV-'.now()->format('Ymd').'-'.Str::upper(Str::random(5)),
                'business_customer_id' => $data['business_customer_id'],
                'driver_id' => $data['driver_id'],
                'source_location_id' => $mainWarehouse->id,
                'driver_location_id' => $driverLocation->id,
                'planned_at' => $data['planned_at'] ?? null,
                'notes' => $data['notes'] ?? null,
                'created_by' => $request->user()->id,
            ]);

            $delivery->items()->createMany($data['items']);

            return $delivery;
        });

        $this->audit->log($request, 'delivery.created', $delivery);

        return response()->json(
            $delivery->load('items.product', 'customer', 'driver', 'sourceLocation', 'driverLocation'),
            201
        );
    }

    public function update(Request $request, Delivery $delivery)
    {
        $this->access($request, $delivery);
        abort_unless($delivery->status === 'draft', 422, 'Only a draft delivery can be edited.');

        $data = $request->validate([
            'planned_at' => 'nullable|date',
            'notes' => 'nullable|string|max:2000',
            'business_customer_id' => 'sometimes|required|integer',
            'driver_id' => 'sometimes|required|integer',
            'items' => 'sometimes|required|array|min:1',
            'items.*.product_id' => 'required|integer|distinct',
            'items.*.quantity' => 'required|numeric|min:0.001',
            'items.*.notes' => 'nullable|string|max:255',
        ]);

        $companyId = (int) $delivery->company_id;

        if (isset($data['business_customer_id'])) {
            BusinessCustomer::where('company_id', $companyId)
                ->where('active', true)
                ->findOrFail($data['business_customer_id']);
        }

        if (isset($data['driver_id'])) {
            $driver = $this->findActiveDriver($companyId, (int) $data['driver_id']);
            $driverLocation = $driver->driverLocationFor($companyId);
            abort_unless($driverLocation, 422, 'The selected driver has no vehicle stock location in this company.');
            $data['driver_location_id'] = $driverLocation->id;
        }

        if (isset($data['items'])) {
            foreach ($data['items'] as $item) {
                Product::where('company_id', $companyId)
                    ->where('active', true)
                    ->findOrFail($item['product_id']);
            }
        }

        $items = $data['items'] ?? null;
        unset($data['items']);

        DB::transaction(function () use ($delivery, $data, $items) {
            $delivery->update($data);

            if ($items !== null) {
                $delivery->items()->delete();
                $delivery->items()->createMany($items);
            }
        });

        $this->audit->log($request, 'delivery.updated', $delivery, $data);

        return $delivery->fresh([
            'items.product',
            'customer',
            'driver',
            'sourceLocation',
            'driverLocation',
        ]);
    }

    public function load(Request $request, Delivery $delivery)
    {
        $this->access($request, $delivery);
        $result = $this->service->load($delivery, $request->user());
        $this->audit->log($request, 'delivery.loaded', $delivery);

        return $result;
    }

    public function start(Request $request, Delivery $delivery)
    {
        $this->access($request, $delivery);
        $result = $this->service->start($delivery);
        $this->audit->log($request, 'delivery.started', $delivery);

        return $result;
    }

    public function deliver(Request $request, Delivery $delivery)
    {
        $this->access($request, $delivery);
        $result = $this->service->deliver($delivery, $request->user());
        $this->audit->log($request, 'delivery.delivered', $delivery);

        return $result;
    }

    public function cancel(Request $request, Delivery $delivery)
    {
        $this->access($request, $delivery);
        $result = $this->service->cancel($delivery, $request->user());
        $this->audit->log($request, 'delivery.cancelled', $delivery);

        return $result;
    }

    public function destroy(Request $request, Delivery $delivery)
    {
        $companyId = $this->access($request, $delivery);
        $role = $this->roleFor($request, $companyId);

        abort_unless(
            in_array($role, ['super_admin', 'company_admin', 'warehouse_manager'], true),
            403,
            'You are not allowed to delete deliveries.'
        );

        abort_unless(
            $delivery->status === 'draft',
            422,
            'Only a draft delivery can be deleted. Cancel active deliveries and keep completed history.'
        );

        foreach ($delivery->documents as $document) {
            Storage::disk('public')->delete($document->file_path);
        }

        $this->audit->log($request, 'delivery.deleted', $delivery, [
            'delivery_number' => $delivery->delivery_number,
        ]);

        $delivery->delete();

        return response()->noContent();
    }

    public function uploadDocument(Request $request, Delivery $delivery)
    {
        $this->access($request, $delivery);

        $data = $request->validate([
            'file' => 'required|file|mimes:pdf,jpg,jpeg,png,webp,heic,heif,doc,docx,xls,xlsx,csv,txt,rtf|max:20480',
            'type' => 'required|in:invoice,proof_of_delivery,other',
            'document_number' => 'nullable|string|max:100',
        ], [
            'file.mimes' => 'Upload a PDF, photo, Word, Excel, CSV, text or RTF document.',
            'file.max' => 'The document may not be larger than 20 MB.',
        ]);

        $file = $request->file('file');
        $path = $file->store(
            'delivery-documents/'.$delivery->company_id.'/'.$delivery->id,
            'public'
        );

        $document = $delivery->documents()->create([
            'type' => $data['type'],
            'document_number' => $data['document_number'] ?? null,
            'file_path' => $path,
            'original_name' => $file->getClientOriginalName(),
            'mime_type' => $file->getMimeType() ?? 'application/octet-stream',
            'file_size' => $file->getSize(),
            'uploaded_by' => $request->user()->id,
        ]);

        $this->audit->log($request, 'delivery.document_uploaded', $document, [
            'original_name' => $document->original_name,
            'type' => $document->type,
            'file_size' => $document->file_size,
        ]);

        return response()->json($document->load('uploader'), 201);
    }

    public function previewDocument(Request $request, Delivery $delivery, int $document)
    {
        $this->access($request, $delivery);
        $file = $delivery->documents()->findOrFail($document);

        abort_unless(
            Storage::disk('public')->exists($file->file_path),
            404,
            'File is missing.'
        );

        return Storage::disk('public')->response(
            $file->file_path,
            $file->original_name,
            [
                'Content-Type' => $file->mime_type,
                'Content-Disposition' => 'inline; filename="'.$this->safeFileName($file->original_name).'"',
                'X-Content-Type-Options' => 'nosniff',
            ]
        );
    }

    public function downloadDocument(Request $request, Delivery $delivery, int $document)
    {
        $this->access($request, $delivery);
        $file = $delivery->documents()->findOrFail($document);

        abort_unless(
            Storage::disk('public')->exists($file->file_path),
            404,
            'File is missing.'
        );

        return Storage::disk('public')->download($file->file_path, $file->original_name);
    }

    public function deleteDocument(Request $request, Delivery $delivery, int $document)
    {
        $companyId = $this->access($request, $delivery);
        $file = $delivery->documents()->findOrFail($document);
        $role = $this->roleFor($request, $companyId);

        $isManager = in_array(
            $role,
            ['super_admin', 'company_admin', 'warehouse_manager'],
            true
        );

        $isOwnOpenDocument = (int) $file->uploaded_by === (int) $request->user()->id
            && ! in_array($delivery->status, ['delivered', 'cancelled'], true);

        abort_unless(
            $isManager || $isOwnOpenDocument,
            403,
            'Only an administrator can delete this document after the delivery is closed.'
        );

        $this->audit->log($request, 'delivery.document_deleted', $file, [
            'delivery_id' => $delivery->id,
            'original_name' => $file->original_name,
            'type' => $file->type,
            'document_number' => $file->document_number,
            'file_size' => $file->file_size,
        ]);

        Storage::disk('public')->delete($file->file_path);
        $file->delete();

        return response()->noContent();
    }

    private function findActiveDriver(int $companyId, int $userId): User
    {
        $membership = CompanyUserMembership::where('company_id', $companyId)
            ->where('user_id', $userId)
            ->where('role', 'driver')
            ->where('status', 'active')
            ->with('user')
            ->firstOrFail();

        abort_unless($membership->user->status === 'active', 422, 'The selected driver account is disabled.');

        return $membership->user;
    }

    private function safeFileName(string $name): string
    {
        return str_replace(['"', "\r", "\n"], '', $name);
    }

    private function mainWarehouse(int $companyId): StockLocation
    {
        return StockLocation::where('company_id', $companyId)
            ->where('type', 'warehouse')
            ->where('is_main', true)
            ->where('active', true)
            ->firstOrFail();
    }
}
