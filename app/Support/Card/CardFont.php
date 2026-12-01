<?php

namespace App\Support\Card;

use RuntimeException;

/** The site's three typefaces, as the files the pages load. */
enum CardFont: string
{
    case Display = 'sofia-sans-extra-condensed/files/sofia-sans-extra-condensed-latin-wght-normal';
    case Body = 'sofia-sans/files/sofia-sans-latin-wght-normal';
    case Mono = 'martian-mono/files/martian-mono-latin-wdth-normal';

    private const string PACKAGE = 'node_modules/@fontsource-variable/';

    /**
     * The font file: the one Vite built, since production has `public/build` and no `node_modules`, or the package's
     * own file in a checkout that has not built.
     */
    public function path(): string
    {
        static $paths = [];

        return $paths[$this->value] ??= $this->locate();
    }

    private function locate(): string
    {
        $source = self::PACKAGE.$this->value.'.woff2';
        $manifest = public_path('build/manifest.json');
        $built = is_file($manifest) ? json_decode((string) file_get_contents($manifest), true) : null;
        $file = is_array($built) && is_array($built[$source] ?? null) && is_string($built[$source]['file'] ?? null) ? public_path('build/'.$built[$source]['file']) : null;
        foreach ([$file, base_path($source)] as $path) {
            if ($path !== null && is_file($path)) {
                return $path;
            }
        }

        throw new RuntimeException('The card font '.$this->value.' is neither built nor installed.');
    }
}
