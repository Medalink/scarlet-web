<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Where a rebuild of a character's sales writes its rows before it swaps them in (docs/DESIGN.md, Sales and holdings):
 * the columns of `character_sales` and `character_holdings`, plus the build that wrote them and when. They go with
 * their character, and a build deletes its own rows when it ends.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('character_sales_staging', function (Blueprint $table): void {
            $table->uuid('build');
            $table->foreignId('character_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('item_id');
            $table->unsignedBigInteger('units');
            $table->bigInteger('copper');
            $table->string('via', 8);
            $table->timestampTz('obtained_at');
            $table->timestampTz('sold_at');
            $table->timestampTz('staged_at')->useCurrent();
            $table->index(['character_id', 'build']);
        });

        Schema::create('character_holdings_staging', function (Blueprint $table): void {
            $table->uuid('build');
            $table->foreignId('character_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('item_id');
            $table->unsignedBigInteger('units');
            $table->timestampTz('obtained_at');
            $table->timestampTz('staged_at')->useCurrent();
            $table->index(['character_id', 'build']);
        });
    }
};
