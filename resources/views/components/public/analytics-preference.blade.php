@php
    $choice = \App\Domain\Analytics\BrowserInteractionConsent::choice(request());
@endphp
<details class="public-analytics-preference" @if ($choice === null) open @endif>
    <summary>{{ __('Analytics preferences') }}</summary>
    <p>{{ __('Allow optional measurement of artwork viewing time and interactions on this website using Matomo? You can change your choice here at any time. Server access statistics are processed separately.') }}</p>
    @if ($choice === \App\Domain\Analytics\BrowserInteractionConsent::ALLOW)
        <p>{{ __('Interaction measurement allowed.') }}</p>
    @elseif ($choice === \App\Domain\Analytics\BrowserInteractionConsent::DENY)
        <p>{{ __('Interaction measurement declined.') }}</p>
    @endif
    <p>{{ __('Your choice is stored for 180 days.') }}</p>
    <form method="post" action="{{ route('analytics.preference') }}">
        @csrf
        <input type="hidden" name="return_path" value="{{ request()->getPathInfo() }}">
        <div class="public-analytics-preference__actions">
            <button type="submit" name="choice" value="allow">{{ __('Allow interactions') }}</button>
            <button type="submit" name="choice" value="deny">{{ __('Decline interactions') }}</button>
        </div>
    </form>
</details>
