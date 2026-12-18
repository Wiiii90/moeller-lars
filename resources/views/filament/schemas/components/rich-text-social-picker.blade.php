<div
    x-ref="richSocialPanel"
    class="admin-rich-text-popover"
    popover="manual"
    wire:ignore.self
    x-on:change.stop="applySocialIcon()"
    x-on:click.outside="closeRichPanel('social')"
    x-on:keydown.escape.stop.prevent="closeRichPanel('social')"
    role="group"
    aria-label="{{ __('Social Media Icon') }}"
>
    @include('filament.schemas.components.rich-text-popover-header', [
        'title' => __('Social Media Icon'),
        'leadingIcon' => 'heroicon-o-at-symbol',
        'doneAction' => 'finishSocialIconEditor()',
        'closeAction' => "closeRichPanel('social')",
    ])
    <div class="admin-rich-text-popover__form">
        <label class="admin-rich-text-popover__label">
            {{ __('Platform') }}
            <x-admin.inline-select x-ref="richSocialPlatform" class="admin-form-control">
                <option value="" selected disabled>{{ __('Choose an icon') }}</option>
                @foreach (\App\Domain\Content\ArtistSocialIcon::catalogue() as $key => $name)
                    <option value="{{ $key }}">{{ $name }}</option>
                @endforeach
            </x-admin.inline-select>
        </label>
        <label class="admin-rich-text-popover__checkbox">
            <input x-ref="richSocialBrandColors" type="checkbox" />
            <span>{{ __('Use brand colors') }}</span>
        </label>
    </div>
</div>
