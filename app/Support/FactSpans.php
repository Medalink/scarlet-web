<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use stdClass;

/**
 * Where one session's fact rows are: for each table the decode wrote to, the first and last `at` of its rows in epoch
 * seconds, one second wider on each side because `timestamp(0)` rounds the milliseconds (`sessions.fact_spans`,
 * docs/DESIGN.md "Data model"). The one class that knows the JSON shape and that an unknown span means any table may
 * hold rows at any time. A span is unknown for a session stored before the column existed, and for one whose row was
 * written again after the spans were: the column carries the second its row was written at, and code from before the
 * column, which a rollback can bring back, writes the row and its fact rows again without the spans.
 */
final class FactSpans
{
    /** @param  array<string, array{int, int}>|null  $spans  by table name; null when unknown */
    private function __construct(private ?array $spans) {}

    public static function unknown(): self
    {
        return new self(null);
    }

    public static function none(): self
    {
        return new self([]);
    }

    /** @param  int  $rowWrittenAt  epoch seconds of the session row's `updated_at` as it is stored now */
    public static function fromColumn(?string $json, int $rowWrittenAt): self
    {
        if ($json === null) {
            return self::unknown();
        }

        /** @var array{written?: int, tables?: array<string, array{int, int}>} $stored */
        $stored = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        if (($stored['written'] ?? null) !== $rowWrittenAt) {
            return self::unknown();
        }

        return new self($stored['tables'] ?? []);
    }

    /** Widen the table's span to hold a row written at this time. Rows noted on an unknown span change nothing. */
    public function note(FactTable $table, int $atMilliseconds): void
    {
        if ($this->spans === null) {
            return;
        }
        $second = intdiv($atMilliseconds - ((($atMilliseconds % 1000) + 1000) % 1000), 1000);
        [$from, $until] = $this->spans[$table->value] ?? [$second - 1, $second + 2];
        $this->spans[$table->value] = [min($from, $second - 1), max($until, $second + 2)];
    }

    /** Whether the table may hold rows of the session; true when the spans are unknown. */
    public function has(FactTable $table): bool
    {
        return $this->spans === null || isset($this->spans[$table->value]);
    }

    /**
     * The tables that may hold rows of the session, in FactTable declaration order, the order every decode takes its
     * locks in.
     *
     * @return list<FactTable>
     */
    public function tables(): array
    {
        if ($this->spans === null) {
            return FactTable::cases();
        }

        return array_values(array_filter(FactTable::cases(), fn (FactTable $table): bool => isset($this->spans[$table->value])));
    }

    /** Limit a query on the table to the rows of the session's span; no row can match a table that has none. */
    public function bound(Builder $query, FactTable $table): Builder
    {
        if ($this->spans === null) {
            return $query;
        }
        $span = $this->spans[$table->value] ?? null;
        if ($span === null) {
            return $query->whereRaw('false');
        }

        return $query->whereBetween('at', [FactTable::instant($span[0] * 1000), FactTable::instant($span[1] * 1000)]);
    }

    /** @param  int  $rowWrittenAt  epoch seconds the session row's `updated_at` is set to in the same write */
    public function toColumn(int $rowWrittenAt): ?string
    {
        if ($this->spans === null) {
            return null;
        }

        return json_encode(['written' => $rowWrittenAt, 'tables' => $this->spans === [] ? new stdClass : $this->spans], JSON_THROW_ON_ERROR);
    }
}
