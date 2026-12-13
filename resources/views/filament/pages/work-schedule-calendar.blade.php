<x-filament-panels::page>
    <div wire:ignore id="schedule-calendar" class="visit-calendar schedule-calendar"></div>

    @vite('resources/js/filament/calendar.js')

    @script
        <script>
            let frames = 0

            const start = () => {
                const element = document.getElementById('schedule-calendar')

                if (element && window.initScheduleCalendar) {
                    window.initScheduleCalendar(element, $wire)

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
