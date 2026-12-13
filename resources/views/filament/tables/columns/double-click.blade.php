@php
    $state = $getState();

    if ($state instanceof \BackedEnum) {
        $state = $state->value;
    } elseif ($state instanceof \Carbon\CarbonInterface) {
        $state = $state->toDateString();
    }

    $editor = $editor ?? 'text';
    $options = $options ?? [];
    $method = $method ?? 'saveCustomerCell';
    $suffix = $suffix ?? '';
    $input = $editor === 'boolean' ? (bool) $state : ($state ?? '');
    $recordKey = $getRecord()->getKey();
    $field = $getName();
    $rangeTo = $editor === 'range' ? $getRecord()->price_to : null;
    $money = fn (mixed $amount): string => number_format((float) $amount, 2, ',', ' ').' €';
    $summary = ($summaryFields ?? []) === []
        ? ''
        : \App\Filament\Tables\TemplateTable::line($getRecord(), $summaryFields, $detailLabels ?? [], $detailOptions ?? []);
    $details = ($summaryFields ?? []) === []
        ? ''
        : \App\Filament\Tables\TemplateTable::tooltip($getRecord(), $detailLabels ?? [], $detailOptions ?? []);

    if ($input === '' || $input === null) {
        $display = '—';
    } elseif ($editor === 'money') {
        $display = $money($input);
    } elseif ($editor === 'range') {
        $display = $money($input).'–'.$money($rangeTo);
    } else {
        $display = (string) $input;

        if ($editor === 'textarea' && mb_strlen($display) > 40) {
            $display = mb_substr($display, 0, 40).'…';
        } else {
            $display .= $suffix;
        }
    }
@endphp

<div>
<div
    x-data="{
        editing: false,
        skip: false,
        editor: @js($editor),
        method: @js($method),
        suffix: @js($suffix),
        value: @js($input),
        original: @js($input),
        rangeTo: @js($rangeTo),
        originalRangeTo: @js($rangeTo),
        labels: @js($options),
        colors: @js($colors ?? []),
        lock() {
            const table = this.$el.closest('table')

            if (! table || table.dataset.inlineLock === '1') {
                return
            }

            const tableWidth = table.getBoundingClientRect().width
            table.querySelectorAll('thead th').forEach((header) => {
                header.style.width = header.getBoundingClientRect().width + 'px'
            })
            table.style.width = tableWidth + 'px'
            table.style.tableLayout = 'fixed'
            table.dataset.inlineLock = '1'
            this.$el.style.width = '100%'
            this.$el.style.maxWidth = '100%'
            if (this.$el.parentElement) {
                this.$el.parentElement.style.width = '100%'
                this.$el.parentElement.style.maxWidth = '100%'
            }
        },
        unlock() {
            const table = this.$el.closest('table')

            if (! table) {
                return
            }

            table.style.tableLayout = ''
            table.style.width = ''
            table.querySelectorAll('thead th').forEach((header) => {
                header.style.width = ''
            })
            delete table.dataset.inlineLock
            this.$el.style.width = ''
            this.$el.style.maxWidth = ''
            if (this.$el.parentElement) {
                this.$el.parentElement.style.width = ''
                this.$el.parentElement.style.maxWidth = ''
            }
        },
        open() {
            this.lock()
            this.editing = true
            this.$nextTick(() => this.$refs.input?.focus())
        },
        cancel() {
            this.skip = true
            this.value = this.original
            this.rangeTo = this.originalRangeTo
            this.editing = false
            this.unlock()
        },
        async save() {
            if (this.skip) {
                this.skip = false
                return
            }

            if (String(this.value ?? '') === String(this.original ?? '')) {
                this.editing = false
                this.unlock()
                return
            }

            try {
                const ok = await $wire[this.method](@js($recordKey), @js($field), this.value)

                if (! ok) {
                    this.value = this.original
                } else {
                    this.original = this.value
                }
            } catch (error) {
                this.value = this.original
            }

            this.editing = false
            this.unlock()
        },
        async saveRange() {
            if (this.skip) {
                this.skip = false
                return
            }

            if (String(this.value ?? '') === String(this.original ?? '') && String(this.rangeTo ?? '') === String(this.originalRangeTo ?? '')) {
                this.editing = false
                this.unlock()
                return
            }

            try {
                const ok = await $wire[this.method](@js($recordKey), this.value, this.rangeTo)

                if (! ok) {
                    this.value = this.original
                    this.rangeTo = this.originalRangeTo
                } else {
                    this.original = this.value
                    this.originalRangeTo = this.rangeTo
                }
            } catch (error) {
                this.value = this.original
                this.rangeTo = this.originalRangeTo
            }

            this.editing = false
            this.unlock()
        },
        async toggle() {
            const next = ! this.value
            this.value = next

            try {
                const ok = await $wire[this.method](@js($recordKey), @js($field), next)

                if (! ok) {
                    this.value = this.original
                    return
                }

                this.original = next
            } catch (error) {
                this.value = this.original
            }
        },
        money(amount) {
            const number = Number(String(amount ?? '').replace(',', '.'))

            if (! Number.isFinite(number)) {
                return '—'
            }

            const [whole, fraction] = number.toFixed(2).split('.')

            return whole.replace(/\B(?=(\d{3})+(?!\d))/g, ' ') + ',' + fraction + ' €'
        },
        text() {
            if (this.editor === 'money') {
                return this.money(this.value)
            }

            if (this.editor === 'range') {
                return this.money(this.value) + '–' + this.money(this.rangeTo)
            }

            if (this.value === '' || this.value === null) {
                return '—'
            }

            const text = String(this.value)

            if (this.editor === 'textarea' && text.length > 40) {
                return text.slice(0, 40) + '…'
            }

            return text + (this.suffix || '')
        },
    }"
    x-on:dblclick.stop.prevent="editor === 'boolean' ? toggle() : open()"
    x-on:click="if (! window.matchMedia('(pointer: coarse)').matches) return; editor === 'boolean' ? toggle() : open()"
    title="Dukart spustelėkite, kad pakeistumėte"
    style="min-height: 1.75rem; cursor: pointer; touch-action: manipulation; {{ $editor === 'boolean' ? 'text-align: center;' : '' }}"
