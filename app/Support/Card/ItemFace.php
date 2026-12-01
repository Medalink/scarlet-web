<?php

namespace App\Support\Card;

use App\Actions\Public\ItemMarketPrices;
use App\Models\Market;
use App\Support\ItemIdentity;
use App\View\Format;
use App\View\Pages\RecordPages;

/** The card of /items/{id}: the name in its quality colour, the facts line and the AHledger price, as the page shows them. The stored tooltip is on no page and never on a card. Key: the item id. */
final class ItemFace implements CardFace
{
    private const int PRICE_LEFT = 744;

    public function __construct(private readonly ItemMarketPrices $market) {}

    public function open(string $key): ?CardSubject
    {
        $id = $this->id($key);
        $known = $id === null ? null : ItemIdentity::find($id);
        if ($id === null || $known === null) {
            return null;
        }
        $prices = array_map(fn (array $row): string => implode(',', [$row['market'], $row['scanned_at'], $row['median'], $row['min_buyout'], $row['quantity']]), $this->market->handle($id));

        return new CardSubject((string) $id, substr(md5(implode('|', [$known['name'], $known['item']['updated_at'] ?? '', ...$prices])), 0, 12), ['id' => $id] + $known);
    }

    public function paint(CardSubject $subject, Canvas $canvas): void
    {
        /** @var array{id: int, name: string, item: array<string, mixed>|null} $known */
        $known = $subject->entity;
        $id = $known['id'];
        $name = $known['name'];
        $item = $known['item'];
        $quality = $item === null || $item['quality'] === null ? 1 : (int) $item['quality'];
        CardSheet::draw($canvas, 'Item');

        $width = CardSheet::RIGHT - CardSheet::LEFT;
        $canvas->text($canvas->fit($name, 92, CardFont::Display, $width), CardSheet::LEFT, 214, 92, CardFont::Display, CardColor::QUALITY[$quality] ?? CardColor::FG, 800);

        $prices = $this->market->handle($id);
        $textWidth = $prices === [] ? $width : self::PRICE_LEFT - 48 - CardSheet::LEFT;
        foreach ($canvas->wrap($item === null ? '' : $this->facts($item), 32, CardFont::Body, $textWidth, 5) as $at => $line) {
            $canvas->text($line, CardSheet::LEFT, 332 + $at * 46, 32, CardFont::Body, CardColor::TEXT);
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
        $parts = RecordPages::itemFacts($item);
        if ((int) $item['sell_price'] > 0) {
            $parts[] = 'Sells for '.Format::moneyText((int) $item['sell_price']).'.';
        }

        return implode(' ', $parts);
    }

    private function id(string $key): ?int
    {
        return preg_match('/^[1-9]\d{0,9}$/', $key) === 1 && (int) $key <= 2_147_483_647 ? (int) $key : null;
    }
}
