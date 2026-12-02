<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What each uploader's counted sessions called each player GUID (docs/DESIGN.md, Combat log fights, Names): one row per
 * session, GUID, name and class file, so a name is elected by how many uploaders gave it without reading every
 * compressed chunk of `fight_players`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('combatant_votes', function (Blueprint $table): void {
            $table->foreignId('character_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('session_start');
            $table->string('guid', 48);
            $table->string('name', 80)->nullable();
            $table->string('class_file', 32)->nullable();
            $table->boolean('logger')->default(false);
            $table->index(['character_id', 'session_start']);
            $table->index('guid');
        });

        DB::statement(
            'insert into combatant_votes (character_id, session_start, guid, name, class_file, logger)
             select distinct character_id, session_start, guid, name, class_file, logger
             from fight_players where counted and character_id in (select id from characters)'
        );
    }
};
