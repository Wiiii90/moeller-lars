<video class="artwork-card__video"
    src="{{ $url }}" @if ($poster) poster="{{ $poster }}" @endif
    aria-label="{{ $label }}" controls loop playsinline preload="metadata" data-public-loop-video></video>
