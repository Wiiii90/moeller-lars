<div class="admin-confirmation-content">
    @if (filled($description))
        <p class="admin-confirmation-content__description">{{ $description }}</p>
    @endif

    @if ($content !== null)
        {{ $content }}
    @endif
</div>
