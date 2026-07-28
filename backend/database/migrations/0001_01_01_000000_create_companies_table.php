<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration { public function up(): void { Schema::create('companies', function(Blueprint $t){$t->id();$t->string('name');$t->string('slug')->unique();$t->string('registration_number')->nullable();$t->string('email')->nullable();$t->string('phone')->nullable();$t->text('address')->nullable();$t->enum('status',['pending','active','suspended','rejected'])->default('pending')->index();$t->boolean('self_registered')->default(false);$t->timestamp('approved_at')->nullable();$t->unsignedBigInteger('approved_by')->nullable();$t->json('settings')->nullable();$t->timestamps();}); } public function down(): void {Schema::dropIfExists('companies');}};