>
    @if ($editor === 'select')
        <select
            x-cloak
            x-show="editing"
            x-ref="input"
            x-model="value"
            x-on:change="save()"
            x-on:blur="save()"
            x-on:keydown.escape.prevent="cancel()"
            style="width: 0; min-width: 100%; max-width: 100%; box-sizing: border-box; border: 1px solid #C9C9C9; border-radius: 0; background: #fff; font: inherit; padding: 0.15rem 0.35rem;"
        >
            @foreach ($options as $optionValue => $optionLabel)
                <option value="{{ $optionValue }}">{{ $optionLabel }}</option>
            @endforeach
        </select>
    @elseif ($editor === 'textarea')
        <textarea
            x-cloak
            x-show="editing"
            x-ref="input"
            x-model="value"
            rows="3"
            x-on:keydown.escape.prevent="cancel()"
            x-on:blur="save()"
            style="width: 0; min-width: 100%; max-width: 100%; box-sizing: border-box; border: 1px solid #C9C9C9; border-radius: 0; background: #fff; font: inherit; padding: 0.15rem 0.35rem;"
        ></textarea>
    @elseif ($editor === 'color')
        <input
            x-cloak
            x-show="editing"
            x-ref="input"
            x-model="value"
            type="color"
            x-on:change="save()"
            x-on:keydown.escape.prevent="cancel()"
            style="width: 2.5rem; height: 1.75rem; padding: 0; border: 1px solid #C9C9C9; background: #fff;"
        />
    @elseif ($editor === 'range')
        <span
            x-cloak
            x-show="editing"
            x-on:focusout="if (! $el.contains($event.relatedTarget)) saveRange()"
            class="price-inline-range"
        >
            <input
                x-ref="input"
                x-model="value"
                type="number"
                min="0"
                step="0.01"
                inputmode="decimal"
                x-on:keydown.enter.prevent="saveRange()"
                x-on:keydown.escape.prevent="cancel()"
                class="price-inline-input"
            />
            <span>–</span>
            <input
                x-model="rangeTo"
                type="number"
                min="0"
                step="0.01"
                inputmode="decimal"
                x-on:keydown.enter.prevent="saveRange()"
                x-on:keydown.escape.prevent="cancel()"
                class="price-inline-input"
            />
        </span>
    @elseif ($editor !== 'boolean')
        <input
            x-cloak
            x-show="editing"
            x-ref="input"
            x-model="value"
            @if ($editor === 'number') min="1" max="1440" step="1" @endif
            @if ($editor === 'money') min="0" step="0.01" inputmode="decimal" @endif
            type="{{ match ($editor) { 'date' => 'date', 'email' => 'email', 'tel' => 'tel', 'number', 'money' => 'number', default => 'text' } }}"
            x-on:keydown.enter.prevent="save()"
            x-on:keydown.escape.prevent="cancel()"
            x-on:blur="save()"
            @class(['price-inline-input' => $editor === 'money'])
            style="{{ $editor === 'money' ? 'width: 7.5rem; box-sizing: border-box;' : 'width: 0; min-width: 100%; max-width: 100%; box-sizing: border-box;' }} border: 1px solid #C9C9C9; border-radius: 0; background: #fff; font: inherit; padding: 0.15rem 0.35rem;"
        />
    @endif

    @if ($editor === 'select')
        <span
            x-show="! editing"
            class="fi-badge fi-size-sm fi-color fi-text-color-700"
            x-bind:class="'fi-color-' + (colors[value] || 'gray')"
        >
            <span class="fi-badge-label-ctn">
                <span class="fi-badge-label" x-text="labels[value] || '—'">{{ $options[$input] ?? '—' }}</span>
            </span>
        </span>
    @elseif ($editor === 'color')
        <template x-if="! editing">
            <span
                x-bind:style="{ background: value || '#3a87ad' }"
                style="display: inline-block; width: 1.25rem; height: 1.25rem; border: 1px solid #C9C9C9;"
            ></span>
        </template>
    @elseif ($editor !== 'boolean')
        <span
            x-show="! editing"
            x-text="text()"
            style="display: inline-block; min-height: 1.25rem; {{ $editor === 'range' ? 'width: 13rem; white-space: nowrap;' : ($editor === 'money' ? 'width: 7.5rem; white-space: nowrap;' : 'min-width: 1.5rem;') }} {{ ($bold ?? false) ? 'font-weight: 700;' : '' }}"
        >{{ $display }}</span>
    @else
        <span x-show="! editing" style="display: inline-flex; justify-content: center;">
        <svg x-show="value" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="#15803d" style="width: 1.25rem; height: 1.25rem;" aria-label="Taip">
            <path fill-rule="evenodd" d="M16.7 5.3a1 1 0 0 1 0 1.4l-7.2 7.2a1 1 0 0 1-1.4 0L3.3 9.1a1 1 0 1 1 1.4-1.4l4.1 4.1 6.5-6.5a1 1 0 0 1 1.4 0Z" clip-rule="evenodd" />
        </svg>
        <svg x-show="! value" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="#9ca3af" style="width: 1.25rem; height: 1.25rem;" aria-label="Ne">
            <path d="M6.3 5.2a.75.75 0 0 0-1.1 1.1L8.9 10l-3.7 3.7a.75.75 0 1 0 1.1 1.1L10 11.1l3.7 3.7a.75.75 0 1 0 1.1-1.1L11.1 10l3.7-3.7a.75.75 0 0 0-1.1-1.1L10 8.9 6.3 5.2Z" />
        </svg>
    </span>
    @endif
</div>
@if ($summary !== '')
    <div
        class="template-summary"
        title="{{ $details }}"
        style="margin-top: 0.2rem; max-width: 36rem; font-weight: 400; color: #444444; white-space: normal; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;"
    >{{ $summary }}</div>
@endif
</div>
