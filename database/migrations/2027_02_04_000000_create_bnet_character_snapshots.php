<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One dated snapshot of a character's Blizzard figures per login (docs/DESIGN.md, Battle.net game data, Snapshots).
 * `login_at` is the character's `last_login_at` the figures describe; `figures` is built from the stored sections.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bnet_character_snapshots', function (Blueprint $table): void {
            $table->unsignedBigInteger('character_id');
            $table->timestampTz('login_at');
            $table->smallInteger('level')->nullable();
            $table->jsonb('figures');
            $table->timestampTz('created_at');
            $table->timestampTz('updated_at');
            $table->primary(['character_id', 'login_at']);
            $table->foreign('character_id')->references('id')->on('bnet_characters')->cascadeOnDelete();
        });
    }
};
