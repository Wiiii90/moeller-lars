<?php

use App\Domain\Admin\AdminActivityNotificationContext;
use App\Domain\Admin\AdminAuditService;
use App\Domain\Content\ExhibitionEditorialService;
use App\Domain\Content\JournalEntryOrderService;
use App\Domain\Content\SiteSectionEditorialService;
use App\Filament\Pages\JournalWorkspace;
use App\Models\AdminActivityOrderingEvent;
use App\Models\AdminNotification;
use App\Models\AuditEvent;
use App\Models\BlogPost;
use App\Models\Exhibition;
use App\Models\JournalEntryMedia;
use App\Models\MediaAsset;
use App\Models\SiteSection;
use App\Models\User;
use Carbon\Carbon;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;

it('reserves position one for a new Journal entry and keeps existing order contiguous', function (): void {
    $section = SiteSection::query()->create([
        'type' => SiteSection::TYPE_JOURNAL,
        'template' => SiteSection::JOURNAL_TEMPLATE_BLOG,
        'title' => 'Blog',
        'navigation_label' => 'Blog',
        'slug' => 'blog-ordering-test',
        'state' => 'hidden',
        'position' => 100,
        'parent_id' => null,
        'artwork_category_id' => null,
    ]);

    $first = BlogPost::query()->create([
        'site_section_id' => $section->getKey(),
        'slug' => 'first-existing-post',
        'title' => 'First existing post',
        'body' => null,
        'state' => 'draft',
        'position' => 4,
        'excerpt' => null,
        'published_at' => null,
        'scheduled_at' => null,
    ]);
    $second = BlogPost::query()->create([
        'site_section_id' => $section->getKey(),
        'slug' => 'second-existing-post',
        'title' => 'Second existing post',
        'body' => null,
        'state' => 'draft',
        'position' => 9,
        'excerpt' => null,
        'published_at' => null,
        'scheduled_at' => null,
    ]);

    $position = app(JournalEntryOrderService::class)->nextPosition(new BlogPost, (int) $section->getKey());

    expect($position)->toBe(1)
        ->and(BlogPost::query()->where('site_section_id', $section->getKey())->orderBy('position')->pluck('id')->all())
        ->toBe([(int) $first->getKey(), (int) $second->getKey()])
        ->and(BlogPost::query()->where('site_section_id', $section->getKey())->orderBy('position')->pluck('position')->all())
        ->toBe([2, 3]);
});

it('records one logical Activity event when a Journal reorder rewrites several positions', function (): void {
    $actor = User::factory()->admin()->create();
    $this->actingAs($actor, 'web');

    $section = SiteSection::query()->create([
        'type' => SiteSection::TYPE_JOURNAL,
        'template' => SiteSection::JOURNAL_TEMPLATE_BLOG,
        'title' => 'Activity Blog',
        'navigation_label' => 'Activity Blog',
        'slug' => 'activity-blog-ordering-test',
        'state' => 'hidden',
        'position' => 100,
        'parent_id' => null,
        'artwork_category_id' => null,
    ]);

    $posts = collect(range(1, 3))->map(fn (int $position): BlogPost => BlogPost::query()->create([
        'site_section_id' => $section->getKey(),
        'slug' => 'activity-order-post-'.$position,
        'title' => 'Activity order post '.$position,
        'body' => null,
        'state' => 'draft',
        'position' => $position,
        'excerpt' => null,
        'published_at' => null,
        'scheduled_at' => null,
    ]));

    expect(app(JournalEntryOrderService::class)->moveToPosition($posts[0], 2))->toBeTrue();

    expect(BlogPost::query()
        ->where('site_section_id', $section->getKey())
        ->orderBy('position')
        ->pluck('id')
        ->map(fn (mixed $id): int => (int) $id)
        ->all())->toBe([
            (int) $posts[1]->getKey(),
            (int) $posts[2]->getKey(),
            (int) $posts[0]->getKey(),
        ]);

    $events = AuditEvent::query()->where('action', 'blog_post.reordered')->get();
    expect($events)->toHaveCount(1)
        ->and((int) $events->first()->entity_id)->toBe((int) $posts[0]->getKey())
        ->and(AdminActivityOrderingEvent::query()->whereKey($events->first()->getKey())->exists())->toBeTrue();
});

