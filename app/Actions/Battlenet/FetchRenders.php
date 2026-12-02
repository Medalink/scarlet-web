<?php

namespace App\Actions\Battlenet;

use App\Models\BnetCharacter;
use App\Models\BnetCharacterSection;
use App\Support\Battlenet\Client;
use App\Support\Battlenet\Outcome;
use App\Support\Battlenet\Render;
use App\Support\Battlenet\Result;
use App\Support\Battlenet\Section;
use Illuminate\Support\Facades\Storage;

class FetchRenders
{
    public function __construct(private readonly Client $client) {}

    /**
     * Keeps a copy of each render the tier wants at the address the stored media section names. A file is named by the
     * sha1 of its address, so a render whose address did not change is not asked for again; a changed address stores a
     * new file, and the old one waits for `renders:prune`.
     *
     * @return Result Ok when every wanted render is held, Transient when the site was told to slow down or the host
     *                could not be reached, Refused for a render that is gone or not an image the site keeps
     */
    public function handle(BnetCharacter $character): Result
    {
        $media = BnetCharacterSection::query()->where('character_id', $character->id)->where('section', Section::Media->value)->first();
        $last = Result::of(Outcome::Ok);
        foreach ($media === null ? [] : Render::forTier($character->tier) as $render) {
            $url = $media->body[$render->value] ?? null;
            if (! is_string($url) || $url === '') {
                continue;
            }
            $stored = $this->store($character, $render, $url);
            if ($stored->outcome === Outcome::Transient) {
                return $stored;
            }
            $last = $stored->outcome === Outcome::Ok ? $last : $stored;
        }

        return $last;
    }

    private function store(BnetCharacter $character, Render $render, string $url): Result
    {
        $disk = Storage::disk('renders');
        $stem = sha1($url);
        $held = $character->{$render->column()};
        if (is_string($held) && str_starts_with($held, $stem) && $disk->exists(Render::path($held))) {
            return Result::of(Outcome::Ok);
        }
        $file = $this->existing($stem) ?? $this->download($url, $stem);
        if (! is_string($file)) {
            return $file;
        }
        $character->forceFill([$render->column() => $file])->save();
        if (is_string($held) && $held !== $file && $disk->exists(Render::path($held))) {
            touch($disk->path(Render::path($held)));
        }

        return Result::of(Outcome::Ok);
    }

    private function existing(string $stem): ?string
    {
        foreach (['png', 'jpg'] as $extension) {
            if (Storage::disk('renders')->exists(Render::path("{$stem}.{$extension}"))) {
                return "{$stem}.{$extension}";
            }
        }

        return null;
    }

    private function download(string $url, string $stem): string|Result
    {
        $temp = (string) tempnam(sys_get_temp_dir(), 'render');
        try {
            $result = $this->client->download($url, $temp);
            $extension = Render::extension($result->contentType);
            if ($result->outcome !== Outcome::Ok || $extension === null) {
                return $result->outcome === Outcome::Ok ? Result::of(Outcome::Refused) : $result;
            }
            $file = "{$stem}.{$extension}";
            Storage::disk('renders')->put(Render::path($file), (string) file_get_contents($temp));

            return $file;
        } finally {
            unlink($temp);
        }
    }
}
