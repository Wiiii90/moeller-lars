<select {{ $attributes->class('admin-inline-select') }}>
    {{-- Explicit selected-value box keeps Chromium's customizable select
        from painting the option text into the shared caret rail. --}}
    <button type="button"><selectedcontent></selectedcontent></button>
    {{ $slot }}
</select>
