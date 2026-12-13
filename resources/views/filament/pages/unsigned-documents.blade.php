<x-filament-panels::page>
    {{ $this->table }}
</x-filament-panels::page>

@script
    <script>
        if (! window.appoiClearUnsignedPersonalCodes) {
            window.appoiClearUnsignedPersonalCodes = true

            document.addEventListener('livewire:navigated', () => {
                const page = window.Livewire.all().find((component) => component.name === 'App\\Filament\\Pages\\UnsignedDocuments')

                if (! page) {
                    return
                }

                const codes = page.$wire.get('personalCodes') || {}
                const filled = Object.values(codes).some((value) => String(value ?? '') !== '')

                if (filled) {
                    page.$wire.forgetPagePersonalCodes()
                }
            })
        }
    </script>
@endscript
