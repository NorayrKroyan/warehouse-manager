<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('products', 'package_size') || ! Schema::hasColumn('products', 'package_unit')) {
            return;
        }

        DB::table('products')
            ->select(['id', 'unit', 'package_size', 'package_unit'])
            ->orderBy('id')
            ->chunkById(200, function ($products) {
                foreach ($products as $product) {
                    if (! is_numeric($product->unit)) {
                        continue;
                    }

                    DB::table('products')->where('id', $product->id)->update([
                        'package_size' => $product->package_size ?? (float) $product->unit,
                        'package_unit' => $product->package_unit ?: 'ml',
                        'unit' => 'pcs',
                        'updated_at' => now(),
                    ]);
                }
            });
    }

    public function down(): void
    {
        // This data cleanup is intentionally not reversed.
    }
};
