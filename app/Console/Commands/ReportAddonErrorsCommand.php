<?php

namespace App\Console\Commands;

use App\Actions\Admin\ListAddonErrors;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Logs one warning per /admin/errors row that waits on a fix, for the operator's error watch (docs/DESIGN.md, Scarlet
 * errors): `unfixed` when config/addon_errors.json has no row for it, `again` when a version at or after its fix raised
 * it. The `id` is letters only, because the watch blanks digits and hex before it fingerprints a line, and it names the
 * state with the signature, so an error whose fix did not hold starts a run of its own.
 */
#[Signature('addon-errors:report')]
#[Description('Logs the Scarlet errors that have no fix, or whose fix did not hold, for the error watch')]
class ReportAddonErrorsCommand extends Command
{
    private const int ID_LETTERS = 12;

    private const int PER_HOUR = 10;

    private const string ID_ALPHABET = 'ghijklmnopqrstuvwxyz';

    public function handle(ListAddonErrors $errors): int
    {
        $open = [];
        foreach ($errors->handle()['rows'] as $row) {
            $state = $row['fix'] === null ? 'unfixed' : ($row['again'] === [] ? null : 'again');
            if ($state !== null) {
                $open[] = [$state, $row];
            }
        }

        foreach (self::turn($open) as [$state, $row]) {
            Log::warning(sprintf(
                'Scarlet addon error id=%s state=%s kind=%s place=%s',
                self::id($state, $row['kind'], $row['place'], $row['message']),
                $state,
                $row['kind'],
                $row['place'],
            ), [
                'message' => $row['message'],
                'versions' => $state === 'again' ? $row['again'] : $row['versions'],
                'fix' => $row['fix'],
                'stack' => $row['stack'],
            ]);
        }

        $this->line('open: '.count($open));

        return self::SUCCESS;
    }

    /**
     * The open rows this hour logs: all of them up to PER_HOUR, else PER_HOUR in turn by the hour, so every open row is
     * logged within ceil(open / PER_HOUR) hours and the watch never sees more new fingerprints at once than it starts
     * runs for (roster flows/README.md, Watches: past 10 in 10 minutes the rest start no run).
     *
     * @template T
     *
     * @param  list<T>  $open
     * @return list<T>
     */
    private static function turn(array $open): array
    {
        $count = count($open);
        if ($count <= self::PER_HOUR) {
            return $open;
        }

        $from = intdiv(time(), 3600) * self::PER_HOUR % $count;

        return array_slice([...$open, ...$open], $from, self::PER_HOUR);
    }

    private static function id(string $state, string $kind, string $place, string $message): string
    {
        $bytes = sha1(implode("\0", [$state, $kind, $place, $message]), true);
        $id = '';
        for ($i = 0; $i < self::ID_LETTERS; $i++) {
            $id .= self::ID_ALPHABET[ord($bytes[$i]) % strlen(self::ID_ALPHABET)];
        }

        return $id;
    }
}
