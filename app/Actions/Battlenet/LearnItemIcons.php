<?php

namespace App\Actions\Battlenet;

use App\Models\BnetItemIcon;
use App\Support\Battlenet\Client;
use App\Support\Battlenet\DueRules;
use App\Support\Battlenet\Outcome;
use App\Support\Battlenet\Refusals;
use App\Support\Battlenet\Render;
use App\Support\Battlenet\Result;
use App\Support\Battlenet\Section;
use App\Support\Battlenet\Space;
use App\Support\ItemIcons;
use App\Support\LearnedItemIcons;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class LearnItemIcons
{
    private const int CHUNK = 1000;

    public function __construct(private readonly Client $client, private readonly DueRules $rules) {}

    /**
     * Asks Blizzard's item media for the icon of each item in a stored Equipment section that neither the art map nor
     * `bnet_item_icons` holds, and again for a miss that is due. An icon the art store lacks is downloaded once to the
     * `renders` disk. A row whose stored copy is gone is deleted first, so its item is asked for again. The run ends at the
     * first slow-down.
     *
     * @return int how many items were asked for
     */
    public function handle(int $limit): int
    {
        if (! $this->client->enabled()) {
            return 0;
        }
        $this->forgetLostCopies();
        $asked = 0;
        foreach (array_slice([...$this->unlearned(), ...$this->dueMisses()], 0, $limit) as $itemId) {
            $asked++;
            if ($this->learn($itemId) === Outcome::Transient) {
                break;
            }
        }

        return $asked;
    }

    /** @return list<int> */
    private function unlearned(): array
    {
        $worn = DB::table('bnet_character_sections as s')
            ->crossJoin(DB::raw('jsonb_array_elements(s.body) as e(worn)'))
            ->where('s.section', Section::Equipment->value)
            ->selectRaw("distinct (e.worn->>'item')::bigint as item_id");
        $ids = DB::query()->fromSub($worn, 'w')
            ->leftJoin('bnet_item_icons as i', 'i.item_id', '=', 'w.item_id')
            ->whereNull('i.item_id')
            ->whereNotNull('w.item_id')
            ->orderBy('w.item_id')
            ->pluck('w.item_id')
            ->map(intval(...))
            ->all();
        $lacking = [];
        foreach (array_chunk($ids, self::CHUNK) as $chunk) {
            $icons = ItemIcons::artIcons($chunk);
            $lacking = [...$lacking, ...array_filter($chunk, fn (int $id): bool => ($icons[$id] ?? null) === null)];
        }

        return $lacking;
    }

    /** @return list<int> */
    private function dueMisses(): array
    {
        return array_values(array_map(intval(...), BnetItemIcon::query()
            ->whereNull('file_id')
            ->where('next_at', '<=', now())
            ->orderBy('next_at')
            ->pluck('item_id')
            ->all()));
    }

    private function forgetLostCopies(): void
    {
        $lost = [];
        foreach (BnetItemIcon::query()->whereNotNull('url')->get(['item_id', 'file_id']) as $row) {
            $file = (int) $row->file_id;
            if (! LearnedItemIcons::inArt($file) && LearnedItemIcons::stored($file) === null) {
                $lost[] = $row->item_id;
            }
        }
        BnetItemIcon::query()->whereIn('item_id', $lost)->delete();
    }

    private function learn(int $itemId): Outcome
    {
        $media = $this->client->get(Space::Static, 'data/wow/media/item/'.$itemId);

        return match ($media->outcome) {
            Outcome::Ok => $this->read($itemId, $media),
            Outcome::Missing => $this->miss($itemId, now()->addDays((int) config('scarlet.battlenet.item_icon_retry_days')), Outcome::Missing),
            Outcome::Transient => Outcome::Transient,
            default => $this->miss($itemId, $this->rules->afterRefused(), Outcome::Refused),
        };
    }

    private function read(int $itemId, Result $media): Outcome
    {
        $asset = $this->asset($media->json ?? []);
        if ($asset === null) {
            Refusals::warn('item media');

            return $this->miss($itemId, $this->rules->afterRefused(), Outcome::Refused);
        }
        [$file, $url] = $asset;
        if (LearnedItemIcons::inArt($file)) {
            return $this->record($itemId, $file, null);
        }
        $stored = $this->store($file, $url);

        return match ($stored) {
            Outcome::Ok => $this->record($itemId, $file, $url),
            Outcome::Transient => Outcome::Transient,
            default => $this->miss($itemId, $this->rules->afterRefused(), $stored),
        };
    }

    private function store(int $file, string $url): Outcome
    {
        if (LearnedItemIcons::stored($file) !== null) {
            return Outcome::Ok;
        }
        $temp = (string) tempnam(sys_get_temp_dir(), 'icon');
        try {
            $result = $this->client->download($url, $temp);
            $extension = Render::extension($result->contentType);
            if ($result->outcome !== Outcome::Ok || $extension === null) {
                return $result->outcome === Outcome::Ok ? Outcome::Refused : $result->outcome;
            }
            Storage::disk('renders')->put(LearnedItemIcons::path($file, $extension), (string) file_get_contents($temp));

            return Outcome::Ok;
        } finally {
            unlink($temp);
        }
    }

    /**
     * The icon file id and address of an item media body: the asset named `icon`, else the first.
     *
     * @param  array<string, mixed>  $body
     * @return array{int, string}|null
     */
    private function asset(array $body): ?array
    {
        $assets = $body['assets'] ?? null;
        if (! is_array($assets)) {
            return null;
        }
        $icon = array_find($assets, fn (mixed $asset): bool => is_array($asset) && ($asset['key'] ?? null) === 'icon') ?? ($assets[0] ?? null);
        $url = is_array($icon) ? ($icon['value'] ?? null) : null;

        return is_string($url) && preg_match('~/(\d{1,10})\.(?:png|jpg)$~', $url, $found) === 1 ? [(int) $found[1], $url] : null;
    }

    private function record(int $itemId, int $file, ?string $url): Outcome
    {
        $this->write($itemId, $file, $url, null);

        return Outcome::Ok;
    }

    private function miss(int $itemId, Carbon $next, Outcome $outcome): Outcome
    {
        $this->write($itemId, null, null, $next);

        return $outcome;
    }

    private function write(int $itemId, ?int $file, ?string $url, ?Carbon $next): void
    {
        BnetItemIcon::query()->upsert([['item_id' => $itemId, 'file_id' => $file, 'url' => $url, 'checked_at' => now(), 'next_at' => $next]], ['item_id'], ['file_id', 'url', 'checked_at', 'next_at']);
    }
}
