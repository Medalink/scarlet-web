<?php

namespace App\Actions\Earnings;

use App\Models\Account;
use App\Support\EarningsPeriod;
use App\Support\EarningsScope;
use App\Support\EarningsSubject;

class ResolveEarningsSubject
{
    /** The characters an earnings read covers for the account and a period; null when the name is not one of the account's characters. */
    public function handle(Account $account, ?string $character, EarningsPeriod $period): ?EarningsSubject
    {
        /** @var array<int, string> $own */
        $own = $account->characters()->orderBy('name_key')->pluck('name', 'id')->map(fn (mixed $name): string => (string) $name)->all();
        $chosen = $character === null ? null : $this->idOf($own, $character);
        if ($character !== null && $chosen === null) {
            return null;
        }

        return new EarningsSubject($own, $chosen, new EarningsScope($chosen === null ? array_keys($own) : [$chosen], $period->since()));
    }

    /** @param  array<int, string>  $own */
    private function idOf(array $own, string $name): ?int
    {
        foreach ($own as $id => $candidate) {
            if (strcasecmp($candidate, $name) === 0) {
                return $id;
            }
        }

        return null;
    }
}
