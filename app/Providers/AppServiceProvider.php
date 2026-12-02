<?php

namespace App\Providers;

use App\Actions\Feats\ShowCharacterFeats;
use App\Actions\Public\ResolveNames;
use App\Support\ClientAddress;
use App\Support\CountedLoot;
use App\Support\HiddenPlayers;
use App\Support\RollupRead;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use SocialiteProviders\Battlenet\BattlenetExtendSocialite;
use SocialiteProviders\Manager\SocialiteWasCalled;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(RollupRead::class);
        $this->app->scoped(CountedLoot::class);
        $this->app->scoped(ResolveNames::class);
        $this->app->scoped(HiddenPlayers::class);
        $this->app->scoped(ShowCharacterFeats::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Sign in with Battle.net: the Socialite provider registers itself only when this listener is attached.
        Event::listen(SocialiteWasCalled::class, BattlenetExtendSocialite::class);
        Event::listen(DiagnosingHealth::class, fn () => DB::select('select 1'));

        RateLimiter::for('account', fn ($request) => Limit::perMinute((int) config('scarlet.rate.account.per_minute'))->by(ClientAddress::bucket($request)));
    }
}
