<x-filament-panels::page>
    @if ($finished)
        <x-filament::section>
            <p>Duomenys jau perkelti. Šį puslapį galima pašalinti iš programos kodo.</p>
        </x-filament::section>
    @else
        <x-filament::section>
            <x-slot name="heading">Įkelti duomenų failą</x-slot>
            <x-slot name="description">
                Failas gaunamas komanda <code>php artisan data:export</code>. Visos lentelės išvalomos ir užpildomos failo duomenimis, vartotojai taip pat pakeičiami. Importas vykdomas tik vieną kartą.
            </x-slot>

            <div class="flex flex-col gap-4">
                <div
                    x-data="{ status: '' }"
                    x-on:livewire-upload-start="status = 'Failas keliamas...'"
                    x-on:livewire-upload-progress="status = 'Failas keliamas: ' + $event.detail.progress + '%'"
                    x-on:livewire-upload-finish="status = 'Failas įkeltas, galima importuoti.'"
                    x-on:livewire-upload-error="status = 'Failo įkelti nepavyko. Patikrinkite serverio žurnalą (livewire/upload-file).'"
                    class="flex flex-col gap-2"
                >
                    <input
                        type="file"
                        wire:model="dump"
                        accept=".gz"
                        @disabled($running)
                    />

                    <p x-show="status" x-text="status"></p>
                </div>

                @error('dump')
                    <p style="color: #b91c1c">{{ $message }}</p>
                @enderror

                @if ($error !== '')
                    <p style="color: #b91c1c">{{ $error }}</p>
                @endif

                @if ($running)
                    <div wire:poll.300ms="step">
                        <p>Importuojama: {{ $this->progress() }}%</p>
                        <ul>
                            @foreach ($expected as $table => $count)
                                <li>{{ $table }}: {{ $imported[$table] ?? 0 }} / {{ $count }}</li>
                            @endforeach
                        </ul>
                    </div>
                @else
                    <div>
                        <x-filament::button
                            wire:click="start"
                            wire:loading.attr="disabled"
                            wire:target="start,dump"
                        >
                            Importuoti
                        </x-filament::button>
                    </div>
                @endif
            </div>
        </x-filament::section>
    @endif
</x-filament-panels::page>
