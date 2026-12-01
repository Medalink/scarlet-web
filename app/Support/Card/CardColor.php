<?php

namespace App\Support\Card;

/** The site's colours (`resources/css/scarlet.css`, `hubs.css`) as a card draws them. */
final class CardColor
{
    public const string BG = '#141416';

    public const string WIN = '#101012';

    public const string PANEL = '#1b1b1f';

    public const string FG = '#f0f1f3';

    public const string TEXT = '#cdced4';

    public const string MUTED = '#8a8a93';

    public const string DIM = '#6e6e7a';

    public const string LINE = '#ffffff';

    public const string ACCENT = '#ff2d55';

    public const string SOFT = '#ff6b8e';

    public const string FLIGHT = '#9a7df2';

    public const string GOLD = '#d9b25f';

    public const string SILVER = '#c3c7cf';

    public const string COPPER = '#c58a63';

    /** The name colour of an item quality, by `ItemQuality` value. */
    public const array QUALITY = [0 => '#9d9d9d', 1 => '#f0f1f3', 2 => '#6cc24a', 3 => '#4a9eff', 4 => '#b77bff'];
}
