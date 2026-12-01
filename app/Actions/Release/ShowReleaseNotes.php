<?php

namespace App\Actions\Release;

use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Medalink\AppVersion\Models\ReleaseNote;

class ShowReleaseNotes
{
    public function __construct(private readonly ShowAppReleases $releases) {}

    /**
     * The releases of the Scarlet desktop app and addon, newest first: the newest beta ahead of the newest stable
     * when there is one, then every stable release. Built in memory from the GitHub releases and never saved.
     *
     * @return Collection<int, ReleaseNote>
     */
    public function handle(): Collection
    {
        return collect($this->releases->handle()['notes'])->map(function (array $note): ReleaseNote {
            $sections = ReleaseNote::emptySections();
            $count = 0;
            foreach ($note['groups'] as $group) {
                foreach (ReleaseNote::SECTIONS as $section) {
                    $lines = $group['sections'][$section] ?? [];
                    $sections[$section] = [...$sections[$section], ...$lines];
                    $count += count($lines);
                }
            }

            return new ReleaseNote([
                'version' => $note['version'],
                'previous_version' => $note['since'],
                'published_at' => $this->date($note['date']),
                'headline' => '',
                'summary' => '',
                'feature_groups' => $note['groups'],
                'sections' => $sections,
                'item_count' => $count,
            ]);
        })->values();
    }

    private function date(?string $date): ?Carbon
    {
        if ($date === null) {
            return null;
        }
        try {
            return Carbon::parse($date);
        } catch (InvalidFormatException) {
            return null;
        }
    }
}