function journalOrderingFixture(string $template): array
{
    auth('web')->login(User::factory()->admin()->create());
    Filament::setCurrentPanel('admin');
    Filament::bootCurrentPanel();
    $section = app(SiteSectionEditorialService::class)->createJournal('Order Journal', 'order-journal', $template);
    $model = $template === 'blog' ? new BlogPost : new Exhibition;
    $entries = collect(range(1, 3))->map(fn (int $position) => $model->newQuery()->create([
        'site_section_id' => $section->id, 'title' => 'Entry '.$position,
        'state' => 'draft',
        ...($template === 'blog' ? ['position' => $position] : ['starts_on' => '2020-01-0'.$position]),
    ]));
    app(AdminActivityNotificationContext::class)->discard();

    return [$section, $entries];
}

it('sorts Blog entries with one audit and feedback and keeps repeated sorting silent', function (): void {
    [$section, $entries] = journalOrderingFixture('blog');
    $before = AuditEvent::query()->count();
    $method = 'sortPost';
    $editor = Livewire::test(JournalWorkspace::class, ['section' => $section->id])
        ->call($method, $entries[0]->id, 2)->assertHasNoErrors();
    expect($entries[0]->newQuery()->where('site_section_id', $section->id)->orderBy('position')->pluck('id')->all())
        ->toBe([$entries[1]->id, $entries[2]->id, $entries[0]->id])
        ->and(AuditEvent::query()->count())->toBe($before + 1)->and(AdminNotification::query()->count())->toBe(1)
        ->and(collect($editor->effects['dispatches'] ?? [])->where('name', 'admin-header-notification')->count())->toBe(1);
    $editor->call($method, $entries[0]->id, 2)->assertNotDispatched('admin-header-notification');
    expect(AuditEvent::query()->count())->toBe($before + 1)->and(AdminNotification::query()->count())->toBe(1);
});

it('returns from a nested Journal deletion or closes the whole dialog stack without deleting', function (string $template): void {
    [$section, $entries] = journalOrderingFixture($template);
    $type = $template === 'blog' ? 'post' : 'exhibition';
    $edit = 'edit'.ucfirst($type);
    $delete = 'dialogDelete'.ucfirst($type);
    $entry = $entries[1];
    $before = AuditEvent::query()->count();

    $dialog = Livewire::test(JournalWorkspace::class, ['section' => $section->id])
        ->mountAction($edit, [$type => $entry->id])
        ->call('mountAction', $delete);

    $confirmation = $dialog->instance()->getMountedAction();
    expect($confirmation->getModalCancelAction()?->getLabel())->toBe(__('Back'))
        ->and($confirmation->getParentActionsToCancelOnClose())->toBeTrue();

    $dialog->unmountAction(false);
    expect(array_column($dialog->instance()->mountedActions, 'name'))->toBe([$edit]);

    $dialog->call('mountAction', $delete);
    $dialog->unmountAction($dialog->instance()->getMountedAction()->getParentActionsToCancelOnClose());
    expect($dialog->instance()->mountedActions)->toBe([])
        ->and($entry->fresh())->not->toBeNull()
        ->and(AuditEvent::query()->count())->toBe($before);
})->with(['blog', 'exhibitions']);

