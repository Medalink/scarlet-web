<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `dungeon_runs.run_token`: the addon's run token from the `RJ` lines (docs/ROWS.md). A run stored before it has null, and
 * decoder version 29 decodes its session again. The column has no index: a shared run is looked up by the viewed run's
 * token among a character's own few runs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dungeon_runs', function (Blueprint $table): void {
            $table->string('run_token', 10)->nullable();
        });
    }
};
