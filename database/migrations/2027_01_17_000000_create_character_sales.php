<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What a character sold and still holds (docs/DESIGN.md, Sales and holdings): one row per credit, one per unsold lot and
 * one summary per character, all replaced together when the character is rebuilt, plus the lowest vendor asking price
 * seen for each item. None is a hypertable and none belongs to a session. The first three go with their character;
 * `vendor_prices` is reference data like `items` and names no character.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('character_sales', function (Blueprint $table): void {
            $table->foreignId('character_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('item_id');
            $table->unsignedBigInteger('units');
            $table->bigInteger('copper');
            $table->string('via', 8);
            $table->timestampTz('obtained_at');
            $table->timestampTz('sold_at');
            $table->index(['character_id', 'item_id']);
        });

        Schema::create('character_holdings', function (Blueprint $table): void {
            $table->foreignId('character_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('item_id');
            $table->unsignedBigInteger('units');
            $table->timestampTz('obtained_at');
            $table->index(['character_id', 'item_id']);
        });

        Schema::create('character_sale_summaries', function (Blueprint $table): void {
            $table->foreignId('character_id')->primary()->constrained()->cascadeOnDelete();
            $table->string('status', 8);
            $table->jsonb('missing_groups');
            $table->bigInteger('total');
            $table->bigInteger('attributed');
            $table->bigInteger('unattributed');
            $table->unsignedInteger('auction_sales');
            $table->unsignedInteger('vendor_sales');
            $table->unsignedInteger('unpaid_notices');
            $table->timestampTz('built_at');
            $table->timestampTz('source_at')->nullable();
            $table->unsignedInteger('source_parts');
        });

        Schema::create('vendor_prices', function (Blueprint $table): void {
            $table->unsignedInteger('item_id')->primary();
            $table->bigInteger('copper');
            $table->timestampTz('seen_at');
        });
    }
};
