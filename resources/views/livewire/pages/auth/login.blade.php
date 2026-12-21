<?php

use App\Livewire\Forms\LoginForm;
use Illuminate\Support\Facades\Session;

use function Livewire\Volt\form;
use function Livewire\Volt\layout;

layout('layouts.guest');

form(LoginForm::class);

$login = function () {
    $this->validate();

    $this->form->authenticate();

    Session::regenerate();

    $this->redirectIntended(default: route('dashboard', absolute: false), navigate: true);
};

?>

<div>
    <h1 class="font-display text-[1.728rem] leading-[1.1] tracking-[-0.02em]">Masuk staf</h1>
    <p class="mt-1 text-sm text-muted">Untuk kasir, barista, dan admin.</p>

    <x-auth-session-status class="mt-4" :status="session('status')" />

    <form wire:submit="login" class="mt-6 grid gap-4">
        <div>
            <x-input-label for="email" value="Username atau email" />
            <x-text-input wire:model="form.email" id="email" type="text" name="email" required autofocus autocomplete="username" autocapitalize="none" spellcheck="false" />
            <x-input-error :messages="$errors->get('form.email')" class="mt-2" />
        </div>

        <div>
            <x-input-label for="password" value="Kata sandi" />
            <x-password-input wire:model="form.password" id="password" name="password" required autocomplete="current-password" />
            <x-input-error :messages="$errors->get('form.password')" class="mt-2" />
        </div>

        <label for="remember" class="inline-flex min-h-[44px] items-center gap-3">
            <input wire:model="form.remember" id="remember" type="checkbox" class="check" name="remember">
            <span class="text-sm">Ingat saya di perangkat ini</span>
        </label>

        <x-primary-button class="btn-block">Masuk</x-primary-button>

        @if (Route::has('password.request'))
            <a class="justify-self-center text-sm text-muted underline hover:text-ink" href="{{ route('password.request') }}" wire:navigate>
                Lupa kata sandi?
            </a>
        @endif
    </form>
</div>
