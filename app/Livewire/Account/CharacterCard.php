<?php

namespace App\Livewire\Account;

use App\Actions\Account\CharacterSwitch;
use App\Actions\Account\SetCharacterSwitch;
use App\Livewire\Concerns\ResolvesAccount;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * One character of the account as a card or a row, with its privacy modal. Each switch saves when it changes and
 * the component renders from what it holds, so a change re-renders this character alone and queries nothing.
 */
class CharacterCard extends Component
{
    use ResolvesAccount;

    /** @var array{id: int, name: string, class: string|null, race: string|null, level: int|null, ruleset: string|null, played_seconds: int, sessions: int, last_upload: string|null} */
    #[Locked]
    public array $card;

    #[Locked]
    public string $mode = Characters::CARDS;

    #[Locked]
    public bool $isPublic = false;

    #[Locked]
    public bool $showEconomy = false;

    #[Locked]
    public bool $showSessions = false;

    /** @param array{id: int, name: string, class: string|null, race: string|null, level: int|null, ruleset: string|null, played_seconds: int, sessions: int, is_public: bool, show_economy: bool, show_sessions: bool, last_upload: string|null} $character */
    public function mount(array $character, string $mode): void
    {
        $this->card = [
            'id' => $character['id'],
            'name' => $character['name'],
            'class' => $character['class'],
            'race' => $character['race'],
            'level' => $character['level'],
            'ruleset' => $character['ruleset'],
            'played_seconds' => $character['played_seconds'],
            'sessions' => $character['sessions'],
            'last_upload' => $character['last_upload'],
        ];
        $this->mode = $mode;
        $this->isPublic = $character['is_public'];
        $this->showEconomy = $character['show_economy'];
        $this->showSessions = $character['show_sessions'];
    }

    public function setPublic(bool $on, SetCharacterSwitch $set): void
    {
        $set->handle($this->account(), $this->card['id'], CharacterSwitch::PublicPage, $on);
        $this->isPublic = $on;
    }

    public function setEconomy(bool $on, SetCharacterSwitch $set): void
    {
        $set->handle($this->account(), $this->card['id'], CharacterSwitch::Economy, $on);
        $this->showEconomy = $on;
    }

    public function setSessions(bool $on, SetCharacterSwitch $set): void
    {
        $set->handle($this->account(), $this->card['id'], CharacterSwitch::Sessions, $on);
        $this->showSessions = $on;
    }

    public function render(): View
    {
        return view('livewire.account.character-card');
    }
}
