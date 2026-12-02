<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * The name of a game thing a stored section keeps by id only (`App\Support\Battlenet\CatalogKind`): kept once here.
 *
 * @property string $kind
 * @property int $id
 * @property string $name
 */
class BnetCatalog extends Model
{
    protected $table = 'bnet_catalog';

    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = 'id';

    protected $guarded = [];
}
