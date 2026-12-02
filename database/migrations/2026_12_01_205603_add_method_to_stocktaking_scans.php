<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Jak se položka v inventarizaci potvrdila: naskenováním štítku, nebo ručně (věc bez štítku).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stocktaking_scans', function (Blueprint $table): void {
            $table->string('method', 10)->default('scan');
        });
    }

    public function down(): void
    {
        Schema::table('stocktaking_scans', function (Blueprint $table): void {
            $table->dropColumn('method');
        });
    }
};
