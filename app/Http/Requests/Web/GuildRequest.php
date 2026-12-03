<?php

namespace App\Http\Requests\Web;

use App\Support\GuildSort;
use App\Support\PlayerClass;
use Illuminate\Foundation\Http\FormRequest;

/** GET /guilds/{slug}: how the roster is sorted, which class it shows and which page of it. A value that is no choice reads as the default. */
class GuildRequest extends FormRequest
{
    private const string DESCENDING = 'desc';

    private const string ASCENDING = 'asc';

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'sort' => ['nullable', 'string', 'max:12'],
            'dir' => ['nullable', 'string', 'max:4'],
            'class' => ['nullable', 'string', 'max:12'],
            'page' => ['nullable', 'string', 'max:8'],
        ];
    }

    public function sort(): GuildSort
    {
        return GuildSort::tryFrom($this->text('sort')) ?? GuildSort::Rank;
    }

    public function descending(): bool
    {
        $given = $this->text('dir');
        if ($given === self::DESCENDING || $given === self::ASCENDING) {
            return $given === self::DESCENDING;
        }

        return $this->sort()->descendsFirst();
    }

    public function class(): ?PlayerClass
    {
        return collect(PlayerClass::cases())->first(fn (PlayerClass $class): bool => $class->slug() === $this->text('class'));
    }

    public function page(): int
    {
        $page = $this->text('page');

        return ctype_digit($page) ? max(1, min((int) $page, 100000)) : 1;
    }

    private function text(string $key): string
    {
        $value = $this->validated($key);

        return is_string($value) ? $value : '';
    }
}
