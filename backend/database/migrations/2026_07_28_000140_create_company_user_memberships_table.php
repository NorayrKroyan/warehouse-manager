<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_user_memberships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('business_customer_id')->nullable()->constrained()->nullOnDelete();
            $table->enum('role', ['company_admin', 'warehouse_manager', 'driver', 'customer_user'])->index();
            $table->enum('status', ['pending', 'active', 'disabled'])->default('active')->index();
            $table->timestamps();

            $table->unique(['company_id', 'user_id']);
        });

        DB::table('users')
            ->whereNotNull('company_id')
            ->where('role', '!=', 'super_admin')
            ->orderBy('id')
            ->each(function ($user) {
                DB::table('company_user_memberships')->updateOrInsert(
                    [
                        'company_id' => $user->company_id,
                        'user_id' => $user->id,
                    ],
                    [
                        'business_customer_id' => $user->business_customer_id ?? null,
                        'role' => $user->role,
                        'status' => $user->status,
                        'created_at' => $user->created_at ?? now(),
                        'updated_at' => now(),
                    ]
                );
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_user_memberships');
    }
};
