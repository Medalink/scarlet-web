<?php

namespace App\Support\Card;

use GdImage;
use RuntimeException;

/**
 * A 1200 by 630 card. Everything is drawn at twice the size and scaled down, which smooths the edges GD leaves hard.
 * Coordinates are in card pixels, text sizes are the pixel height of the font's em.
 */
final class Canvas
{
    public const int WIDTH = 1200;

    public const int HEIGHT = 630;

    private const int SCALE = 2;

    /** GD sizes text in points at 96 dpi. */
    private const float POINT = 0.75;

    private GdImage $image;

    public function __construct()
    {
        $image = imagecreatetruecolor(self::WIDTH * self::SCALE, self::HEIGHT * self::SCALE);
        if ($image === false) {
            throw new RuntimeException('GD could not make a card.');
        }
        $this->image = $image;
        imagealphablending($this->image, true);
        $this->rect(0, 0, self::WIDTH, self::HEIGHT, CardColor::BG);
    }

    public function rect(float $x, float $y, float $width, float $height, string $hex, float $alpha = 1.0): void
    {
        imagefilledrectangle($this->image, $this->px($x), $this->px($y), $this->px($x + $width) - 1, $this->px($y + $height) - 1, $this->color($hex, $alpha));
    }

    /** A hairline frame of `$stroke` card pixels inside the box. */
    public function frame(float $x, float $y, float $width, float $height, string $hex, float $alpha = 1.0, float $stroke = 1.0): void
    {
        $this->rect($x, $y, $width, $stroke, $hex, $alpha);
        $this->rect($x, $y + $height - $stroke, $width, $stroke, $hex, $alpha);
        $this->rect($x, $y + $stroke, $stroke, $height - 2 * $stroke, $hex, $alpha);
        $this->rect($x + $width - $stroke, $y + $stroke, $stroke, $height - 2 * $stroke, $hex, $alpha);
    }

    public function line(float $x1, float $y1, float $x2, float $y2, string $hex, float $stroke = 1.0, float $alpha = 1.0): void
    {
        imagesetthickness($this->image, max(1, (int) round($stroke * self::SCALE)));
        imageline($this->image, $this->px($x1), $this->px($y1), $this->px($x2), $this->px($y2), $this->color($hex, $alpha));
        imagesetthickness($this->image, 1);
    }

    /**
     * @param  list<array{0: float, 1: float}>  $points
     */
    public function path(array $points, string $hex, float $stroke = 1.0, float $alpha = 1.0): void
    {
        for ($i = 1; $i < count($points); $i++) {
            $this->line($points[$i - 1][0], $points[$i - 1][1], $points[$i][0], $points[$i][1], $hex, $stroke, $alpha);
            $this->dot($points[$i][0], $points[$i][1], $stroke / 2, $hex, $alpha);
        }
    }

    public function dot(float $x, float $y, float $radius, string $hex, float $alpha = 1.0): void
    {
        imagefilledellipse($this->image, $this->px($x), $this->px($y), max(1, $this->px($radius * 2)), max(1, $this->px($radius * 2)), $this->color($hex, $alpha));
    }

    /**
     * Sets text with its baseline at `$y` and returns its width. A weight over 400 thickens the strokes of the font's
     * default weight, since GD draws a variable font at that weight only.
     */
    public function text(string $text, float $x, float $y, float $size, CardFont $font, string $hex, int $weight = 400, float $alpha = 1.0): float
    {
        $width = $this->width($text, $size, $font);
        if ($text === '') {
            return 0.0;
        }
        $color = $this->color($hex, $alpha);
        $grow = max(0, $weight - 400) / 400 * $size * 0.02;
        $offsets = $grow < 0.05 ? [[0.0, 0.0]] : [[-$grow / 2, 0.0], [$grow / 2, 0.0], [0.0, -$grow / 2], [0.0, $grow / 2]];
        foreach ($offsets as [$dx, $dy]) {
            imagettftext($this->image, $size * self::SCALE * self::POINT, 0, $this->px($x + $dx), $this->px($y + $dy), $color, $font->path(), $text);
        }

        return $width;
    }

    public function width(string $text, float $size, CardFont $font): float
    {
        if ($text === '') {
            return 0.0;
        }
        $box = imagettfbbox($size * self::SCALE * self::POINT, 0, $font->path(), $text);

        return $box === false ? 0.0 : ($box[2] - $box[0]) / self::SCALE;
    }

    /** The text, cut with an ellipsis where it would pass `$limit` card pixels. */
    public function fit(string $text, float $size, CardFont $font, float $limit): string
    {
        if ($this->width($text, $size, $font) <= $limit) {
            return $text;
        }
        $fits = 1;
        $over = mb_strlen($text);
        while ($fits < $over) {
            $cut = intdiv($fits + $over + 1, 2);
            if ($this->width(rtrim(mb_substr($text, 0, $cut)).'…', $size, $font) <= $limit) {
                $fits = $cut;

                continue;
            }
            $over = $cut - 1;
        }

        return rtrim(mb_substr($text, 0, $fits)).'…';
    }

    /**
     * The text broken into at most `$lines` lines that fit `$limit`; the last one ends in an ellipsis when text is left.
     *
     * @return list<string>
     */
    public function wrap(string $text, float $size, CardFont $font, float $limit, int $lines): array
    {
        $out = [];
        $line = '';
        $words = preg_split('/\s+/', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        foreach ($words as $at => $word) {
            $next = $line === '' ? $word : $line.' '.$word;
            if ($line === '' || $this->width($next, $size, $font) <= $limit) {
                $line = $next;

                continue;
            }
            if (count($out) === $lines - 1) {
                return [...$out, $this->fit($line.' '.implode(' ', array_slice($words, $at)), $size, $font, $limit)];
            }
            $out[] = $line;
            $line = $word;
        }

        return $line === '' ? $out : [...$out, $this->fit($line, $size, $font, $limit)];
    }

    /** The finished card as PNG bytes, scaled to its size. */
    public function png(): string
    {
        $card = imagecreatetruecolor(self::WIDTH, self::HEIGHT);
        if ($card === false) {
            throw new RuntimeException('GD could not make a card.');
        }
        imagecopyresampled($card, $this->image, 0, 0, 0, 0, self::WIDTH, self::HEIGHT, self::WIDTH * self::SCALE, self::HEIGHT * self::SCALE);
        ob_start();
        imagepng($card, null, 9);

        return (string) ob_get_clean();
    }

    private function px(float $value): int
    {
        return (int) round($value * self::SCALE);
    }

    private function color(string $hex, float $alpha): int
    {
        $hex = ltrim($hex, '#');
        $channels = array_map(hexdec(...), str_split($hex, 2));
        $color = imagecolorallocatealpha($this->image, (int) $channels[0] & 255, (int) $channels[1] & 255, (int) $channels[2] & 255, (int) round((1 - max(0.0, min(1.0, $alpha))) * 127) & 127);
        if ($color === false) {
            throw new RuntimeException('GD ran out of colours.');
        }

        return $color;
    }
}
