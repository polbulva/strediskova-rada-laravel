<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Inventarizace skenováním: inventarizace (pro celé středisko nebo jedno místo s podmísty) a její skeny.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stocktakings', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->foreignId('location_id')->nullable()->constrained('lookups')->nullOnDelete();
            $table->string('started_by')->default('');
            $table->timestamp('closed_at')->nullable();
            $table->string('closed_by')->default('');
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('stocktaking_scans', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('stocktaking_id')->constrained()->cascadeOnDelete();
            $table->foreignId('inventory_item_id')->nullable()->constrained()->nullOnDelete();
            $table->string('code', 100)->default('');
            $table->foreignId('location_id')->nullable()->constrained('lookups')->nullOnDelete();
            $table->foreignId('expected_location_id')->nullable()->constrained('lookups')->nullOnDelete();
            $table->string('location_label')->default('');
            $table->string('expected_label')->default('');
            $table->string('result', 20);
            $table->string('scan_uuid', 64)->nullable()->index();
            $table->string('user_name')->default('');
            $table->timestamp('scanned_at')->useCurrent();
            $table->index(['stocktaking_id', 'inventory_item_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stocktaking_scans');
        Schema::dropIfExists('stocktakings');
    }
};
