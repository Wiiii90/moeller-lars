@foreach ($entry['activity_changes'] ?? [$entry] as $changeEntry)
    @php
        $changes = is_array($changeEntry['change_items'] ?? null) ? $changeEntry['change_items'] : [];
        $total = max(count($changes), (int) ($changeEntry['change_count'] ?? 0));
        $target = trim((string) ($changeEntry['change_target'] ?? ''));
        $activityTitle = $changeEntry['activity_title'] ?? null;
        $activityDetails = $changeEntry['activity_details'] ?? null;
    @endphp

    @if ($activityTitle !== null)
        <div class="admin-detail-dialog__field admin-dashboard__change-context">
            <span>{{ __('Activity') }}</span>
            <p>{{ $activityTitle }}</p>
        </div>
    @endif
    @if ($target !== '' && ($changes !== [] || $activityTitle !== null))
        <div class="admin-detail-dialog__field admin-dashboard__change-context">
            <span>{{ __('Affected object') }}</span>
            <p>{{ $target }}</p>
        </div>
    @endif
    @if ($activityDetails !== null)
        <div class="admin-detail-dialog__field admin-dashboard__change-context">
            <p>{{ $activityDetails }}</p>
        </div>
    @endif
    @if ($changes !== [])
        <div class="admin-detail-dialog__field admin-dashboard__change-context">
            <span>{{ __('Changed fields') }}</span>
            <dl class="admin-dashboard__change-list">
                @foreach ($changes as $change)
                    <div class="admin-dashboard__change-item">
                        <dt>{{ $change['label'] }}</dt>
                        <dd>
                            <dl class="admin-dashboard__change-values">
                                <div>
                                    <dt>{{ __('Before') }}</dt>
                                    <dd>{{ $change['before'] }}</dd>
                                </div>
                                <div>
                                    <dt>{{ __('After') }}</dt>
                                    <dd>{{ $change['after'] }}</dd>
                                </div>
                            </dl>
                        </dd>
                    </div>
                @endforeach
            </dl>
            @if ($total > count($changes))
                <p class="admin-dashboard__change-rest">{{ $total - count($changes) }} {{ __('additional field changes') }}</p>
            @endif
        </div>
    @endif
@endforeach
