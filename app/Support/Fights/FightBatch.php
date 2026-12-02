<?php

namespace App\Support\Fights;

/** Uploads read together, and each one's players by GUID. */
final readonly class FightBatch
{
    /**
     * @param  list<FightUpload>  $uploads
     * @param  array<string, array<string, FightPlayer>>  $players  upload key => guid => the upload's row for that player
     */
    public function __construct(public array $uploads, public array $players) {}
}
