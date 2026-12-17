<!doctype html>
<html class="fi" lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Accept Admin invitation') }}</title>
    @vite(['resources/css/admin.css', 'resources/js/admin-invitation.js'])
</head>
<body class="fi-simple-layout">
    <div class="fi-simple-main-ctn">
        <main class="fi-simple-main">
            <h1 class="admin-section__kicker">{{ __('Accept Admin invitation') }}</h1>
            <p>{{ __('Choose a name and password. Your account will use the address the invitation was sent to.') }}</p>
            <form class="admin-visual-stage__field-scroll" method="post" action="{{ route('admin.invitation.accept') }}"
                data-admin-invitation-form data-login="{{ route('filament.admin.auth.login') }}"
                data-missing-code="{{ __('Reopen the link from your invitation email or ask for a new one.') }}"
                data-failure="{{ __('Could not accept the invitation. Please try again or reopen the email link.') }}">
                @csrf
                <p data-admin-invitation-feedback role="alert"></p>
                <input type="hidden" name="invitation">
                @error('invitation')
                    <p role="alert">{{ $message }} {{ __('Reopen the link from your invitation email or ask for a new one.') }}</p>
                @enderror
                <noscript><p>{{ __('Enable JavaScript and reopen the invitation link to accept your invitation.') }}</p></noscript>
                <label class="admin-task-field">
                    <span>{{ __('Name') }}</span>
                    <input type="text" name="name" autocomplete="name" value="{{ old('name') }}" maxlength="255" required>
                </label>
                @error('name') <p role="alert">{{ $message }}</p> @enderror
                <label class="admin-task-field">
                    <span>{{ __('Password') }}</span>
                    <input type="password" name="password" autocomplete="new-password" required>
                </label>
                @error('password') <p role="alert">{{ $message }}</p> @enderror
                <label class="admin-task-field">
                    <span>{{ __('Confirm password') }}</span>
                    <input type="password" name="password_confirmation" autocomplete="new-password" required>
                </label>
                <x-admin.toolbar>
                    <button class="admin-action is-primary" type="submit" disabled>{{ __('Accept invitation') }}</button>
                    <a class="admin-action" href="{{ route('filament.admin.auth.login') }}">{{ __('Back to login') }}</a>
                </x-admin.toolbar>
            </form>
        </main>
    </div>
</body>
</html>
