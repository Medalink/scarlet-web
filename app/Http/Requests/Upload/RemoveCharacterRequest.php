<?php

namespace App\Http\Requests\Upload;

/** DELETE /api/v1/upload/characters/{character}: `character` is a `Name-Surname` the install owns. */
class RemoveCharacterRequest extends UploadRequest
{
    public function character(): string
    {
        return (string) $this->route('character');
    }
}
