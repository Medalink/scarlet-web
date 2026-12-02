<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The files of a character's render that the site holds (docs/DESIGN.md, Battle.net game data, Renders): the name is the
 * sha1 of the address the media section named plus the extension of what came back, so the column says both which
 * address the file is of and where it is.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bnet_characters', function (Blueprint $table): void {
            $table->string('main_file', 48)->nullable();
            $table->string('avatar_file', 48)->nullable();
        });
    }
};
