@foreach ($artworks as $artwork)
    <x-artwork-card :artwork="$artwork" :media="$media"
        :eager="($page === 1 && $loop->index < 2) || (int) $artwork->getKey() === ($stagedArtworkId ?? null)"
        :priority="($page === 1 && $loop->first) || (int) $artwork->getKey() === ($stagedArtworkId ?? null)"
        :editor-focus="(int) $artwork->getKey() === ($stagedArtworkId ?? null)"
        :gallery-index="true"
        :gallery-shift="$galleryOffsets[(int) $artwork->getKey()] ?? 0"
        :gallery-gap="$galleryGaps[(int) $artwork->getKey()] ?? 0" />
@endforeach
