<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The XOR of the first 8 bytes of the ids of the parts a character's sales were built from, beside the time of the
 * newest part and their number (docs/DESIGN.md, Sales and holdings). Part times have a precision of one second, so a
 * different set of parts can have the same newest time and the same number. A summary built before the column has
 * none and is built again once.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('character_sale_summaries', function (Blueprint $table): void {
            $table->bigInteger('source_digest')->nullable();
        });
    }
};
