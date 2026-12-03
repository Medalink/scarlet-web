<?php

use App\Jobs\RefreshAppReleases;
use App\Jobs\RefreshFarmingBoard;
use App\Support\FarmingFilter;
use Illuminate\Support\Facades\Schedule;

Schedule::command('ingest:sweep')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('horizon:snapshot')->everyFiveMinutes()->onOneServer();
Schedule::command('search:scores')->hourly()->withoutOverlapping()->onOneServer();
Schedule::command('prices:pull')->everyFifteenMinutes()->withoutOverlapping()->onOneServer();
// A safety net: sessions that sit under another ruleset than their character's are decoded again.
Schedule::command('rulesets:refile')->dailyAt('04:30')->withoutOverlapping()->onOneServer();
Schedule::command('api-calls:prune')->dailyAt('03:50')->withoutOverlapping()->onOneServer();
Schedule::command('feats:refresh')->dailyAt('04:10')->withoutOverlapping()->onOneServer();
Schedule::command('loot:rebuild-keyed')->dailyAt('04:20')->withoutOverlapping()->onOneServer();
Schedule::command('sales:rebuild')->everyTenMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('ingest:redecode --outdated')->everyTenMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('sessions:rates')->dailyAt('04:40')->withoutOverlapping()->onOneServer();
Schedule::command('characters:rates')->dailyAt('04:45')->withoutOverlapping()->onOneServer();
Schedule::command('feats:shares')->dailyAt('04:50')->withoutOverlapping()->onOneServer();
Schedule::command('battlenet:enroll')->hourly()->withoutOverlapping()->onOneServer();
Schedule::command('battlenet:enqueue')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('battlenet:guilds')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('battlenet:names')->hourly()->withoutOverlapping()->onOneServer();
Schedule::command('battlenet:achievements')->dailyAt('00:20')->withoutOverlapping()->onOneServer();
Schedule::command('battlenet:item-icons')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('auctions:map-houses')->everySixHours()->withoutOverlapping()->onOneServer();
Schedule::command('auctions:pull')->hourlyAt(7)->withoutOverlapping()->onOneServer();
Schedule::command('auctions:roll')->dailyAt('00:25')->withoutOverlapping()->onOneServer();
Schedule::command('battlenet:purge-hidden')->dailyAt('03:30')->withoutOverlapping()->onOneServer();
Schedule::command('renders:prune')->dailyAt('03:40')->withoutOverlapping()->onOneServer();
Schedule::command('addon-errors:report')->hourly()->onOneServer();
Schedule::job(new RefreshFarmingBoard(FarmingFilter::EVERYONE))->everyTenMinutes()->when(fn (): bool => (int) config('scarlet.farming_cache_seconds') > 0)->onOneServer();
Schedule::job(new RefreshAppReleases)->everyFiveMinutes()->onOneServer();
