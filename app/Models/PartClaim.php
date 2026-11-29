<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * An install that listed a part. The part stays while any install claims it.
 *
 * @property string $install_id
 * @property string|null $name_key the name the part was listed under; null counts as no linked name (ClaimScope)
 */
class PartClaim extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $guarded = [];
}
