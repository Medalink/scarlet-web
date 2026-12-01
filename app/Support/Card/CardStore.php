<?php

namespace App\Support\Card;

use RuntimeException;

/** The cards drawn so far: one PNG for each entity, at the stamp it was drawn for, under `storage/framework/cards`. */
final class CardStore
{
    public function path(CardKind $kind, string $key, string $stamp): string
    {
        return $this->folder($kind).'/'.$this->name($key).'-'.$stamp.'.png';
    }

    /** Writes the card of an entity at its stamp and deletes the cards the entity had before. */
    public function keep(CardKind $kind, string $key, string $stamp, string $png): void
    {
        $folder = $this->folder($kind);
        if (! is_dir($folder) && ! mkdir($folder, 0775, true) && ! is_dir($folder)) {
            throw new RuntimeException('The card folder cannot be made.');
        }
        $path = $this->path($kind, $key, $stamp);
        $temporary = $path.'.'.bin2hex(random_bytes(4)).'.tmp';
        if (file_put_contents($temporary, $png) === false || ! rename($temporary, $path)) {
            throw new RuntimeException('The card cannot be written.');
        }
        foreach (glob($folder.'/'.$this->name($key).'-*.png') ?: [] as $earlier) {
            if ($earlier !== $path) {
                unlink($earlier);
            }
        }
    }

    private function folder(CardKind $kind): string
    {
        return storage_path('framework/cards/'.$kind->value);
    }

    private function name(string $key): string
    {
        return substr(sha1(mb_strtolower($key)), 0, 20);
    }
}
