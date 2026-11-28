<?php

namespace App\Actions\Account;

use App\Models\Account;
use Illuminate\Support\Facades\DB;

class ShowInstallStorage
{
    /**
     * The parts each install of the account lists, from `part_claims`, with their size before compression. One
     * grouped join from `installs.account_id` through `part_claims.install_id` to `parts`. The planner picks a hash
     * join over per-claim index probes, which measured six times slower on a million parts.
     *
     * @return list<array{id: string, name: string, revoked: bool, parts: int, bytes: int}>
     */
    public function handle(Account $account): array
    {
        $installs = $account->installs()->select(['id', 'name', 'revoked_at', 'created_at'])->orderBy('created_at')->get();
        $claims = DB::table('installs')
            ->join('part_claims', 'part_claims.install_id', '=', 'installs.id')
            ->join('parts', 'parts.id', '=', 'part_claims.part_id')
            ->where('installs.account_id', $account->id)
            ->groupBy('part_claims.install_id')
            ->selectRaw('part_claims.install_id, count(*) as parts, sum(parts.raw_bytes) as bytes')
            ->get()
            ->keyBy('install_id');

        return array_values($installs->map(fn ($install): array => [
            'id' => $install->id,
            'name' => $install->name ?? 'Scarlet app',
            'revoked' => $install->isRevoked(),
            'parts' => (int) ($claims[$install->id]->parts ?? 0),
            'bytes' => (int) ($claims[$install->id]->bytes ?? 0),
        ])->all());
    }
}
