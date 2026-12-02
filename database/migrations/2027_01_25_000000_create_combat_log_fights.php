<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Decoder version 33 (docs/ROWS.md, docs/DESIGN.md "Combat log fights"): the eight `fight_*` fact hypertables of the
 * `combatlog` group, which hold what one uploader's log said, and the plain tables a page reads to count a fight once:
 * `combatants`, `fights`, `fight_sources` and `fight_combatants`.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->fact('fight_uploads', function (Blueprint $table): void {
            $table->integer('fight_no');
            $table->string('kind', 1);
            $table->string('encounter_ids', 64)->nullable();
            $table->integer('difficulty_id')->nullable();
            $table->smallInteger('group_size')->nullable();
            $table->boolean('success')->nullable();
            $table->decimal('seconds', 9, 2)->nullable();
            $table->string('instance_key', 64)->nullable();
            $table->integer('events')->default(0);
            $table->string('name', 255)->nullable();
            $table->index('instance_key');
        });
        $this->fact('fight_players', function (Blueprint $table): void {
            $table->integer('fight_no');
            $table->smallInteger('p');
            $table->string('guid', 48);
            $table->string('name', 80)->nullable();
            $table->string('class_file', 32)->nullable();
            $table->integer('spec_id')->nullable();
            $table->smallInteger('player_level')->nullable();
            $table->decimal('active_seconds', 9, 2)->nullable();
            $table->boolean('logger')->default(false);
            $table->index('guid');
        });
        $this->fact('fight_loadouts', function (Blueprint $table): void {
            $table->integer('fight_no');
            $table->smallInteger('p');
            $table->jsonb('stats');
            $table->jsonb('talents');
            $table->jsonb('gear');
            $table->jsonb('auras');
        });
        $this->fact('fight_spells', function (Blueprint $table): void {
            $table->integer('fight_no');
            $table->string('kind', 1);
            $table->smallInteger('p');
            $table->integer('by_npc')->nullable();
            $table->integer('spell_id');
            $table->bigInteger('amount')->default(0);
            $table->bigInteger('overflow')->default(0);
            $table->integer('count')->default(0);
            $table->integer('crits')->default(0);
            $table->integer('misses')->default(0);
            $table->bigInteger('absorbed')->default(0);
        });
        $this->fact('fight_creatures', function (Blueprint $table): void {
            $table->integer('fight_no');
            $table->integer('npc_id');
            $table->integer('seen')->default(0);
            $table->integer('died')->default(0);
            $table->bigInteger('damage')->default(0);
            $table->index('npc_id');
        });
        $this->fact('fight_actions', function (Blueprint $table): void {
            $table->integer('fight_no');
            $table->string('kind', 1);
            $table->smallInteger('p');
            $table->integer('spell_id');
            $table->integer('extra_spell_id')->nullable();
            $table->integer('count')->default(0);
        });
        $this->fact('fight_deaths', function (Blueprint $table): void {
            $table->integer('fight_no');
            $table->smallInteger('p');
            $table->decimal('seconds', 9, 2)->nullable();
            $table->integer('x')->nullable();
            $table->integer('y')->nullable();
            $table->integer('ui_map_id')->nullable();
            $table->jsonb('hits');
        });
        $this->fact('fight_auras', function (Blueprint $table): void {
            $table->integer('fight_no');
            $table->smallInteger('p');
            $table->string('type', 1);
            $table->integer('spell_id');
            $table->decimal('seconds', 9, 2)->nullable();
            $table->integer('applies')->default(0);
            $table->integer('max_stacks')->nullable();
        });

        Schema::create('combatants', function (Blueprint $table): void {
            $table->id();
            $table->string('guid', 48)->unique();
            $table->string('name', 80)->nullable();
            $table->string('class_file', 32)->nullable();
            $table->timestampTz('first_seen_at');
            $table->timestampTz('last_seen_at');
        });
        Schema::create('fights', function (Blueprint $table): void {
            $table->id();
            $table->string('kind', 1);
            $table->string('instance_key', 64)->nullable();
            $table->string('encounter_ids', 64)->nullable();
            $table->integer('difficulty_id')->nullable();
            $table->smallInteger('group_size')->nullable();
            $table->boolean('success')->nullable();
            $table->string('name', 255)->nullable();
            $table->decimal('seconds', 9, 2)->nullable();
            $table->integer('events')->default(0);
            $table->timestampTz('first_start_at');
            $table->timestampTz('last_start_at');
            $table->timestampTz('ended_at');
            $table->smallInteger('uploads');
            $table->unsignedBigInteger('source_character_id');
            $table->unsignedBigInteger('source_session_start');
            $table->integer('source_fight_no');
            $table->index('instance_key');
            $table->index('first_start_at');
        });
        Schema::create('fight_sources', function (Blueprint $table): void {
            $table->unsignedBigInteger('character_id');
            $table->unsignedBigInteger('session_start');
            $table->integer('fight_no');
            $table->foreignId('fight_id')->constrained('fights')->cascadeOnDelete();
            $table->timestampTz('started_at');
            $table->timestampTz('ended_at');
            $table->integer('events')->default(0);
            $table->primary(['character_id', 'session_start', 'fight_no']);
            $table->index('fight_id');
        });
        Schema::create('fight_combatants', function (Blueprint $table): void {
            $table->foreignId('fight_id')->constrained('fights')->cascadeOnDelete();
            $table->foreignId('combatant_id')->constrained('combatants')->restrictOnDelete();
            $table->unsignedBigInteger('character_id');
            $table->unsignedBigInteger('session_start');
            $table->integer('fight_no');
            $table->smallInteger('p');
            $table->timestampTz('at');
            $table->primary(['fight_id', 'combatant_id']);
            $table->index('combatant_id');
        });
    }

    /** A fact hypertable: the columns every fact row has, then its own, with chunks of 7 days. */
    private function fact(string $name, Closure $columns): void
    {
        Schema::create($name, function (Blueprint $table) use ($columns): void {
            $table->timestampTz('at');
            $table->unsignedBigInteger('character_id');
            $table->unsignedBigInteger('session_start');
            $table->unsignedInteger('ruleset_id');
            $table->smallInteger('level')->nullable();
            $table->integer('zone_id')->nullable();
            $table->boolean('counted')->default(true);
            $columns($table);
            $table->index(['character_id', 'session_start', 'fight_no']);
            $table->index(['character_id', 'at']);
        });
        DB::statement('select create_hypertable(?::regclass, by_range(\'at\', ?::interval), create_default_indexes => false)', [$name, '7 days']);
    }
};
