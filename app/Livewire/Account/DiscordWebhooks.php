<?php

namespace App\Livewire\Account;

use App\Actions\Discord\RemoveDiscordWebhook;
use App\Actions\Discord\SaveDiscordWebhook;
use App\Actions\Discord\SendDiscordTest;
use App\Actions\Discord\ShowDiscordWebhooks;
use App\Livewire\Concerns\ActsForAccount;
use App\Support\Discord\DiscordEvent;
use App\Support\Discord\SaveOutcome;
use App\Support\Discord\SendOutcome;
use App\Support\Discord\WebhookScope;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Component;

/**
 * The Discord module of /account: a Personal and a Guild webhook slot. The stored address never reaches the
 * component. `urls` holds only what the player typed since the last save and is emptied by it; the page shows the address
 * with its token hidden.
 */
class DiscordWebhooks extends Component
{
    use ActsForAccount;

    /** @var array<string, string> */
    public array $urls = [];

    /** @var array<string, list<string>> */
    public array $events = [];

    /** @var array<string, string> */
    public array $notices = [];

    public function mount(ShowDiscordWebhooks $show): void
    {
        foreach ($show->handle($this->account()) as $scope => $slot) {
            $this->urls[$scope] = '';
            $this->events[$scope] = $slot['events'];
        }
    }

    public function save(string $scope, SaveDiscordWebhook $save): void
    {
        $slot = $this->slot($scope);
        $this->validate([
            'urls.'.$slot->value => ['nullable', 'string', 'max:300'],
            'events.'.$slot->value => ['array'],
            'events.'.$slot->value.'.*' => [Rule::in(DiscordEvent::values())],
        ]);

        $outcome = $save->handle($this->account(), $slot, $this->urls[$slot->value] ?? '', $this->events[$slot->value] ?? []);
        $this->notices[$slot->value] = match ($outcome) {
            SaveOutcome::Saved => 'Saved.',
            SaveOutcome::BadUrl, SaveOutcome::NoUrl => 'Paste a Discord webhook URL.',
        };
        if ($outcome === SaveOutcome::Saved) {
            $this->urls[$slot->value] = '';
        }
    }

    public function test(string $scope, SendDiscordTest $test): void
    {
        $slot = $this->slot($scope);
        $result = $test->handle($this->account(), $slot);
        $this->notices[$slot->value] = match ($result?->outcome) {
            null => 'Save a webhook that Discord accepts first.',
            SendOutcome::Sent => 'Test sent.',
            SendOutcome::Gone => 'Discord no longer accepts this webhook ('.$result->status.').',
            SendOutcome::RateLimited, SendOutcome::Throttled => 'Wait a few seconds, then try again.',
            SendOutcome::Rejected, SendOutcome::Unavailable, SendOutcome::Uncertain => 'Discord did not take the test post.',
        };
    }

    public function remove(string $scope, RemoveDiscordWebhook $remove): void
    {
        $slot = $this->slot($scope);
        $remove->handle($this->account(), $slot);
        $this->urls[$slot->value] = '';
        $this->events[$slot->value] = [];
        $this->notices[$slot->value] = 'Removed.';
    }

    public function render(ShowDiscordWebhooks $show): View
    {
        return view('livewire.account.discord-webhooks', [
            'webhooks' => $show->handle($this->account()),
            'choices' => DiscordEvent::cases(),
        ]);
    }

    private function slot(string $scope): WebhookScope
    {
        return WebhookScope::tryFrom($scope) ?? abort(404);
    }
}
