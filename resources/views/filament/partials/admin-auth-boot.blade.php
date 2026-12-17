{{-- Cover the first protected document before the native shell is painted.
     Ordinary SPA navigation has no startup overlay. A successful login may
     also arrive via SPA navigation, using the existing session flash marker. --}}
@php
    $protected = filament()->auth()->check() && ! request()->routeIs('filament.admin.auth.*');
    $arrival = $protected && (
        session()->get('admin.boot.arrival') === true
        || (request()->isMethod('GET') && ! request()->hasHeader('X-Livewire-Navigate'))
    );
    $loadingLabel = request()->routeIs('filament.admin.pages.dashboard')
        ? __('Loading Dashboard')
        : __('Loading Administration');
@endphp
@if ($arrival || request()->routeIs('filament.admin.auth.login'))
<div class="admin-auth-boot" data-admin-auth-boot
    @if ($arrival) data-arrival @else hidden @endif
    data-phase="0"
    data-boot-dashboard-label="{{ __('Loading Dashboard') }}"
    data-boot-administration-label="{{ __('Loading Administration') }}">
    <div class="admin-auth-boot__center">
        @include('filament.partials.admin-auth-light', ['prefix' => 'admin-boot-light', 'startup' => true])
        <div class="admin-auth-boot__status" role="status" aria-live="polite" data-boot-status>{{ $arrival ? $loadingLabel : '' }}</div>
        <div class="admin-auth-boot__rail" role="progressbar" aria-label="{{ __('Administration startup') }}" data-boot-progress></div>
        <template data-boot-labels>
            <span>{{ __('Signing in') }}</span>
            <span>{{ __('Authentication successful') }}</span>
            <span>{{ $loadingLabel }}</span>
            <span>{{ $loadingLabel }}</span>
            <span>{{ $loadingLabel }}</span>
        </template>
    </div>
</div>
@endif
