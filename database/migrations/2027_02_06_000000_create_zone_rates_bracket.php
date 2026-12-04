<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What the Levelling tab of the app reads for its zone figures: for the characters of a class that played in a zone at a ten-level bracket, the quartiles of
 * the XP an hour they made there, and `n`, the characters they come from. `bracket` is the lowest level of the bracket (40 for levels 40 to 49); `zone_id` is
 * the decoder's zone id, a uiMapID or the negative instanceMapID. A new table nothing else reads, so the release before it is unaffected. Rebuilt daily with
 * `character_rates_bracket`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('zone_rates_bracket', function (Blueprint $table): void {
            $table->unsignedInteger('ruleset_id');
            $table->string('class', 32);
            $table->unsignedSmallInteger('bracket');
            $table->integer('zone_id');
            $table->unsignedInteger('n');
            $table->double('q1');
            $table->double('median');
            $table->double('q3');
            $table->timestampTz('updated_at');
            $table->primary(['ruleset_id', 'class', 'bracket', 'zone_id']);
        });
    }
};
