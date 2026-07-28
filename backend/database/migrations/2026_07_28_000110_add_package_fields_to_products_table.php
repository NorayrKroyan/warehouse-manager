<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('products', 'package_size')) {
            Schema::table('products', function (Blueprint $table) {
                $table->decimal('package_size', 12, 3)->nullable()->after('unit');
            });
        }

        if (! Schema::hasColumn('products', 'package_unit')) {
            Schema::table('products', function (Blueprint $table) {
                $table->string('package_unit', 20)->nullable()->after('package_size');
            });
        }
    }

    public function down(): void
    {
        $columns = [];
        if (Schema::hasColumn('products', 'package_size')) {
            $columns[] = 'package_size';
        }
        if (Schema::hasColumn('products', 'package_unit')) {
            $columns[] = 'package_unit';
        }
        if ($columns !== []) {
            Schema::table('products', function (Blueprint $table) use ($columns) {
                $table->dropColumn($columns);
            });
        }
    }
};