it('deletes an unpublished Journal entry without losing other entries, compacting only Blog positions', function (string $template): void {
    [$section, $entries] = journalOrderingFixture($template);
    $before = AuditEvent::query()->count();
    $type = $template === 'blog' ? 'post' : 'exhibition';
    Livewire::test(JournalWorkspace::class, ['section' => $section->id])
        ->mountAction($template === 'blog' ? 'deletePost' : 'deleteExhibition', [$type => $entries[1]->id])
        ->callMountedAction()->assertHasNoErrors()->assertDontSee('Entry 2');
    $remaining = $entries[0]->newQuery()->where('site_section_id', $section->id)
        ->orderBy($template === 'blog' ? 'position' : 'id')->get();
    expect($remaining->pluck('id')->all())->toBe([$entries[0]->id, $entries[2]->id])
        ->and(AuditEvent::query()->count())->toBe($before + 1)->and(AdminNotification::query()->count())->toBe(1);
    if ($template === 'blog') {
        expect($remaining->pluck('position')->all())->toBe([1, 2]);
    } else {
        expect($remaining->pluck('starts_on')->all())->toBe(['2020-01-01', '2020-01-03']);
    }
})->with(['blog', 'exhibitions']);

it('rolls back every Blog position when reorder auditing fails', function (): void {
    [$section, $entries] = journalOrderingFixture('blog');
    $before = AuditEvent::query()->count();
    $audit = Mockery::mock(app(AdminAuditService::class));
    $audit->shouldReceive('recordOrdering')->once()->andThrow(new RuntimeException('Audit unavailable'));
    app()->instance(AdminAuditService::class, $audit);
    app()->forgetInstance(JournalEntryOrderService::class);
    expect(fn () => Livewire::test(JournalWorkspace::class, ['section' => $section->id])
        ->call('sortPost', $entries[0]->id, 2))->toThrow(RuntimeException::class, 'Audit unavailable');
    $current = $entries[0]->newQuery()->where('site_section_id', $section->id)->orderBy('position')->get();
    expect($current->pluck('id')->all())->toBe($entries->pluck('id')->all())->and($current->pluck('position')->all())->toBe([1, 2, 3])
        ->and(AuditEvent::query()->count())->toBe($before)->and(AdminNotification::query()->count())->toBe(0);
});

it('refuses to reorder entries from another Blog', function (): void {
    [$section, $entries] = journalOrderingFixture('blog');
    $other = app(SiteSectionEditorialService::class)->createJournal('Other Journal', 'other-journal', 'blog');
    $otherEntries = collect(range(1, 3))->map(fn (int $position): BlogPost => BlogPost::query()->create([
        'site_section_id' => $other->id,
        'title' => 'Other entry '.$position,
        'state' => 'draft',
        'position' => $position,
    ]));
    app(AdminActivityNotificationContext::class)->discard();

    $positions = static fn (): array => BlogPost::query()
        ->whereIn('site_section_id', [$section->id, $other->id])
        ->orderBy('site_section_id')->orderBy('position')->orderBy('id')
        ->get(['id', 'site_section_id', 'position'])->toArray();
    $editor = Livewire::test(JournalWorkspace::class, ['section' => $other->id])->assertStatus(200);
    expect($editor->instance()->canDragSort())->toBeTrue()
        ->and($editor->get('sectionId'))->toBe((int) $other->id)
        ->and($editor->get('total'))->toBe(3)
        ->and($otherEntries->pluck('id')->all())->not->toContain($entries[0]->id);
    $before = $positions();
    expect($before)->toHaveCount(6);
    $audits = AuditEvent::query()->count();
    $notifications = AdminNotification::query()->count();

    // Livewire's RequestBroker retains normal handling for ModelNotFoundException.
    // The scoped lookup must reject a valid ID and index with HTTP 404, not
    // silently return from the eligibility guard or change either Journal.
    $editor->call('sortPost', $entries[0]->id, 2)->assertStatus(404);

    expect($positions())->toBe($before)
        ->and(AuditEvent::query()->count())->toBe($audits)
        ->and(AdminNotification::query()->count())->toBe($notifications);
});

