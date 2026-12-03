<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What each Blizzard achievement means (docs/DESIGN.md, Battle.net game data, History), read from the static data once a day. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bnet_achievements', function (Blueprint $table): void {
            $table->unsignedBigInteger('id')->primary();
            $table->string('name', 255);
            $table->unsignedBigInteger('category_id');
            $table->string('category', 255);
            $table->boolean('account_wide');
            $table->string('kind', 16);
            $table->string('subject', 255)->nullable();
            $table->unsignedInteger('amount')->nullable();
            $table->timestampTz('read_at');
            $table->index('kind');
        });
    }
};
