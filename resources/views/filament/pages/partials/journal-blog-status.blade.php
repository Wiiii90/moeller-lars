<span class="journal-state is-{{ $entry['timing'] }}">{{ __(match ($entry['timing']) {
    'scheduled' => 'Scheduled',
    'published' => 'Last published',
    default => 'Not scheduled',
}) }}</span>
@if ($entry['publication'])
    <span class="journal-publication__date">{{ $entry['publication'] }}</span>
@endif