it('keeps published Journal entries when deletion is requested', function (string $template): void {
    [$section, $entries] = journalOrderingFixture($template);
    $ready = $template === 'blog' ? ['body' => 'Published post body'] : ['starts_on' => '2026-01-01', 'ends_on' => '2026-12-31'];
    $entries[1]->forceFill([...$ready, 'state' => 'published', 'published_at' => now()])->save();
    $before = AuditEvent::query()->count();
    $type = $template === 'blog' ? 'post' : 'exhibition';
    $editor = Livewire::test(JournalWorkspace::class, ['section' => $section->id])
        ->mountAction($template === 'blog' ? 'deletePost' : 'deleteExhibition', [$type => $entries[1]->id])->callMountedAction();
    expect($entries[1]->fresh()->state)->toBe('published')->and(AuditEvent::query()->count())->toBe($before)
        ->and(collect($editor->effects['dispatches'] ?? [])->where('name', 'admin-header-notification')->where('params.notification.status', 'success')->count())->toBe(0);
})->with(['blog', 'exhibitions']);

it('blocks Journal mutations after administrative access is lost', function (bool $guest): void {
    [$section, $entries] = journalOrderingFixture('blog');
    $actor = auth()->user();
    $editor = Livewire::test(JournalWorkspace::class, ['section' => $section->id])->mountAction('journalSettings');
    $before = AuditEvent::query()->count();
    if ($guest) {
        Auth::guard('web')->logout();
    } else {
        $actor->forceFill(['is_admin' => false])->save();
    }
    $editor->set('mountedActions.0.data.title', 'Unauthorized')->assertForbidden();
    expect($section->fresh()->title)->toBe('Order Journal')->and(AuditEvent::query()->count())->toBe($before)
        ->and(AdminNotification::query()->count())->toBe(0);
})->with(['guest' => true, 'revoked admin' => false]);

it('moves a selected Blog group with complete audits and one notification', function (): void {
    [$section, $entries] = journalOrderingFixture('blog');
    $before = AuditEvent::query()->count();
    $selection = 'selectedPostIds';
    $editor = Livewire::test(JournalWorkspace::class, ['section' => $section->id])
        ->set($selection, [$entries[0]->id, $entries[1]->id])->call('moveSelectedEntries', 'down')->assertHasNoErrors();
    expect($entries[0]->newQuery()->where('site_section_id', $section->id)->orderBy('position')->pluck('id')->all())
        ->toBe([$entries[2]->id, $entries[0]->id, $entries[1]->id])
        ->and(AuditEvent::query()->count())->toBe($before + 2)->and(AdminNotification::query()->count())->toBe(1)
        ->and(collect($editor->effects['dispatches'] ?? [])->where('name', 'admin-header-notification')->count())->toBe(1);
});

it('rolls back the complete selected Blog move if a later audit fails', function (): void {
    [$section, $entries] = journalOrderingFixture('blog');
    $before = AuditEvent::query()->count();
    $realAudit = app(AdminAuditService::class);
    $calls = 0;
    $audit = Mockery::mock($realAudit);
    $audit->shouldReceive('recordOrdering')->twice()->andReturnUsing(function (...$parameters) use (&$calls, $realAudit) {
        if (++$calls === 2) {
            throw new RuntimeException('Audit unavailable');
        }

        return $realAudit->recordOrdering(...$parameters);
    });
    app()->instance(AdminAuditService::class, $audit);
    app()->forgetInstance(JournalEntryOrderService::class);
    $selection = 'selectedPostIds';
    $editor = Livewire::test(JournalWorkspace::class, ['section' => $section->id])
        ->set($selection, [$entries[0]->id, $entries[1]->id])->call('moveSelectedEntries', 'down');
    expect($entries[0]->newQuery()->where('site_section_id', $section->id)->orderBy('position')->pluck('id')->all())
        ->toBe($entries->pluck('id')->all())->and(AuditEvent::query()->count())->toBe($before)
        ->and(collect($editor->effects['dispatches'] ?? [])->where('name', 'admin-header-notification')->where('params.notification.status', 'success')->count())->toBe(0);
});
it('restores the deleted Journal entry and unchanged surviving order when its audit fails', function (string $template): void {
    [$section, $entries] = journalOrderingFixture($template);
    $before = AuditEvent::query()->count();
    $audit = Mockery::mock(app(AdminAuditService::class));
    $audit->shouldReceive('record')->once()->andThrow(new RuntimeException('Audit unavailable'));
    app()->instance(AdminAuditService::class, $audit);
    $type = $template === 'blog' ? 'post' : 'exhibition';
    expect(fn () => Livewire::test(JournalWorkspace::class, ['section' => $section->id])
        ->mountAction($template === 'blog' ? 'deletePost' : 'deleteExhibition', [$type => $entries[1]->id])->callMountedAction())
        ->toThrow(RuntimeException::class, 'Audit unavailable');
    $current = $entries[0]->newQuery()->where('site_section_id', $section->id)
        ->orderBy($template === 'blog' ? 'position' : 'id')->get();
    expect($current->pluck('id')->all())->toBe($entries->pluck('id')->all())
        ->and(AuditEvent::query()->count())->toBe($before)->and(AdminNotification::query()->count())->toBe(0);
    if ($template === 'blog') {
        expect($current->pluck('position')->all())->toBe([1, 2, 3]);
    } else {
        expect($current->pluck('starts_on')->all())->toBe(['2020-01-01', '2020-01-02', '2020-01-03']);
    }
})->with(['blog', 'exhibitions']);

