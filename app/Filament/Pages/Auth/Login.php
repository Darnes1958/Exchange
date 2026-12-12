<?php

namespace App\Filament\Pages\Auth;

use Filament\Auth\Pages\Login as BaseLogin;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;

class Login extends BaseLogin
{
    protected function getEmailFormComponent(): Component
    {
        return TextInput::make('email')
            ->label(__('filament-panels::auth/pages/login.form.email.label'))
            ->email()
            ->required()
            ->autocomplete('username')
            ->autofocus()
            ->extraInputAttributes([
                // مزامنة التعبئة التلقائية للمتصفح مع حالة Livewire
                'x-on:change' => "\$wire.set('data.email', \$event.target.value, false)",
                'x-on:blur' => "\$wire.set('data.email', \$event.target.value, false)",
            ]);
    }

    protected function getPasswordFormComponent(): Component
    {
        return parent::getPasswordFormComponent()
            ->extraInputAttributes([
                'x-on:change' => "\$wire.set('data.password', \$event.target.value, false)",
                'x-on:blur' => "\$wire.set('data.password', \$event.target.value, false)",
            ]);
    }

    public function getFormContentComponent(): Component
    {
        return Form::make([EmbeddedSchema::make('form')])
            ->id('form')
            ->extraAttributes([
                // قبل الإرسال: انقل قيم الحقول الظاهرة (بما فيها التعبئة التلقائية) إلى Livewire
                'x-on:submit.capture' => <<<'JS'
                    const email = $el.querySelector('input[type=email]');
                    const password = $el.querySelector('input[type=password]');
                    if (email) { $wire.set('data.email', email.value, false); }
                    if (password) { $wire.set('data.password', password.value, false); }
                JS,
            ])
            ->livewireSubmitHandler('authenticate')
            ->footer([
                Actions::make($this->getFormActions())
                    ->alignment($this->getFormActionsAlignment())
                    ->fullWidth($this->hasFullWidthFormActions())
                    ->key('form-actions'),
            ])
            ->visible(fn (): bool => blank($this->userUndertakingMultiFactorAuthentication));
    }
}
