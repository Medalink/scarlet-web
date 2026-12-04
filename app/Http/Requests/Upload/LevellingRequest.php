<?php

namespace App\Http\Requests\Upload;

/** GET /api/v1/installs/me/levelling/{character}: the levelling comparisons of the character named in the path. */
class LevellingRequest extends UploadRequest
{
    public function character(): string
    {
        return (string) $this->route('character');
    }
}
