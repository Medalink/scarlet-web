<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The webhooks a player opted in to and the ledger of what each one was sent (docs/DESIGN.md, Discord webhooks).
 * `url` holds the encrypted webhook URL; `discord_posts` is unique on the webhook and the fact, which is what lets
 * a retry or a decode of the same session post once only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('discord_webhooks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->string('scope', 16);
            $table->text('url');
            $table->jsonb('events')->default('[]');
            $table->timestampTz('disabled_at')->nullable();
            $table->unsignedSmallInteger('disabled_status')->nullable();
            $table->timestampsTz();
            $table->unique(['account_id', 'scope']);
        });

        Schema::create('discord_posts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('discord_webhook_id')->constrained()->cascadeOnDelete();
            $table->string('fact_key', 96);
            $table->timestampTz('claimed_at')->nullable();
            $table->timestampTz('posted_at')->nullable();
            $table->timestampTz('created_at');
            $table->unique(['discord_webhook_id', 'fact_key']);
        });
    }
};
