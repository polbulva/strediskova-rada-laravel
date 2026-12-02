<?php

use App\Support\InventoryLabels;
use App\Support\InventoryLocations;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Příprava na inventarizaci skenováním: stálý kód štítku u položky a místa, vlastní čárový kód,
 * kdy a kde byla položka naposledy viděna a historie přesunů.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_items', function (Blueprint $table): void {
            $table->string('label_code', 10)->nullable()->unique();
            $table->string('barcode', 100)->nullable()->unique();
            $table->timestamp('last_seen_at')->nullable();
            $table->foreignId('last_seen_location_id')->nullable()->constrained('lookups')->nullOnDelete();
        });

        Schema::table('lookups', function (Blueprint $table): void {
            $table->string('code', 10)->nullable()->unique();
        });

        Schema::create('inventory_movements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('inventory_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('from_location_id')->nullable()->constrained('lookups')->nullOnDelete();
            $table->foreignId('to_location_id')->nullable()->constrained('lookups')->nullOnDelete();
            $table->string('from_label')->default('');
            $table->string('to_label')->default('');
            $table->string('source', 20);
            $table->string('user_name')->default('');
            $table->timestamp('created_at')->useCurrent();
            $table->index(['inventory_item_id', 'created_at']);
        });

        foreach (DB::table('inventory_items')->whereNull('label_code')->pluck('id') as $id) {
            DB::table('inventory_items')->where('id', $id)->update(['label_code' => InventoryLabels::newCode()]);
        }
        InventoryLocations::ensureCodes();
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_movements');
        Schema::table('lookups', function (Blueprint $table): void {
            $table->dropUnique(['code']);
            $table->dropColumn('code');
        });
        Schema::table('inventory_items', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('last_seen_location_id');
            $table->dropUnique(['label_code']);
            $table->dropUnique(['barcode']);
            $table->dropColumn(['label_code', 'barcode', 'last_seen_at']);
        });
    }
};
