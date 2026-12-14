@php
    $impersonator = \App\Support\Impersonation::impersonator();
    $user = \App\Support\PanelAccess::user();
@endphp

<div class="appoi-impersonation-banner">
    <span>
        Prisijungta kaip <strong>{{ $user?->displayName() ?: $user?->username }}</strong>
        ({{ $user?->username }}, {{ \App\Support\PanelAccess::role($user)?->getLabel() ?? '—' }})
    </span>

    <form method="POST" action="{{ route('impersonation.stop') }}">
        @csrf
        <button type="submit">Grįžti į {{ $impersonator?->username }}</button>
    </form>
</div>
