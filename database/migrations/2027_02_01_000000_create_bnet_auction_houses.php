<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('bnet_auction_houses')) {
            Schema::create('bnet_auction_houses', function (Blueprint $table): void {
                $table->unsignedInteger('house_id')->primary();
                $table->string('region', 8);
                $table->string('name', 64);
                $table->string('faction', 16);
                $table->string('ruleset', 16)->nullable();
                $table->unsignedSmallInteger('score')->nullable();
                $table->string('mapped_by', 16)->nullable();
                $table->timestampTz('mapped_at')->nullable();
                $table->timestampTz('modified_at')->nullable();
                $table->timestampTz('scanned_at')->nullable();
                $table->timestampTz('match_failed_at')->nullable();
                $table->index(['region', 'ruleset', 'faction']);
            });
        }
    }
};
