@props(['outcomes'])

@php
    $labels = [
        'accepted' => __('Accepted'),
        'pending' => __('Pending'),
        'expired' => __('Expired'),
        'revoked' => __('Revoked'),
    ];
    $total = array_sum($outcomes);
@endphp

<figure class="admin-invitation-outcomes" aria-label="{{ __('Invitation outcomes') }}">
    <dl class="admin-invitation-outcomes__plot">
        @foreach ($labels as $key => $label)
            @php($count = $outcomes[$key])
            <div class="admin-invitation-outcomes__row admin-invitation-outcomes__row--{{ $key }}">
                <dt>{{ $label }}</dt>
                <dd>{{ \App\Domain\Content\RegionalFormats::adminNumber($count) }}</dd>
                <dd class="admin-invitation-outcomes__track" aria-hidden="true">
                    @if ($count > 0)
                        <span style="--admin-invitation-share: {{ round($count / $total * 100, 4) }}%;"></span>
                    @endif
                </dd>
            </div>
        @endforeach
    </dl>
    <figcaption class="admin-invitation-outcomes__caption">
        {{ $total === 0 ? __('No invitations recorded yet') : __('Share of all recorded invitations') }}
    </figcaption>
</figure>
