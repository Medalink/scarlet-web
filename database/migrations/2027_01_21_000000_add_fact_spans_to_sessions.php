<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `sessions.fact_spans`: for each fact table a decode wrote to, the first and last `at` of its rows in epoch seconds
 * (docs/DESIGN.md, Data model). A session stored before the column has null, and its next decode deletes from every
 * table over all time, then writes the spans.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sessions', function (Blueprint $table): void {
            $table->jsonb('fact_spans')->nullable();
        });
    }
};
