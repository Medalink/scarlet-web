<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The icon file id Blizzard's item media gives an item the art map lacks (docs/DESIGN.md, Battle.net game data, Item
 * icons). A null `file_id` is a miss, asked again at `next_at`; `url` is set only for an icon the site keeps its own copy of.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bnet_item_icons', function (Blueprint $table): void {
            $table->unsignedBigInteger('item_id')->primary();
            $table->unsignedBigInteger('file_id')->nullable();
            $table->text('url')->nullable();
            $table->timestampTz('checked_at');
            $table->timestampTz('next_at')->nullable();
            $table->index('next_at');
        });
    }
};
