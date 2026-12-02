<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A character's latest stats (docs/DESIGN.md, `character_stats`): one row per character and `SC` key, the value the
 * latest of the character's sessions read and the time of that line, from the decoder's `stats` rows. The table fills
 * when the scheduler decodes the stored sessions again for the new decoder version (docs/DESIGN.md, Re-decode).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('character_stats', function (Blueprint $table): void {
            $table->unsignedBigInteger('character_id');
            $table->string('key', 16);
            $table->double('value');
            $table->timestampTz('at');
            $table->primary(['character_id', 'key']);
            $table->foreign('character_id')->references('id')->on('characters')->cascadeOnDelete();
        });
    }
};
