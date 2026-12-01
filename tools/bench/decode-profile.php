<?php

/**
 * Times `DecodeSession` on sessions the database already holds and says where the time goes.
 *
 *   bin/php tools/bench/decode-profile.php [--sessions 60] [--rounds 5] [--largest] [--recompress] [--json <file>]
 *
 * Each round decodes the same sessions again in the same order, in this process, with the follow-up jobs held back
 * (`Bus::fake`), so a round times the decode and the store and nothing the queue does afterwards. A decode of a stored
 * session replaces its rows with the same rows, so the run leaves the database as it found it; a digest of every fact
 * row, level row, session row and character row (without the columns that hold the time of the decode) is read before
 * and after, and the run fails when it moved. It prints, per round, the wall time of every decode summed,
 * and for the last round the split: the `scarlet-part` runs, the SQL statements grouped by their text, and the rest,
 * which is PHP, and a least-squares fit of a decode's time against its session's lines: the part every decode pays and
 * the part that grows with the session. With `--recompress` every round starts with the chunks older than `scarlet.storage.compress_after`
 * compressed, as the compression policy leaves them in production, so each round decodes into compressed chunks; the
 * compression runs outside the timed part.
 */

use App\Actions\Ingest\DecodeSession;
use App\Support\FactTable;
use App\Support\PartTool;
use App\Support\RowFile;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$options = getopt('', ['sessions:', 'rounds:', 'largest', 'recompress', 'json:']);
$limit = (int) ($options['sessions'] ?? 60);
$rounds = (int) ($options['rounds'] ?? 5);

final class TimedPartTool extends PartTool
{
    /** @var array<string, array{runs: int, ms: float}> */
    public array $runs = [];

    public function decode(array $bodies, string $outputFile): void
    {
        $this->time('decode', fn () => parent::decode($bodies, $outputFile));
    }

    public function importRows(array $bodies): RowFile
    {
        return $this->time('imports', fn (): RowFile => parent::importRows($bodies));
    }

    public function decodeFishing(array $bodies): array
    {
        return $this->time('fishing', fn (): array => parent::decodeFishing($bodies));
    }

    public function decodeCounts(array $bodies): array
    {
        return $this->time('counts', fn (): array => parent::decodeCounts($bodies));
    }

