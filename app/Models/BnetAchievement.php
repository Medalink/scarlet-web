<?php

namespace App\Models;

use App\Support\Battlenet\AchievementKind;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What one Blizzard achievement is about (docs/DESIGN.md, History): `subject` is the `PlayerClass` value of a level
 * achievement, the profession id of a skill achievement and the zone name of a zone achievement; `amount` is its level or skill.
 *
 * @property int $id
 * @property string $name
 * @property int $category_id
 * @property string $category
 * @property bool $account_wide
 * @property AchievementKind $kind
 * @property string|null $subject
 * @property int|null $amount
 * @property Carbon $read_at
 */
class BnetAchievement extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['account_wide' => 'boolean', 'kind' => AchievementKind::class, 'read_at' => 'datetime'];
    }
}
