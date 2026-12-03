<?php

namespace App\Actions\Battlenet;

use App\Models\BnetAchievement;
use App\Models\BnetCatalog;
use App\Support\Battlenet\AchievementMeaning;
use App\Support\Battlenet\CatalogKind;
use App\Support\Battlenet\Client;
use App\Support\Battlenet\Outcome;
use App\Support\Battlenet\Refusals;
use App\Support\Battlenet\Space;

class ReadAchievementMeanings
{
    public function __construct(private readonly Client $client) {}

    /**
     * Stores what each achievement of the static data is about (`data/wow/achievement/index` and one body each, about
     * 177 requests). A row is stored as soon as its body is read, so a pause or an outage keeps what was read and the
     * next run starts again; a body that cannot be parsed is warned about once a day and skipped.
     *
     * @return array{listed: int, stored: int, complete: bool}|null null when the index cannot be read or no profession name is stored yet (`battlenet:names` fills them)
     */
    public function handle(): ?array
    {
        $professions = $this->professions();
        $ids = $this->index();
        if ($professions === [] || $ids === null) {
            return null;
        }
        $stored = 0;
        $complete = true;
        foreach ($ids as $id) {
            $result = $this->client->get(Space::Static, '/data/wow/achievement/'.$id);
            if ($result->outcome === Outcome::Missing) {
                continue;
            }
            if ($result->outcome !== Outcome::Ok) {
                $complete = false;
                break;
            }
            $meaning = AchievementMeaning::from($result->json ?? [], $professions);
            if ($meaning === null || $meaning->id !== $id) {
                Refusals::warn('achievement');

                continue;
            }
            BnetAchievement::query()->upsert([[
                'id' => $meaning->id,
                'name' => $meaning->name,
                'category_id' => $meaning->categoryId,
                'category' => $meaning->category,
                'account_wide' => $meaning->accountWide,
                'kind' => $meaning->kind->value,
                'subject' => $meaning->subject,
                'amount' => $meaning->amount,
                'read_at' => now()->toDateTimeString(),
            ]], ['id'], ['name', 'category_id', 'category', 'account_wide', 'kind', 'subject', 'amount', 'read_at']);
            $stored++;
        }

        return ['listed' => count($ids), 'stored' => $stored, 'complete' => $complete];
    }

    /** @return array<string, int> the profession ids by lowercase name */
    private function professions(): array
    {
        $names = [];
        foreach (BnetCatalog::query()->where('kind', CatalogKind::Profession->value)->get(['id', 'name']) as $row) {
            $names[strtolower($row->name)] = $row->id;
        }

        return $names;
    }

    /** @return list<int>|null */
    private function index(): ?array
    {
        $result = $this->client->get(Space::Static, '/data/wow/achievement/index');
        $listed = $result->json['achievements'] ?? null;
        if ($result->outcome !== Outcome::Ok) {
            return null;
        }
        if (! is_array($listed) || ! array_is_list($listed) || $listed === []) {
            Refusals::warn('achievement index');

            return null;
        }
        $ids = [];
        foreach ($listed as $row) {
            if (! is_array($row) || ! is_int($row['id'] ?? null)) {
                Refusals::warn('achievement index');

                return null;
            }
            $ids[] = $row['id'];
        }

        return array_values(array_unique($ids));
    }
}
