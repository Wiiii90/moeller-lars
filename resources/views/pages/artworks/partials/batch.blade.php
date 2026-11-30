@foreach ($artworks as $artwork)
    <x-artwork-card :artwork="$artwork" :media="$media"
        :eager="$page === 1 && $loop->index < 2"
        :priority="$page === 1 && $loop->first"
        :gallery-index="true"
        :gallery-shift="$galleryOffsets[(int) $artwork->getKey()] ?? 0"
        :gallery-gap="$galleryGaps[(int) $artwork->getKey()] ?? 0" />
@endforeach
