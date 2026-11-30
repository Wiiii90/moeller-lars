@props([
    'value' => null,
])

{{-- Native Admin website input: accept a host-first address without
     browser type=url blocking the shared SafeLinkPolicy on save. --}}
<input
    type="text"
    inputmode="url"
    autocomplete="url"
    maxlength="2048"
    placeholder="www.example.de"
    {{ $attributes->class(['admin-inline-input'])->merge(['value' => $value]) }}
/>
