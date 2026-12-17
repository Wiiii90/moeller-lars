<div class="admin-confirmation-content">
    @if (filled($description))
        <p class="admin-confirmation-content__description">{{ $description }}</p>
    @endif

    @if ($content instanceof \Illuminate\Contracts\View\View)
        {!! $content->render() !!}
    @elseif ($content !== null)
        {{ $content }}
    @endif
</div>