it('rejects invalid native Blog positions and malformed entry identifiers', function (string $invalid): void {
    [$section, $entries] = journalOrderingFixture('blog');
    $method = 'sortPost';
    $before = $entries[0]->newQuery()->where('site_section_id', $section->id)->orderBy('position')->get(['id', 'position'])->toArray();
    $audits = AuditEvent::query()->count();
    $id = $invalid === 'identifier' ? $entries[1]->id.'invalid' : $entries[1]->id;
    $position = $invalid === 'negative' ? -1 : ($invalid === 'overflow' ? 3 : 0);
    Livewire::test(JournalWorkspace::class, ['section' => $section->id])
        ->call($method, $id, $position)->assertNotDispatched('admin-header-notification');
    expect($entries[0]->newQuery()->where('site_section_id', $section->id)->orderBy('position')->get(['id', 'position'])->toArray())->toBe($before)
        ->and(AuditEvent::query()->count())->toBe($audits)
        ->and(AdminNotification::query()->count())->toBe(0);
})->with(['negative', 'overflow', 'identifier']);

it('leaves explicit Blog boundary moves silent and protects a mounted sort after access is revoked', function (): void {
    [$section, $entries] = journalOrderingFixture('blog');
    $sort = 'sortPost';
    $move = 'movePost';
    $before = AuditEvent::query()->count();
    $editor = Livewire::test(JournalWorkspace::class, ['section' => $section->id]);
    $editor->call($move, $entries[0]->id, 'up')->assertNotDispatched('admin-header-notification');
    $editor->call($move, $entries[2]->id, 'down')->assertNotDispatched('admin-header-notification');
    auth('web')->user()->forceFill(['is_admin' => false])->save();
    $editor->call($sort, $entries[0]->id, 2)->assertForbidden();
    expect($entries[0]->newQuery()->where('site_section_id', $section->id)->orderBy('position')->pluck('id')->all())->toBe($entries->pluck('id')->all())
        ->and(AuditEvent::query()->count())->toBe($before)
        ->and(AdminNotification::query()->count())->toBe(0);
});

