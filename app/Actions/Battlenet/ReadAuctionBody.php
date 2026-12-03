<?php

namespace App\Actions\Battlenet;

use App\Support\Battlenet\AuctionBook;
use Generator;

class ReadAuctionBody
{
    private const int CHUNK = 65536;

    private const string LISTING_KEY = 'auctions';

    /**
     * Folds the `auctions` list of an auction house body (`commodities`: the commodities body, whose listings carry
     * `unit_price`; else the item body, whose listings carry a stack `buyout`) into `$book`, one listing at a time, so
     * a 15 MB body costs the memory of the book and not of the decoded body. The body is read at the boundary and
     * fails closed: false, with `$book` to be thrown away, when the list is missing, the JSON is cut or a listing has
     * no item id, a whole quantity or an integer price.
     */
    public function handle(string $path, bool $commodities, AuctionBook $book): bool
    {
        $file = fopen($path, 'rb');
        if ($file === false) {
            return false;
        }
        try {
            $elements = $this->elements($file);
            foreach ($elements as $json) {
                if (! $this->fold($json, $commodities, $book)) {
                    return false;
                }
            }

            return $elements->getReturn();
        } finally {
            fclose($file);
        }
    }

    private function fold(string $json, bool $commodities, AuctionBook $book): bool
    {
        $listing = json_decode($json, true);
        $item = is_array($listing) && is_array($listing['item'] ?? null) ? ($listing['item']['id'] ?? null) : null;
        $quantity = $listing['quantity'] ?? 1;
        $price = $listing[$commodities ? 'unit_price' : 'buyout'] ?? 0;
        if (! is_int($item) || $item < 1 || ! is_int($quantity) || $quantity < 1 || ! is_int($price) || $price < 0) {
            return false;
        }
        $book->add($item, $commodities ? $price : intdiv($price + intdiv($quantity, 2), $quantity), $quantity);

        return true;
    }

    /**
     * The JSON text of each element of the root object's `auctions` array, found by tracking brackets and strings
     * across chunks. The generator returns whether the list was found and the document closed.
     *
     * @param  resource  $file
     * @return Generator<int, string, mixed, bool>
     */
    private function elements($file): Generator
    {
        $depth = 0;
        $inString = false;
        $escaped = false;
        $expectKey = false;
        $capturingKey = false;
        $key = '';
        $lastKey = '';
        $inList = false;
        $found = false;
        $capturing = false;
        $element = '';

        while (! feof($file)) {
            $buffer = (string) fread($file, self::CHUNK);
            $length = strlen($buffer);
            $from = 0;
            $i = 0;
            while ($i < $length) {
                if ($escaped) {
                    $escaped = false;
                    $i++;

                    continue;
                }
                if ($inString) {
                    $j = $i + strcspn($buffer, '"\\', $i);
                    if ($capturingKey) {
                        $key .= substr($buffer, $i, $j - $i);
                    }
                    if ($j >= $length) {
                        break;
                    }
                    $i = $j + 1;
                    if ($buffer[$j] === '\\') {
                        $escaped = true;

                        continue;
                    }
                    $inString = false;
                    if ($capturingKey) {
                        $lastKey = $key;
                        $capturingKey = false;
                        $expectKey = false;
                    }

                    continue;
                }
                $j = $i + strcspn($buffer, '"{}[],', $i);
                if ($j >= $length) {
                    break;
                }
                $i = $j + 1;
                switch ($buffer[$j]) {
                    case '"':
                        $inString = true;
                        $capturingKey = $depth === 1 && $expectKey;
                        $key = '';
                        break;
                    case '{':
                        $depth++;
                        $expectKey = $depth === 1;
                        if ($inList && $depth === 3) {
                            $capturing = true;
                            $from = $j;
                            $element = '';
                        }
                        break;
                    case '}':
                        if ($capturing && $depth === 3) {
                            yield $element.substr($buffer, $from, $j + 1 - $from);
                            $capturing = false;
                        }
                        $depth--;
                        break;
                    case '[':
                        $depth++;
                        if ($depth === 2 && ! $found && $lastKey === self::LISTING_KEY) {
                            $inList = true;
                            $found = true;
                        }
                        break;
                    case ']':
                        if ($inList && $depth === 2) {
                            $inList = false;
                        }
                        $depth--;
                        break;
                    default:
                        $expectKey = $depth === 1;
                }
            }
            if ($capturing) {
                $element .= substr($buffer, $from);
                $from = 0;
            }
        }

        return $found && $depth === 0 && ! $inString;
    }
}
