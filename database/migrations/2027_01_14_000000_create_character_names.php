<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The names a character held before it was renamed (docs/DESIGN.md, Renames): one row per character and former
 * name, so the address of an old name can send a visitor to the character's current page.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('character_names', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('character_id')->constrained()->cascadeOnDelete();
            $table->string('name_key', 64);
            $table->string('name', 64);
            $table->timestampTz('renamed_at');
            $table->unique(['character_id', 'name_key']);
            $table->index(['name_key', 'renamed_at']);
        });
    }
};