    public function decodeErrors(array $bodies): array
    {
        return $this->time('errors', fn (): array => parent::decodeErrors($bodies));
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $run
     * @return T
     */
    private function time(string $mode, Closure $run): mixed
    {
        $from = hrtime(true);
        try {
            return $run();
        } finally {
            $this->runs[$mode] ??= ['runs' => 0, 'ms' => 0.0];
            $this->runs[$mode]['runs']++;
            $this->runs[$mode]['ms'] += (hrtime(true) - $from) / 1e6;
        }
    }
}

$tool = new TimedPartTool;
$app->instance(PartTool::class, $tool);
Bus::fake();

$keys = DB::table('parts')
    ->selectRaw('character_id, session_start, sum(lines) as lines, count(*) as parts')
    ->groupBy('character_id', 'session_start')
    ->when(isset($options['largest']), fn ($query) => $query->orderByDesc('lines'))
    ->orderBy('character_id')
    ->orderBy('session_start')
    ->limit($limit)
    ->get();

$digest = function (): array {
    $volatile = '{decoded_at,updated_at,fact_spans}';
    $rows = 0;
    $hashes = [];
    foreach ([...array_column(FactTable::cases(), 'value'), 'character_levels', 'sessions', 'characters'] as $table) {
        $read = DB::selectOne(
            "select count(*) as rows, md5(coalesce(string_agg(h, '' order by h), '')) as hash from (select md5((to_jsonb(t) - ?::text[])::text) as h from {$table} t) hashed",
            [$volatile],
        );
        $rows += (int) $read->rows;
        $hashes[] = $table.':'.$read->hash;
    }

    return ['rows' => $rows, 'hash' => md5(implode(',', $hashes))];
};

$statements = [];
$listening = false;
DB::listen(function (QueryExecuted $query) use (&$statements, &$listening): void {
    if (! $listening) {
        return;
    }
    $head = substr($query->sql, 0, 1200);
    $shape = substr(preg_replace('/\s+/', ' ', preg_replace('/\(\?(?:, ?\?)*\)(?:, ?\(\?(?:, ?\?)*\))*/', '(?)', $head) ?? $head) ?? $head, 0, 110);
    $statements[$shape] ??= ['runs' => 0, 'ms' => 0.0];
    $statements[$shape]['runs']++;
    $statements[$shape]['ms'] += $query->time;
});

$before = $digest();
$walls = [];
$perDecode = [];
$byLines = [];
$failed = 0;

$compress = function (): void {
    DB::statement(
        "select compress_chunk(format('%I.%I', chunk_schema, chunk_name)::regclass, if_not_compressed => true)
         from timescaledb_information.chunks
         where hypertable_schema = 'public' and hypertable_name = any(?::text[]) and range_end < now() - ?::interval",
        ['{'.implode(',', array_column(FactTable::cases(), 'value')).'}', (string) config('scarlet.storage.compress_after')],
    );
};

for ($round = 1; $round <= $rounds; $round++) {
    if (isset($options['recompress'])) {
        $compress();
    }
    $statements = [];
    $tool->runs = [];
    $perDecode = [];
    $byLines = [];
    $listening = true;
    $roundFrom = hrtime(true);
    foreach ($keys as $key) {
        $from = hrtime(true);
        try {
            $app->make(DecodeSession::class)->handle((int) $key->character_id, (int) $key->session_start);
        } catch (Throwable $e) {
            $failed++;
            fwrite(STDERR, "decode of {$key->character_id}:{$key->session_start} failed: {$e->getMessage()}\n");
        }
        $perDecode[] = (hrtime(true) - $from) / 1e6;
        $byLines[] = [(int) $key->lines, end($perDecode)];
    }
    $listening = false;
    $walls[] = (hrtime(true) - $roundFrom) / 1e6;
    printf("round %d: %d decodes in %.0f ms (%.1f ms each)\n", $round, count($keys), end($walls), end($walls) / max(1, count($keys)));
}

$after = $digest();
$count = max(1, count($byLines));
$meanLines = array_sum(array_column($byLines, 0)) / $count;
$meanMs = array_sum(array_column($byLines, 1)) / $count;
$covariance = 0.0;
$variance = 0.0;
foreach ($byLines as [$lines, $ms]) {
    $covariance += ($lines - $meanLines) * ($ms - $meanMs);
    $variance += ($lines - $meanLines) ** 2;
}
$perThousandLines = $variance > 0.0 ? 1000 * $covariance / $variance : 0.0;
$fixedMs = $meanMs - $perThousandLines * $meanLines / 1000;
sort($perDecode);
$sorted = $walls;
sort($sorted);
$wall = end($walls);
$toolMs = array_sum(array_column($tool->runs, 'ms'));
$sqlMs = array_sum(array_column($statements, 'ms'));
$sqlRuns = array_sum(array_column($statements, 'runs'));
uasort($statements, fn (array $a, array $b): int => $b['ms'] <=> $a['ms']);

$report = [
    'sessions' => count($keys),
    'lines' => (int) $keys->sum('lines'),
    'parts' => (int) $keys->sum('parts'),
    'rounds_ms' => array_map(fn (float $ms): float => round($ms, 1), $walls),
    'median_round_ms' => round($sorted[intdiv(count($sorted), 2)], 1),
    'median_decode_ms' => round($sorted[intdiv(count($sorted), 2)] / max(1, count($keys)), 2),
    'last_round' => [
        'p50_ms' => round($perDecode[intdiv(count($perDecode), 2)] ?? 0, 2),
        'p95_ms' => round($perDecode[(int) floor(count($perDecode) * 0.95)] ?? 0, 2),
        'fixed_ms' => round($fixedMs, 2),
        'ms_per_thousand_lines' => round($perThousandLines, 2),
        'tool_ms' => round($toolMs, 1),
        'tool_runs' => $tool->runs,
        'sql_ms' => round($sqlMs, 1),
        'sql_statements' => $sqlRuns,
        'php_ms' => round($wall - $toolMs - $sqlMs, 1),
    ],
    'stored' => ['before' => $before, 'after' => $after],
    'failed' => $failed,
];

printf("\nmedian round %.0f ms, %.2f ms a decode (%d sessions, %d parts, %d lines)\n", $report['median_round_ms'], $report['median_decode_ms'], $report['sessions'], $report['parts'], $report['lines']);
printf("last round: p50 %.1f ms, p95 %.1f ms a decode\n", $report['last_round']['p50_ms'], $report['last_round']['p95_ms']);
printf("  fit over the sessions' lines: %.1f ms a decode fixed, %.1f ms for every 1,000 lines\n", $fixedMs, $perThousandLines);
printf('  scarlet-part %7.0f ms (%4.1f%%)', $toolMs, 100 * $toolMs / $wall);
foreach ($tool->runs as $mode => $run) {
    printf('  %s %d runs %.0f ms', $mode, $run['runs'], $run['ms']);
}
printf("\n  SQL          %7.0f ms (%4.1f%%)  %d statements, %.0f a decode\n", $sqlMs, 100 * $sqlMs / $wall, $sqlRuns, $sqlRuns / max(1, count($keys)));
printf("  PHP          %7.0f ms (%4.1f%%)\n", $wall - $toolMs - $sqlMs, 100 * ($wall - $toolMs - $sqlMs) / $wall);
printf('stored rows %d before, %d after; digest %s before, %s after; %d decodes failed

top statements of the last round:
', $before['rows'], $after['rows'], $before['hash'], $after['hash'], $failed);
foreach (array_slice($statements, 0, 25, true) as $shape => $stat) {
    printf("  %7.0f ms %6d  %s\n", $stat['ms'], $stat['runs'], $shape);
}

if (isset($options['json'])) {
    $report['statements'] = array_slice($statements, 0, 60, true);
    file_put_contents((string) $options['json'], json_encode($report, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
}

exit($failed > 0 || $before !== $after ? 1 : 0);
