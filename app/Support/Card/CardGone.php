<?php

namespace App\Support\Card;

use RuntimeException;

/** Thrown by a face that finds, while drawing, that the page no longer shows a visitor what the card would. */
final class CardGone extends RuntimeException {}
