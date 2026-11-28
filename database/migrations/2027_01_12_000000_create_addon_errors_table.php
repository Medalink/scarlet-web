<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The errors Scarlet's own code hit, from the `ER` lines of the `errors` group (docs/DESIGN.md, Scarlet errors): one
 * row per session and signature, the highest count the session wrote and the stack of its last line. Only the admin
 * page reads it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('addon_errors', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('character_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('session_start');
            $table->string('kind', 1);
            $table->string('place', 80);
            $table->string('message', 240);
            $table->unsignedInteger('count');
            $table->timestampTz('first_at');
            $table->timestampTz('last_at');
            $table->string('stack', 700);
            $table->unique(['character_id', 'session_start', 'kind', 'place', 'message']);
            $table->index('last_at');
        });
    }
};
