<x-filament-panels::page>
    <div class="mb-4">
        {{ $this->filtersForm }}
    </div>

    @if (filled($this->filters['customer_id'] ?? null))
        @php($patientVisits = $this->patientVisits())
        <div class="calendar-patient-visits">
            <span class="calendar-patient-visits-title">Paciento vizitai:</span>
            @forelse ($patientVisits as $visit)
                <button
                    type="button"
                    @class(['is-upcoming' => $visit['upcoming']])
                    x-on:click="document.getElementById('visit-calendar')?.visitCalendar?.gotoDate(@js($visit['date']))"
                >{{ $visit['label'] }}</button>
            @empty
                <span>vizitų nėra</span>
            @endforelse
        </div>
    @endif

    @if (\App\Support\PanelAccess::seesArrivedQueue())
        <livewire:arrived-queue layout="list" wire:key="arrived-calendar" />
    @endif

    <div
        wire:ignore
        id="visit-calendar"
        class="visit-calendar"
        data-slot-minutes="{{ \App\Models\CompanySetting::calendarSlotMinutes() }}"
        data-date="{{ $this->calendarDate }}"
        data-view="{{ $this->calendarView }}"
    ></div>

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
