<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Členové střediskové rady a obsazení funkcí ze skautISu, skryté role a inventář
 * (původní skripty 015–020).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('council_members', function (Blueprint $table): void {
            $table->id();
            $table->integer('skautis_user_id')->unique();
            $table->string('name');
            $table->string('role_name')->default('');
            $table->timestamp('synced_at')->useCurrent();
        });

        Schema::create('unit_functions', function (Blueprint $table): void {
            $table->id();
            $table->bigInteger('skautis_function_id')->unique();
            $table->string('person_name');
            $table->string('function_name');
            $table->string('unit_name')->default('');
            $table->date('valid_from')->nullable();
            $table->date('valid_to')->nullable();
            $table->timestamp('synced_at')->useCurrent();
        });

        Schema::table('known_roles', function (Blueprint $table): void {
            $table->boolean('hidden')->default(false);
        });

        Schema::create('inventory_items', function (Blueprint $table): void {
            $table->id();
            $table->string('inventory_number', 20)->unique();
            $table->string('name');
            $table->foreignId('category_id')->nullable()->constrained('lookups')->nullOnDelete();
            $table->foreignId('acquisition_method_id')->nullable()->constrained('lookups')->nullOnDelete();
            $table->date('acquired_on')->nullable();
            $table->date('booked_on')->nullable();
            $table->string('document', 100)->default('');
            $table->decimal('price', 12, 2)->nullable();
            $table->decimal('current_price', 12, 2)->nullable();
            $table->foreignId('warehouse_id')->nullable()->constrained('lookups')->nullOnDelete();
            $table->date('disposed_on')->nullable();
            $table->string('disposal_note')->default('');
            $table->decimal('disposal_price', 12, 2)->nullable();
            $table->text('note')->nullable();
            $table->string('photo', 100)->default('');
            $table->timestamp('created_at')->useCurrent();
        });

        if (! DB::table('lookups')->where('type', 'acquisition_method')->exists()) {
            foreach (['Koupě', 'Dar', 'Vlastní výroba'] as $index => $label) {
                DB::table('lookups')->insert(['type' => 'acquisition_method', 'label' => $label, 'position' => $index + 1]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_items');
        Schema::table('known_roles', function (Blueprint $table): void {
            $table->dropColumn('hidden');
        });
        Schema::dropIfExists('unit_functions');
        Schema::dropIfExists('council_members');
        DB::table('lookups')->whereIn('type', ['acquisition_method', 'warehouse', 'inventory_category'])->delete();
    }
};
