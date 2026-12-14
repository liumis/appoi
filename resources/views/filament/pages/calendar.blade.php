<x-filament-panels::page>
    <div class="mb-4">
        {{ $this->filtersForm }}
    </div>

    @if (\App\Support\PanelAccess::seesArrivedQueue())
        <livewire:arrived-queue layout="list" wire:key="arrived-calendar" />
    @endif

    <div wire:ignore id="visit-calendar" class="visit-calendar" data-slot-minutes="{{ \App\Models\CompanySetting::calendarSlotMinutes() }}"></div>

    @vite('resources/js/filament/calendar.js')

    @script
        <script>
            let frames = 0

            const start = () => {
                const element = document.getElementById('visit-calendar')

                if (element && window.initVisitCalendar) {
                    window.initVisitCalendar(element, $wire)

                    return
                }

                if (frames++ > 120) {
                    return
                }

                requestAnimationFrame(start)
            }

            start()
        </script>
    @endscript
</x-filament-panels::page>
