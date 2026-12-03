<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The class a `specialization` name belongs to, so a page lists the talent trees of a class the character has no points in. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('bnet_catalog', 'parent_id')) {
            return;
        }
        Schema::table('bnet_catalog', function (Blueprint $table): void {
            $table->unsignedBigInteger('parent_id')->nullable();
        });
    }
};
