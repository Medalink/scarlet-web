<?php

namespace App\Actions\Battlenet;

use App\Models\BnetCharacter;
use App\Support\Battlenet\Render;
use Illuminate\Support\Facades\Storage;

class PruneRenders
{
    /**
     * Deletes the render files no row names that were last written more than `render_grace_days` ago. A file stops
     * being named when its row takes another address or is deleted; replacing a file touches the old one, so its grace
     * starts then.
     *
     * @return int how many files were deleted
     */
    public function handle(): int
    {
        $disk = Storage::disk('renders');
        $named = array_flip(BnetCharacter::query()->pluck('main_file')->merge(BnetCharacter::query()->pluck('avatar_file'))->filter()->all());
        $before = now()->subDays((int) config('scarlet.battlenet.render_grace_days'))->getTimestamp();
        $deleted = 0;
        foreach ($disk->allFiles() as $path) {
            $file = basename($path);
            if (isset($named[$file]) || preg_match('/^'.Render::FILE.'$/', $file) !== 1 || $disk->lastModified($path) >= $before) {
                continue;
            }
            if (BnetCharacter::query()->where('main_file', $file)->orWhere('avatar_file', $file)->exists()) {
                continue;
            }
            $disk->delete($path);
            $deleted++;
        }

        return $deleted;
    }
}
