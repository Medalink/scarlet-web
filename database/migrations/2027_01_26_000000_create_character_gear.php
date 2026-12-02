<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What a character wears (docs/DESIGN.md, `character_gear`): one row per character and equipment slot, the state the
 * latest of the character's sessions left it in, from the decoder's `gear` rows. `item_id` is null for an emptied slot;
 * a null enchant, gems or tooltip was not read, while an enchant of 0 and empty gems are read and mean none. The table
 * fills when the scheduler decodes the stored sessions again for the new decoder version (docs/DESIGN.md, Re-decode).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('character_gear', function (Blueprint $table): void {
            $table->unsignedBigInteger('character_id');
            $table->unsignedSmallInteger('slot');
            $table->integer('item_id')->nullable();
            $table->integer('suffix_id')->nullable();
            $table->integer('enchant_id')->nullable();
            $table->text('gems')->nullable();
            $table->text('tooltip')->nullable();
            $table->timestampTz('at');
            $table->primary(['character_id', 'slot']);
            $table->foreign('character_id')->references('id')->on('characters')->cascadeOnDelete();
        });
    }
};
