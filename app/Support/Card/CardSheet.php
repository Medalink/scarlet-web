<?php

namespace App\Support\Card;

/** The sheet every card is drawn on: the survey grid, the scarlet edge, the wordmark, the kind of page and the site's address. */
final class CardSheet
{
    /** Left edge of the content, and of the wordmark above it. */
    public const int LEFT = 72;

    /** Right edge of the content. */
    public const int RIGHT = 1128;

    /** Top and bottom of the area a card draws its content in. */
    public const int TOP = 128;

    public const int BOTTOM = 548;

    public static function draw(Canvas $canvas, string $kind): void
    {
        for ($x = 0; $x <= Canvas::WIDTH; $x += 40) {
            $canvas->rect($x, 0, 1, Canvas::HEIGHT, CardColor::LINE, 0.035);
        }
        for ($y = 0; $y <= Canvas::HEIGHT; $y += 40) {
            $canvas->rect(0, $y, Canvas::WIDTH, 1, CardColor::LINE, 0.035);
        }
        $canvas->rect(0, 0, 12, Canvas::HEIGHT, CardColor::ACCENT);
        $canvas->text('Scarlet', self::LEFT, 88, 46, CardFont::Display, CardColor::FG, 800);
        $width = $canvas->width($kind, 22, CardFont::Mono);
        $canvas->text($kind, self::RIGHT - $width, 84, 22, CardFont::Mono, CardColor::MUTED);
        $canvas->rect(self::LEFT, 104, self::RIGHT - self::LEFT, 1.5, CardColor::LINE, 0.13);
        $canvas->rect(self::LEFT, 570, self::RIGHT - self::LEFT, 1.5, CardColor::LINE, 0.13);
        $canvas->text(self::host(), self::LEFT, 606, 22, CardFont::Mono, CardColor::MUTED);
    }

    private static function host(): string
    {
        $host = parse_url((string) config('app.url'), PHP_URL_HOST);

        return is_string($host) ? $host : '';
    }
}
