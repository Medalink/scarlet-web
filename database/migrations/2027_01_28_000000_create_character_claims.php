<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The characters a player claimed with Battle.net (docs/DESIGN.md, Claims with Battle.net), and the BattleTag
 * Battle.net answered for the identity.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('identities', function (Blueprint $table): void {
            $table->string('battletag', 64)->nullable();
        });
        Schema::create('character_claims', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('identity_id')->constrained('identities')->cascadeOnDelete();
            $table->unsignedBigInteger('battlenet_id');
            $table->string('name', 64);
            $table->string('name_key', 64)->unique();
            $table->boolean('hidden')->default(false);
            $table->timestampTz('claimed_at');
            $table->unsignedBigInteger('wow_account_id');
            $table->jsonb('profile');
            $table->index('identity_id');
        });
    }
};
