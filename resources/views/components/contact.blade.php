@props([
    'title' => 'Contact',
    'headingId' => 'contact-heading',
    'headingClass' => 'category-heading',
    'showHeading' => true,
    'submittable' => true,
    'footerComposer' => false,
    'fieldPrefix' => 'contact',
    'submissionSource' => null,
    'locale' => \App\Domain\Content\PublicLegalContent::DEFAULT_LOCALE,
])

@php
    $label = static fn (string $key): string => \App\Domain\Content\PublicLegalContent::label($key, $locale);
@endphp

<section class="contact-section" @if ($showHeading) aria-labelledby="{{ $headingId }}" @endif>
    @if ($showHeading)
        <h2 id="{{ $headingId }}" class="{{ $headingClass }}">{{ filled($title) ? $title : $label('contact') }}</h2>
    @endif

    @if ($errors->has('contact'))
        <p class="contact-message" role="alert">{{ $errors->first('contact') }}</p>
    @endif

    @if ($submittable)
        <form class="contact-form contact-form--composer" data-contact-composer method="post" action="{{ route('contact.submit') }}">
            @csrf
            @if ($submissionSource !== null)
                <input type="hidden" name="contact_source" value="{{ $submissionSource }}">
            @endif
            @if ($locale !== \App\Domain\Content\PublicLegalContent::DEFAULT_LOCALE)
                <input type="hidden" name="footer_locale" value="{{ $locale }}">
            @endif
    @else
        <div class="contact-form contact-form--composer" data-contact-composer role="group" aria-label="{{ $label('preview') }}">
    @endif

        <div class="contact-form__surface">
            <div class="contact-form__field contact-form__field--name">
                <label for="{{ $fieldPrefix }}-name">{{ $label('name') }}</label>
                <input id="{{ $fieldPrefix }}-name" name="name" type="text" autocomplete="name" placeholder="{{ $label('name') }}" maxlength="160" value="{{ old('name') }}">
                @error('name')<p class="contact-form__error">{{ $message }}</p>@enderror
            </div>

            <div class="contact-form__field contact-form__field--email">
                <label for="{{ $fieldPrefix }}-email">{{ $label('email') }}</label>
                <input id="{{ $fieldPrefix }}-email" name="email" type="email" autocomplete="email" placeholder="{{ $label('email') }}" maxlength="320" required value="{{ old('email') }}">
                @error('email')<p class="contact-form__error">{{ $message }}</p>@enderror
            </div>

            <div class="contact-form__field contact-form__field--message">
                <label for="{{ $fieldPrefix }}-message">{{ $label('message') }}</label>
                <textarea id="{{ $fieldPrefix }}-message" name="message" placeholder="{{ $label('message') }}" maxlength="5000" rows="3" required>{{ old('message') }}</textarea>
                @error('message')<p class="contact-form__error">{{ $message }}</p>@enderror
            </div>

            <button class="contact-form__send" @if ($submittable) type="submit" @else type="button" disabled @endif>
                @if ($footerComposer)
                    <x-public-icon name="paper-plane" />
                    <span>{{ $label('send') }}!</span>
                @else
                    {{ $label('send') }}
                @endif
            </button>
        </div>

        @if ($submittable)
            <div class="contact-form__honeypot" aria-hidden="true">
                <label for="{{ $fieldPrefix }}-company">{{ $label('company') }}</label>
                <input id="{{ $fieldPrefix }}-company" name="company" type="text" tabindex="-1" autocomplete="off">
            </div>
            </form>
        @else
            </div>
        @endif
</section>
