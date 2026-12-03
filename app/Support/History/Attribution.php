<?php

namespace App\Support\History;

/** Whom an achievement belongs to, and whether Scarlet's own time for the same moment is within the allowed minutes of it. */
final readonly class Attribution
{
    public function __construct(public HistoryScope $scope, public bool $agrees) {}
}
