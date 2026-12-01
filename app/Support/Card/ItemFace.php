<?php

namespace App\Support\Card;

use App\Actions\Public\ItemMarketPrices;
use App\Models\Market;
use App\Support\NameKind;
use App\View\Format;
use App\View\ItemTypes;
use Illuminate\Support\Facades\DB;

/** The card of /items/{id}: the name in its quality colour, the tooltip lines the site stores and the AHledger price of the item. Key: the item id. */
final class ItemFace implements CardFace
{
    private const int TOOLTIP_LINES = 6;

    private const int PRICE_LEFT = 744;

    private const array BINDS = [1 => 'Binds when picked up.', 2 => 'Binds when equipped.', 3 => 'Binds when used.', 4 => 'Quest item.'];

    public function __construct(private readonly ItemMarketPrices $market) {}

    public function stamp(string $key): ?string
    {
        $id = $this->id($key);
        if ($id === null) {
            return null;
        }
        $item = DB::table('items')->where('item_id', $id)->first(['updated_at']);
        $name = $this->name($id);
        if ($item === null && $name === null) {
            return null;
        }
        $prices = array_map(fn (array $row): string => implode(',', [$row['market'], $row['scanned_at'], $row['median'], $row['min_buyout'], $row['quantity']]), $this->market->handle($id));

        return substr(md5(implode('|', [$name, $item?->updated_at, ...$prices])), 0, 12);
    }

    public function paint(string $key, Canvas $canvas): void
    {
        $id = $this->id($key);
        $name = $id === null ? null : $this->name($id);
        $item = $id === null ? null : DB::table('items')->where('item_id', $id)->first();
        if ($id === null || ($item === null && $name === null)) {
            return;
        }
        $name ??= 'Item '.$id;
        $quality = $item === null || $item->quality === null ? 1 : (int) $item->quality;
        CardSheet::draw($canvas, 'Item');

        $width = CardSheet::RIGHT - CardSheet::LEFT;
        $canvas->text($canvas->fit($name, 92, CardFont::Display, $width), CardSheet::LEFT, 214, 92, CardFont::Display, CardColor::QUALITY[$quality] ?? CardColor::FG, 800);
        $facts = $item === null ? '' : $this->facts((array) $item);
        $canvas->text($canvas->fit($facts, 26, CardFont::Body, $width), CardSheet::LEFT, 262, 26, CardFont::Body, CardColor::MUTED);

        $prices = $this->market->handle($id);
        $textWidth = $prices === [] ? $width : self::PRICE_LEFT - 48 - CardSheet::LEFT;
        $lines = $this->tooltip($item === null ? null : $item->tooltip, $name);
        foreach (array_slice($lines, 0, self::TOOLTIP_LINES) as $at => $line) {
            $canvas->text($canvas->fit($line, 28, CardFont::Body, $textWidth), CardSheet::LEFT, 332 + $at * 38, 28, CardFont::Body, CardColor::TEXT);
        }
        if ($prices !== []) {
            $this->price($canvas, $prices[0]);
        }
    }

    /**
     * @param  array{label: string, median: int, min_buyout: int, quantity: int}  $price
     */
    private function price(Canvas $canvas, array $price): void
    {
        $canvas->rect(self::PRICE_LEFT, 300, CardSheet::RIGHT - self::PRICE_LEFT, 248, CardColor::PANEL);
        $canvas->frame(self::PRICE_LEFT, 300, CardSheet::RIGHT - self::PRICE_LEFT, 248, CardColor::LINE, 0.1);
        $x = self::PRICE_LEFT + 28;
        $inner = CardSheet::RIGHT - self::PRICE_LEFT - 56;
        $canvas->text($canvas->fit($price['label'], 20, CardFont::Mono, $inner), $x, 338, 20, CardFont::Mono, CardColor::MUTED);
        $canvas->text('Median price', $x, 384, 24, CardFont::Body, CardColor::MUTED);
        $canvas->text($canvas->fit(Format::moneyText($price['median']), 64, CardFont::Display, $inner), $x, 446, 64, CardFont::Display, CardColor::GOLD, 800);
        $canvas->text($canvas->fit('Lowest buyout '.Format::moneyText($price['min_buyout']).' · '.Format::number($price['quantity']).' on sale', 22, CardFont::Body, $inner), $x, 488, 22, CardFont::Body, CardColor::TEXT);
        $canvas->text('Prices from '.Market::CREDIT, $x, 528, 20, CardFont::Mono, CardColor::MUTED);
    }

    /** @param  array<string, mixed>  $item */
    private function facts(array $item): string
    {
        $class = $item['class_id'] === null ? null : (int) $item['class_id'];
        $subclass = $item['subclass_id'] === null ? null : (int) $item['subclass_id'];
        $slot = $item['equip_loc'] === null ? null : (string) $item['equip_loc'];
        $parts = [trim(((int) $item['item_level'] > 0 ? 'Item level '.(int) $item['item_level'].' ' : '').ItemTypes::describe($class, $subclass, $slot)).'.'];
        if ((int) $item['required_level'] > 0) {
            $parts[] = 'Requires level '.(int) $item['required_level'].'.';
        }
        $bind = self::BINDS[(int) $item['bind_type']] ?? null;
        if ($bind !== null) {
            $parts[] = $bind;
        }
        if ((int) $item['sell_price'] > 0) {
            $parts[] = 'Sells for '.Format::moneyText((int) $item['sell_price']).'.';
        }

        return implode(' ', $parts);
    }

    /** @return list<string> the stored lines without colour codes or empty lines, and without the line that repeats the name */
    private function tooltip(?string $text, string $name): array
    {
        if ($text === null) {
            return [];
        }
        $lines = [];
        foreach (preg_split('/\R/u', $text) ?: [] as $line) {
            $line = trim((string) preg_replace(['/\|c[0-9a-fA-F]{8}/', '/\|r/', '/\|T[^|]*\|t/', '/[\p{Cc}\p{Cf}]/u'], '', $line));
            if ($line !== '' && $line !== $name) {
                $lines[] = $line;
            }
        }

        return $lines;
    }

    private function name(int $id): ?string
    {
        $name = DB::table('names')->where('kind', NameKind::Item->value)->where('id', $id)->orderByDesc('votes')->orderBy('name')->value('name');

        return is_string($name) ? $name : null;
    }

    private function id(string $key): ?int
    {
        return preg_match('/^[1-9]\d{0,9}$/', $key) === 1 && (int) $key <= 2_147_483_647 ? (int) $key : null;
    }
}
