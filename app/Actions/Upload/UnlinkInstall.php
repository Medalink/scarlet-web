<?php

namespace App\Actions\Upload;

use App\Models\Character;
use App\Models\Install;
use App\Models\LinkCode;
use App\Models\PartClaim;
use App\Models\RefusedGroup;
use Illuminate\Support\Facades\DB;

class UnlinkInstall
{
    /**
     * Detach an install from its account. The account keeps its characters and their data; the install keeps the
     * groups the account refused and loses its access to the account's characters and part claims. A second call
     * changes nothing.
     *
     * @return array{linked: bool, unlinked: bool}
     */
    public function handle(Install $install): array
    {
        return DB::transaction(function () use ($install): array {
            $locked = Install::query()->whereKey($install->id)->lockForUpdate()->first();
            if ($locked === null || $locked->account_id === null) {
                return ['linked' => false, 'unlinked' => false];
            }

            $accountId = $locked->account_id;
            foreach (RefusedGroup::query()->where('account_id', $accountId)->pluck('group_key') as $group) {
                RefusedGroup::query()->insertOrIgnore([['install_id' => $locked->id, 'group_key' => $group, 'created_at' => now()]]);
            }

            Character::query()->where('first_install_id', $locked->id)->lockedInOrder()->pluck('id');
            Character::query()->where('first_install_id', $locked->id)->update(['first_install_id' => null]);

            DB::table('install_character')
                ->where('install_id', $locked->id)
                ->whereIn('character_id', fn ($ids) => $ids->select('id')->from('characters')->where('account_id', $accountId))
                ->delete();
            PartClaim::query()->where('install_id', $locked->id)->delete();
            LinkCode::query()->where('install_id', $locked->id)->whereNull('used_at')->delete();
            DB::table('install_account_feats')->where('install_id', $locked->id)->delete();

            $locked->account_id = null;
            $locked->linked_at = null;
            $locked->save();

            return ['linked' => false, 'unlinked' => true];
        });
    }
}
