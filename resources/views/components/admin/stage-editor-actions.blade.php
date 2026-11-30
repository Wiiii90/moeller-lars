@props([
    'discard' => null,
    'submit' => null,
    'discardAll' => null,
    'submitAll' => null,
    'discardTitle' => null,
    'submitTitle' => null,
    'discardAllTitle' => null,
    'submitAllTitle' => null,
    'discardAriaLabel' => null,
    'submitAriaLabel' => null,
    'discardAllAriaLabel' => null,
    'submitAllAriaLabel' => null,
])

@php
    $groups = [
        [
            ['command' => $discardAll, 'label' => __('Discard All'), 'title' => $discardAllTitle, 'aria' => $discardAllAriaLabel, 'icon' => \App\Filament\Support\AdminIcon::Clear->mini(), 'danger' => true],
            ['command' => $submitAll, 'label' => __('Submit All'), 'title' => $submitAllTitle, 'aria' => $submitAllAriaLabel, 'icon' => \App\Filament\Support\AdminIcon::SubmitAll->value, 'danger' => false],
        ],
        [
            ['command' => $discard, 'label' => __('Discard'), 'title' => $discardTitle, 'aria' => $discardAriaLabel, 'icon' => \App\Filament\Support\AdminIcon::Clear->mini(), 'danger' => true],
            ['command' => $submit, 'label' => __('Submit'), 'title' => $submitTitle, 'aria' => $submitAriaLabel, 'icon' => \App\Filament\Support\AdminIcon::DialogSubmit->mini(), 'danger' => false],
        ],
    ];
    // One loading boundary across both groups, including parameterized commands.
    $targets = collect([$discard, $submit, $discardAll, $submitAll])
        ->filter()->map(static fn (string $command): string => explode('(', $command, 2)[0])
        ->unique()->implode(',');
@endphp

<div {{ $attributes->class(['gallery-stage__editor-actions', 'admin-toolbar']) }}>
    @foreach ($groups as $index => $group)
        @if ($group[0]['command'] !== null && $group[1]['command'] !== null)
            <div @class(['gallery-stage__action-group', 'gallery-stage__action-group--batch' => $index === 0])>
                @foreach ($group as $action)
                    <button @class(['admin-action', 'is-danger' => $action['danger'], 'is-success' => ! $action['danger']])
                        type="button" wire:click="{{ $action['command'] }}"
                        wire:loading.attr="disabled" wire:target="{{ $targets }}"
                        aria-label="{{ $action['aria'] ?? $action['label'] }}"
                        title="{{ $action['title'] ?? $action['label'] }}">
                        <x-filament::icon :icon="$action['icon']" />
                        <span class="gallery-stage__action-label">{{ $action['label'] }}</span>
                    </button>
                @endforeach
            </div>
        @endif
    @endforeach
</div>
