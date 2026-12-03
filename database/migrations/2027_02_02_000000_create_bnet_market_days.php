<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The days a Blizzard market has stored a scan for. A reader of a past day takes the enabled market's rows when the
 * market has that day and the cell's AHledger rows otherwise (`App\Support\MarketHistory`); the price table's unique
 * index cannot say whether a market has a day without reading its rows, and this table can.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('bnet_market_days')) {
            Schema::create('bnet_market_days', function (Blueprint $table): void {
                $table->string('market_id', 64);
                $table->date('day');
                $table->primary(['market_id', 'day']);
            });
        }

        DB::statement(
            'insert into bnet_market_days (market_id, day) select distinct p.market_id, p.day from market_price_days p join markets m on m.id = p.market_id where m.source = ? on conflict do nothing',
            ['battlenet'],
        );
    }
};
