@php
    $customerId = $getRecord()->customer_id;
@endphp

@if (filled($customerId))
    <div class="fi-input-wrp" style="min-width: 8.5rem" x-on:click.stop>
        <input
            type="text"
            inputmode="numeric"
            maxlength="11"
            autocomplete="off"
            spellcheck="false"
            placeholder="11 skaitmenų"
            aria-label="Asmens kodas"
            class="fi-input"
            x-on:input="const d=[...$el.value].filter(c=>'0123456789'.includes(c)).slice(0,11).join(''); if ($el.value!==d) $el.value=d"
            wire:model.live.debounce.250ms="personalCodes.{{ (int) $customerId }}"
        />
    </div>
@endif