it('orders Exhibitions by authored chronology and updates that order after a date edit, without manual ranks', function (): void {
    Carbon::setTestNow('2027-06-12 12:00:00');
    try {
        auth('web')->login(User::factory()->admin()->create());
        Filament::setCurrentPanel('admin');
        Filament::bootCurrentPanel();
        $section = app(SiteSectionEditorialService::class)->createJournal('Chronology journal', 'chronology-journal', 'exhibitions');
        $service = app(ExhibitionEditorialService::class);
        $records = collect([
            ['Past older', '2025', null],
            ['Upcoming later', '2027-08', null],
            ['Current longer', '2027-06-01', '2027-06-20'],
            ['Undated draft', null, null],
            ['Past newer', '2027-05', null],
            ['Upcoming sooner', '2027-07', null],
            ['Current shorter', '2027-06-10', '2027-06-13'],
            ['Uncertain month', '2027-06', null],
        ])->mapWithKeys(function (array $date) use ($service, $section): array {
            [$title, $start, $end] = $date;

            return [$title => $service->createDraft([
                'site_section_id' => $section->id, 'title' => $title,
                'starts_on' => $start, 'ends_on' => $end,
            ])];
        });
        app(AdminActivityNotificationContext::class)->discard();

        $editor = Livewire::test(JournalWorkspace::class, ['section' => $section->id]);
        expect(array_column($editor->get('exhibitions'), 'title'))->toBe([
            'Current shorter', 'Current longer', 'Uncertain month', 'Upcoming sooner',
            'Upcoming later', 'Past newer', 'Past older', 'Undated draft',
        ])->and($editor->instance()->canDragSort())->toBeFalse();

        $before = AuditEvent::query()->count();
        $editor->set('selectedExhibitionIds', [$records['Past older']->id])
            ->call('moveSelectedEntries', 'up')->assertNotDispatched('admin-header-notification');
        expect(AuditEvent::query()->count())->toBe($before);

        $editor->mountAction('editExhibition', ['exhibition' => $records['Past older']->id])
            ->set('mountedActions.0.data.starts_on', '2027-06-12')
            ->callMountedAction()->assertHasNoFormErrors();
        expect(array_column($editor->get('exhibitions'), 'title'))->toBe([
            'Past older', 'Current shorter', 'Current longer', 'Uncertain month',
            'Upcoming sooner', 'Upcoming later', 'Past newer', 'Undated draft',
        ])->and(AuditEvent::query()->count())->toBe($before + 1);
    } finally {
        Carbon::setTestNow();
    }
});

