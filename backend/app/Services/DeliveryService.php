<?php

namespace App\Services;

use App\Models\Delivery;
use App\Models\StockLocation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class DeliveryService
{
    public function __construct(private readonly InventoryService $inventory)
    {
    }

    public function load(Delivery $delivery, User $actor): Delivery
    {
        if ($delivery->status !== 'draft') {
            throw ValidationException::withMessages(['status' => 'Only a draft delivery can be loaded.']);
        }

        return DB::transaction(function () use ($delivery, $actor) {
            $delivery->loadMissing('items.product', 'sourceLocation', 'driverLocation');

            if ($delivery->items->isEmpty()) {
                throw ValidationException::withMessages(['items' => 'At least one delivery item is required.']);
            }

            foreach ($delivery->items as $item) {
                $this->inventory->move(
                    $delivery->company_id,
                    $item->product,
                    $delivery->sourceLocation,
                    $delivery->driverLocation,
                    (float) $item->quantity,
                    'load',
                    $actor,
                    $delivery,
                    'Loaded onto driver vehicle.'
                );
            }

            $delivery->update(['status' => 'loaded', 'loaded_at' => now()]);

            return $this->freshDelivery($delivery);
        });
    }

    public function start(Delivery $delivery): Delivery
    {
        if ($delivery->status !== 'loaded') {
            throw ValidationException::withMessages(['status' => 'Only a loaded delivery can be started.']);
        }

        $delivery->update(['status' => 'in_transit']);

        return $this->freshDelivery($delivery);
    }

    public function deliver(Delivery $delivery, User $actor): Delivery
    {
        if (! in_array($delivery->status, ['loaded', 'in_transit'], true)) {
            throw ValidationException::withMessages(['status' => 'Only a loaded or in-transit delivery can be completed.']);
        }

        $delivery->loadMissing('documents');

        $hasAvailableDocument = $delivery->documents->contains(
            fn ($document) => Storage::disk('public')->exists($document->file_path)
        );

        if (! $hasAvailableDocument) {
            throw ValidationException::withMessages([
                'document' => 'Upload at least one invoice or delivery document before closing the delivery.',
            ]);
        }

        return DB::transaction(function () use ($delivery, $actor) {
            $delivery->loadMissing('items.product', 'customer', 'driverLocation');
            $customerLocation = StockLocation::firstOrCreate(
                [
                    'company_id' => $delivery->company_id,
                    'business_customer_id' => $delivery->business_customer_id,
                    'type' => 'customer',
                ],
                [
                    'code' => 'CUS-'.$delivery->business_customer_id,
                    'name' => $delivery->customer->name.' Inventory',
                    'active' => true,
                    'is_main' => false,
                ]
            );

            foreach ($delivery->items as $item) {
                $this->inventory->move(
                    $delivery->company_id,
                    $item->product,
                    $delivery->driverLocation,
                    $customerLocation,
                    (float) $item->quantity,
                    'delivery',
                    $actor,
                    $delivery,
                    'Delivered to customer inventory.'
                );
            }

            $delivery->update(['status' => 'delivered', 'delivered_at' => now()]);

            return $this->freshDelivery($delivery);
        });
    }

    public function cancel(Delivery $delivery, User $actor): Delivery
    {
        if ($delivery->status === 'delivered') {
            throw ValidationException::withMessages(['status' => 'A delivered shipment cannot be cancelled. Create a return movement instead.']);
        }

        if ($delivery->status === 'cancelled') {
            return $this->freshDelivery($delivery);
        }

        return DB::transaction(function () use ($delivery, $actor) {
            if (in_array($delivery->status, ['loaded', 'in_transit'], true)) {
                $delivery->loadMissing('items.product', 'sourceLocation', 'driverLocation');

                foreach ($delivery->items as $item) {
                    $this->inventory->move(
                        $delivery->company_id,
                        $item->product,
                        $delivery->driverLocation,
                        $delivery->sourceLocation,
                        (float) $item->quantity,
                        'return',
                        $actor,
                        $delivery,
                        'Delivery cancelled; stock returned to warehouse.'
                    );
                }
            }

            $delivery->update(['status' => 'cancelled']);

            return $this->freshDelivery($delivery);
        });
    }

    private function freshDelivery(Delivery $delivery): Delivery
    {
        return $delivery->fresh([
            'items.product',
            'customer.location.balances.product',
            'driver',
            'sourceLocation',
            'driverLocation.balances.product',
            'documents.uploader',
        ]);
    }
}
