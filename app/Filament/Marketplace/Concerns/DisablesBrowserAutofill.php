<?php

namespace App\Filament\Marketplace\Concerns;

use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;

/**
 * Stops the browser from filling the page's fields with saved data (names,
 * addresses, emails). Chrome ignores autocomplete="off" for its autofill, so the
 * fields get a value it does not recognise. Fields that set their own value
 * (e.g. new-password) keep it, because configureUsing runs before their chain.
 */
trait DisablesBrowserAutofill
{
    public function bootDisablesBrowserAutofill(): void
    {
        TextInput::configureUsing(fn (TextInput $input) => $input->autocomplete('ep-no-autofill'));
        Textarea::configureUsing(fn (Textarea $input) => $input->autocomplete('ep-no-autofill'));
    }
}
