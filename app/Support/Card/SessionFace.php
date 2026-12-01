<?php

namespace App\Support\Card;

use App\Actions\Sessions\BuildRecap;
use App\Models\Character;
use App\Support\Recap\Runs;
use App\View\Dates;
use App\View\Format;
use App\View\Sc\ClassColor;
use Illuminate\Support\Facades\DB;

/** The card of /c/{name}/sessions/{start}: the title, the walked route and the totals of a run, for a character who made the session pages public. Key `{start}-{name}`. */
final class SessionFace implements CardFace
{
    private const int ROUTE_LEFT = 600;

    private const int ROUTE_TOP = 136;

    private const int ROUTE_WIDTH = 528;

    private const int ROUTE_HEIGHT = 404;

    private const int ROUTE_PAD = 36;

    public function __construct(private readonly BuildRecap $recap) {}

    public function open(string $key): ?CardSubject
    {
        $found = $this->find($key);
        if ($found === null) {
            return null;
        }
        [$character, $starts] = $found;
        $rows = DB::table('sessions')->where('character_id', $character->id)->whereIn('session_start', $starts)
            ->selectRaw('count(*) as pieces, max(updated_at) as touched, max(decoded_at) as decoded, sum(played_ms) as played')->first();

        return new CardSubject($starts[0].'-'.$character->name, substr(md5(implode('|', [
            $character->name, $starts[0], $rows?->pieces, $rows?->touched, $rows?->decoded, $rows?->played, $character->show_economy ? 1 : 0, $character->updated_at?->getTimestamp(),
        ])), 0, 12), $found);
    }

    public function paint(CardSubject $subject, Canvas $canvas): void
    {
        /** @var array{0: Character, 1: non-empty-list<int>} $found */
        $found = $subject->entity;
        [$character, $starts] = $found;
        $recap = $this->recap->handle($character, $starts[0], $character->show_economy);
        if ($recap === null) {
            throw new CardGone;
        }
        $color = ClassColor::of($recap['class']);
        CardSheet::draw($canvas, 'Session');

        $left = CardSheet::LEFT;
        $limit = self::ROUTE_LEFT - 48 - $left;
        $name = $canvas->fit(Format::characterName($character->name), 44, CardFont::Display, $limit);
        $canvas->text($name, $left, 176, 44, CardFont::Display, $color, 800);
        $canvas->text($canvas->fit(Format::character($recap['level'][1] ?: null, $character->race, $recap['class']), 26, CardFont::Body, $limit), $left, 212, 26, CardFont::Body, CardColor::MUTED);
        foreach ($canvas->wrap((string) $recap['title']['text'], 64, CardFont::Display, $limit, 3) as $at => $line) {
            $canvas->text($line, $left, 296 + $at * 62, 64, CardFont::Display, CardColor::FG, 800);
        }
        $canvas->text($canvas->fit(Dates::text($recap['start']).' · '.Format::duration($recap['played']).' played', 26, CardFont::Body, $limit), $left, 468, 26, CardFont::Body, CardColor::TEXT);

        $this->tiles($canvas, $recap, $character->show_economy, $limit);
        $this->route($canvas, $recap['route']['sheet'] ?? null);
    }

    /**
     * @param  array<string, mixed>  $recap
     */
    private function tiles(Canvas $canvas, array $recap, bool $economy, float $limit): void
    {
        $counters = $recap['counters'];
        $tiles = [['Kills', (int) ($counters['kills'] ?? 0), CardColor::FG], ['Quests', (int) ($counters['quests'] ?? 0), CardColor::FG]];
        if ($economy && ($counters['earned'] ?? 0) > 0) {
            $tiles[] = ['Gold earned', (int) $counters['earned'], CardColor::GOLD];
        }
        $column = $limit / count($tiles);
        foreach ($tiles as $at => [$label, $value, $hex]) {
            $x = CardSheet::LEFT + $at * $column;
            $canvas->text($label, $x, 508, 20, CardFont::Body, CardColor::MUTED);
            $text = $label === 'Gold earned' ? Format::moneyText($value) : Format::number($value);
            $canvas->text($canvas->fit($text, 44, CardFont::Display, $column - 12), $x, 548, 44, CardFont::Display, $hex, 800);
        }
    }

    /**
     * @param  array{aspect: float, points: list<int>, breaks?: list<int>, air?: list<bool>}|null  $sheet
     */
    private function route(Canvas $canvas, ?array $sheet): void
    {
        $canvas->rect(self::ROUTE_LEFT, self::ROUTE_TOP, self::ROUTE_WIDTH, self::ROUTE_HEIGHT, CardColor::PANEL);
        $canvas->frame(self::ROUTE_LEFT, self::ROUTE_TOP, self::ROUTE_WIDTH, self::ROUTE_HEIGHT, CardColor::LINE, 0.1);
        if ($sheet === null || count($sheet['points']) < 4) {
            $canvas->text('No route recorded', self::ROUTE_LEFT + self::ROUTE_PAD, self::ROUTE_TOP + 56, 24, CardFont::Body, CardColor::MUTED);

            return;
        }
        $aspect = max(0.01, $sheet['aspect']);
        $sheetWidth = $aspect >= 1 ? 1000.0 : 1000.0 * $aspect;
        $sheetHeight = $aspect >= 1 ? 1000.0 / $aspect : 1000.0;
        $boxWidth = self::ROUTE_WIDTH - 2 * self::ROUTE_PAD;
        $boxHeight = self::ROUTE_HEIGHT - 2 * self::ROUTE_PAD;
        $scale = min($boxWidth / $sheetWidth, $boxHeight / $sheetHeight);
        $originX = self::ROUTE_LEFT + (self::ROUTE_WIDTH - $sheetWidth * $scale) / 2;
        $originY = self::ROUTE_TOP + (self::ROUTE_HEIGHT - $sheetHeight * $scale) / 2;

        $points = [];
        foreach (array_chunk($sheet['points'], 2) as [$x, $y]) {
            $points[] = [$originX + $x * $scale, $originY + $y * $scale];
        }
        $breaks = array_map(fn (int $first): int => $first - 1, $sheet['breaks'] ?? []);
        $air = $sheet['air'] ?? [];
        $count = count($points);
        foreach ($points as $at => $point) {
            if ($at === 0 || in_array($at, $breaks, true)) {
                continue;
            }
            $flown = ($air[$at] ?? false) === true;
            $fade = 0.35 + 0.65 * $at / max(1, $count - 1);
            $canvas->path([$points[$at - 1], $point], $flown ? CardColor::FLIGHT : CardColor::ACCENT, 3.0, $fade);
        }
        $canvas->dot($points[0][0], $points[0][1], 7, CardColor::FG);
        $canvas->dot($points[$count - 1][0], $points[$count - 1][1], 7, CardColor::ACCENT);
        $canvas->dot($points[$count - 1][0], $points[$count - 1][1], 3, CardColor::FG);
    }

    /** @return array{0: Character, 1: non-empty-list<int>}|null */
    private function find(string $key): ?array
    {
        if (preg_match('/^(\d{1,12})-(.+)$/', $key, $parts) !== 1) {
            return null;
        }
        $character = Character::query()->where('name_key', Character::keyFor($parts[2]))->first();
        if ($character === null || ! $character->sessionsVisibleTo(null)) {
            return null;
        }
        $starts = Runs::holding($character->id, (int) $parts[1]);

        return $starts === null ? null : [$character, $starts];
    }
}
