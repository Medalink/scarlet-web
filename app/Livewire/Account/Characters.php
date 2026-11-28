<?php

namespace App\Livewire\Account;

use App\Actions\Account\ShowCharacters;
use App\Livewire\Concerns\ResolvesAccount;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The characters of the account, as cards on /account or as rows with their switches' states on /account/privacy.
 * Each character is a CharacterCard of its own, so a switch re-renders that character alone and reads nothing else.
 */
class Characters extends Component
{
    use ResolvesAccount;

    public const string CARDS = 'cards';

    public const string PRIVACY = 'privacy';

    #[Locked]
    public string $mode = self::CARDS;

    public function render(ShowCharacters $characters): View
    {
        return view('livewire.account.characters', ['characters' => $characters->handle($this->account(), $this->mode === self::CARDS)]);
    }
}