it('keeps canonical Blog ranks and unfiltered state metrics across filtered pages and a deletion', function (): void {
    auth('web')->login(User::factory()->admin()->create());
    Filament::setCurrentPanel('admin');
    Filament::bootCurrentPanel();
    $service = app(SiteSectionEditorialService::class);
    $section = $service->createJournal('Ranked Blog', 'ranked-blog', 'blog');
    $other = $service->createJournal('Independent Blog', 'independent-blog', 'blog');
    $ids = [];
    foreach (range(1, 26) as $rank) {
        $state = match ($rank) {
            1 => 'published',
            2 => 'scheduled',
            3 => 'unpublished',
            default => 'draft',
        };
        $ids[] = (int) BlogPost::query()->create([
            'site_section_id' => $section->id,
            'title' => sprintf('Ranked entry %02d', $rank),
            'body' => in_array($state, ['published', 'scheduled', 'unpublished'], true) ? '<p>Ranked entry content</p>' : null,
            'position' => $rank * 10,
            'state' => $state,
            'published_at' => $state === 'published' ? now()->subDay() : null,
            'scheduled_at' => $state === 'scheduled' ? now()->addDay() : null,
        ])->id;
    }
    BlogPost::query()->create([
        'site_section_id' => $other->id, 'title' => 'Ranked entry outside',
        'position' => 1, 'state' => 'draft',
    ]);
    $asset = MediaAsset::query()->create([
        'storage_key' => 'originals/rank-cover.jpg', 'original_filename' => 'rank-cover.jpg',
        'mime_type' => 'image/jpeg', 'byte_size' => 4,
        'sha256' => hash('sha256', 'rank-cover'), 'state' => 'available', 'alt_text' => 'Ranked post cover',
    ]);
    $variant = testStoredImageThumbnail($asset);
    JournalEntryMedia::query()->create([
        'blog_post_id' => $ids[25], 'media_asset_id' => $asset->id,
        'role' => JournalEntryMedia::ROLE_COVER, 'position' => 0,
    ]);

    $component = Livewire::test(JournalWorkspace::class, ['section' => $section->id])
        ->set('pageSize', 25)->assertSet('total', 26)->assertSet('pages', 2);
    $metrics = static fn () => collect($component->get('metrics'))->pluck('value', 'label')->only([
        'Published', 'Scheduled', 'Draft', 'Unpublished', 'Total',
    ])->all();
    $expected = ['Published' => 1, 'Scheduled' => 1, 'Draft' => 23, 'Unpublished' => 1, 'Total' => 26];
    expect($metrics())->toBe($expected);
    $rows = $component->get('posts');
    expect(array_column($rows, 'id'))->toBe(array_slice($ids, 0, 25))
        ->and(array_column($rows, 'rank'))->toBe(range(1, 25))
        ->and($rows[0]['can_move_up'])->toBeFalse()
        ->and($rows[24]['can_move_down'])->toBeTrue();

    $component->call('nextPage')->assertSet('page', 2);
    $rows = $component->get('posts');
    expect(array_column($rows, 'id'))->toBe([$ids[25]])
        ->and($rows[0]['rank'])->toBe(26)
        ->and($rows[0]['thumbnail_url'])->toBe(route('admin.media.variant', $variant))
        ->and($rows[0]['can_move_down'])->toBeFalse();
    $component->set('search', 'Ranked entry 10')->assertSet('page', 1)->assertSet('total', 1);
    $row = $component->get('posts')[0];
    expect($row['rank'])->toBe(10)
        ->and($row['can_move_up'])->toBeTrue()->and($row['can_move_down'])->toBeTrue()
        ->and($metrics())->toBe($expected);

    $component->set('search', '')->set('statusFilter', 'unscheduled')->assertSet('total', 24);
    expect(array_column($component->get('posts'), 'rank'))->toBe(range(3, 26))
        ->and($metrics())->toBe($expected);
    $component->mountAction('deletePost', ['post' => $ids[25]])->callMountedAction()->assertHasNoErrors();
    $component->assertSet('total', 23);
    expect(array_column($component->get('posts'), 'rank'))->toBe(range(3, 25))
        ->and($metrics())->toBe([...$expected, 'Draft' => 22, 'Total' => 25])
        ->and(BlogPost::query()->where('site_section_id', $other->id)->count())->toBe(1);

    $empty = $service->createJournal('Empty Blog', 'empty-ranked-blog', 'blog');
    $emptyEditor = Livewire::test(JournalWorkspace::class, ['section' => $empty->id])->assertSet('total', 0);
    expect(collect($emptyEditor->get('metrics'))->pluck('value', 'label')->only(array_keys($expected))->all())
        ->toBe(array_fill_keys(array_keys($expected), 0))
        ->and($emptyEditor->get('posts'))->toBe([]);
});

it('reads Blog movement availability from the persisted timeline without changing it', function (): void {
    [$section, $entries] = journalOrderingFixture('blog');
    $order = app(JournalEntryOrderService::class);
    $before = AuditEvent::query()->count();
    expect($order->movementAvailability($entries[0]))->toBe(['up' => false, 'down' => true])
        ->and($order->movementAvailability($entries[1]))->toBe(['up' => true, 'down' => true])
        ->and($order->movementAvailability($entries[2]))->toBe(['up' => true, 'down' => false])
        ->and(AuditEvent::query()->count())->toBe($before);

    expect($order->moveToPosition($entries[0], 2))->toBeTrue();
    // The original model still carries its old position.
    expect($order->movementAvailability($entries[0]))->toBe(['up' => true, 'down' => false])
        ->and($order->canMove($entries[0], 'down'))->toBeFalse()
        ->and(AuditEvent::query()->count())->toBe($before + 1);
    $entries[1]->delete();
    expect($order->movementAvailability($entries[1]))->toBe(['up' => false, 'down' => false]);
});
