<x-app-layout>
    <x-slot name="header">
        <h1 class="page-title">Profil</h1>
    </x-slot>

    <div class="grid max-w-2xl gap-4">
        <section class="panel p-5 sm:p-6">
            <livewire:profile.update-profile-information-form />
        </section>

        <section class="panel p-5 sm:p-6">
            <livewire:profile.update-password-form />
        </section>

        <section class="panel p-5 sm:p-6">
            <livewire:profile.delete-user-form />
        </section>
    </div>
</x-app-layout>
