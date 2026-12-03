<?php

namespace App\Actions\Battlenet;

use App\Models\BnetCatalog;
use App\Support\Battlenet\CatalogKind;
use App\Support\Battlenet\Client;
use App\Support\Battlenet\Outcome;
use App\Support\Battlenet\Refusals;
use App\Support\Battlenet\Space;

class ReadPlayableNames
{
    public function __construct(private readonly Client $client) {}

    /**
     * Stores the names of the races, professions and talent trees (`specialization`) the static data lists, each tree with the class
     * that lists it. Classes are named by `PlayerClass`. Nothing is stored when an index cannot be read, so a half-read
     * run never names a tree without its class.
     *
     * @return int|null how many names were stored, or null when an index could not be read
     */
    public function handle(): ?int
    {
        $races = $this->index('playable-race', 'races');
        $classes = $this->index('playable-class', 'classes');
        $trees = $this->index('playable-specialization', 'character_specializations');
        $professions = $this->index('profession', 'professions');
        if ($races === null || $classes === null || $trees === null || $professions === null) {
            return null;
        }
        $parents = [];
        foreach (array_keys($classes) as $class) {
            $body = $this->client->get(Space::Static, '/data/wow/playable-class/'.$class);
            if ($body->outcome !== Outcome::Ok) {
                return null;
            }
            foreach ($body->json['specializations'] ?? [] as $tree) {
                $parents[(int) ($tree['id'] ?? 0)] = $class;
            }
        }
        $rows = [];
        foreach ($races as $id => $name) {
            $rows[] = ['kind' => CatalogKind::Race->value, 'id' => $id, 'name' => $name, 'parent_id' => null];
        }
        foreach ($professions as $id => $name) {
            $rows[] = ['kind' => CatalogKind::Profession->value, 'id' => $id, 'name' => $name, 'parent_id' => null];
        }
        foreach ($trees as $id => $name) {
            $rows[] = ['kind' => CatalogKind::Specialization->value, 'id' => $id, 'name' => $name, 'parent_id' => $parents[$id] ?? null];
        }
        BnetCatalog::query()->upsert($rows, ['kind', 'id'], ['name', 'parent_id']);

        return count($rows);
    }

    /** @return array<int, string>|null the names by id of one index, null when it cannot be read or is not a list of named ids */
    private function index(string $path, string $key): ?array
    {
        $result = $this->client->get(Space::Static, '/data/wow/'.$path.'/index');
        $listed = $result->json[$key] ?? null;
        if ($result->outcome !== Outcome::Ok || ! is_array($listed) || ! array_is_list($listed)) {
            if ($result->outcome === Outcome::Ok) {
                Refusals::warn($path.' index');
            }

            return null;
        }
        $names = [];
        foreach ($listed as $row) {
            if (! is_array($row) || ! is_int($row['id'] ?? null) || ! is_string($row['name'] ?? null) || $row['name'] === '') {
                Refusals::warn($path.' index');

                return null;
            }
            $names[$row['id']] = $row['name'];
        }

        return $names;
    }
}
