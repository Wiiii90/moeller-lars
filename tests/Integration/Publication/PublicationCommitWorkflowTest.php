<?php

use App\Domain\Admin\AdminSettingsService;
use App\Domain\Content\BlogEditorialService;
use App\Domain\Content\JournalTemplate;
use App\Domain\Content\SiteSectionEditorialService;
use App\Domain\Publication\PublicationService;
use App\Domain\Publication\PublicationSnapshot;
use App\Domain\Publication\PublicationVersionService;
use App\Filament\Support\AdminActivityFeed;
use App\Livewire\Admin\PublicationStateControl;
use App\Models\AdminNotification;
use App\Models\AuditEvent;
use App\Models\PublicationCheckpoint;
use App\Models\PublicationCheckpointEvent;
use App\Models\PublicContentSetting;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

require_once __DIR__.'/PublicationWorkflowFixtures.php';

beforeEach(function (): void {
    $this->actor = User::factory()->admin()->create();
    $this->actingAs($this->actor, 'web');
});

it('keeps the real public layout on committed appearance until one idempotent Commit promotes Working', function (): void {
    publicationWorkflowUseRenderableHome();
    publicationWorkflowSetGradientBaseline();

    $initialCheckpointCount = PublicationCheckpoint::query()->count();
    $oldCommitted = '#C9C3C3';
    $newWorking = '#0F19FA';

    expect(app(PublicationService::class)->hasPendingChanges())->toBeFalse();

    app(AdminSettingsService::class)->updatePublicContent(PublicContentSetting::general(), [
        'background_gradient_end' => $newWorking,
    ]);

    $event = AuditEvent::query()
        ->where('action', 'public_content_setting.updated')
        ->latest('id')
        ->firstOrFail();

    expect((string) DB::table('public.public_content_settings')
        ->where('scope', PublicContentSetting::SCOPE_GENERAL)
        ->value('background_gradient_end'))->toBe($newWorking)
        ->and((string) DB::table('committed.public_content_settings')
            ->where('scope', PublicContentSetting::SCOPE_GENERAL)
            ->value('background_gradient_end'))->toBe($oldCommitted)
        ->and(app(PublicationService::class)->hasPendingChanges())->toBeTrue()
        ->and(PublicationCheckpointEvent::query()->where('audit_event_id', $event->getKey())->exists())->toBeFalse();

    $this->get('/')
        ->assertOk()
        ->assertSee($oldCommitted, false)
        ->assertDontSee($newWorking, false);

    $preview = $this->get('/preview');
    $preview
        ->assertOk()
        ->assertSee($newWorking, false)
        ->assertDontSee($oldCommitted, false)
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive')
        ->assertHeader('Pragma', 'no-cache');
    publicationWorkflowAssertPrivateNoCache($preview);

    $pendingActivity = collect(app(AdminActivityFeed::class)->recent(20))
        ->firstWhere('id', (int) $event->getKey());
    expect($pendingActivity)->not->toBeNull()
        ->and($pendingActivity['publication_status'])->toBe('staged')
        ->and($pendingActivity['checkpoint_id'])->toBeNull();

    $checkpoint = app(PublicationService::class)->commit($this->actor);

    expect($checkpoint)->toBeInstanceOf(PublicationCheckpoint::class)
        ->and(PublicationCheckpoint::query()->count())->toBe($initialCheckpointCount + 1)
        ->and(app(PublicationService::class)->hasPendingChanges())->toBeFalse()
        ->and((string) DB::table('committed.public_content_settings')
            ->where('scope', PublicContentSetting::SCOPE_GENERAL)
            ->value('background_gradient_end'))->toBe($newWorking);

    $link = PublicationCheckpointEvent::query()->where('audit_event_id', $event->getKey())->firstOrFail();
    expect((int) $link->getAttribute('publication_checkpoint_id'))->toBe((int) $checkpoint->getKey());

    $this->get('/')
        ->assertOk()
        ->assertSee($newWorking, false)
        ->assertDontSee($oldCommitted, false);

    $retry = app(PublicationService::class)->commit($this->actor);
    expect($retry)->toBeNull()
        ->and(PublicationCheckpoint::query()->count())->toBe($initialCheckpointCount + 1);

});

it('keeps Commit truth exact for a Working mutation and a net-zero revert', function (): void {
    publicationWorkflowSetGradientBaseline();

    expect(app(PublicationService::class)->hasPendingChanges())->toBeFalse();

    app(AdminSettingsService::class)->updatePublicContent(PublicContentSetting::general(), [
        'background_gradient_end' => '#0F19FA',
    ]);

    expect(app(PublicationService::class)->hasPendingChanges())->toBeTrue();

    app(AdminSettingsService::class)->updatePublicContent(PublicContentSetting::general(), [
        'background_gradient_end' => '#C9C3C3',
    ]);

    expect(app(PublicationService::class)->hasPendingChanges())->toBeFalse();
});

it('commits current Pending state in one component action and repeated clicks stay idempotent', function (): void {
    publicationWorkflowSetGradientBaseline();

    app(AdminSettingsService::class)->updatePublicContent(PublicContentSetting::general(), [
        'background_gradient_end' => '#0F19FA',
    ]);

    $initialCheckpointCount = PublicationCheckpoint::query()->count();
    $initialNotificationCount = AdminNotification::query()
        ->where('user_id', $this->actor->getKey())
        ->count();

    $control = Livewire::test(PublicationStateControl::class)
        ->call('commitPublication')
        ->assertDispatched('admin-header-notification');

    expect(AdminNotification::query()->where('user_id', $this->actor->getKey())->count())
        ->toBe($initialNotificationCount + 1)
        ->and(PublicationCheckpoint::query()->count())->toBe($initialCheckpointCount + 1)
        ->and(app(PublicationService::class)->hasPendingChanges())->toBeFalse()
        ->and((string) DB::table('committed.public_content_settings')
            ->where('scope', PublicContentSetting::SCOPE_GENERAL)
            ->value('background_gradient_end'))->toBe('#0F19FA');

    $notificationCountAfterCommit = AdminNotification::query()
        ->where('user_id', $this->actor->getKey())
        ->count();
    $control->call('commitPublication');

    expect(PublicationCheckpoint::query()->count())->toBe($initialCheckpointCount + 1)
        ->and(AdminNotification::query()->where('user_id', $this->actor->getKey())->count())
        ->toBe($notificationCountAfterCommit);
});

it('promotes a complete committed row snapshot including timestamps when a real edit is published', function (): void {
    publicationWorkflowSetGradientBaseline();

    $scope = PublicContentSetting::SCOPE_GENERAL;
    $beforeCommittedTimestamp = DB::table('committed.public_content_settings')
        ->where('scope', $scope)->value('updated_at');

    // Framework-only timestamps do not create Pending changes. They must
    // nevertheless be copied with the full row after a real editorial change.
    $changedTimestamp = '2027-01-03 14:15:16+00';
    DB::table('public.public_content_settings')->where('scope', $scope)
        ->update(['updated_at' => $changedTimestamp]);

    expect(app(PublicationService::class)->hasPendingChanges())->toBeFalse();

    DB::table('public.public_content_settings')->where('scope', $scope)
        ->update(['legal_disclaimer' => 'Exact committed snapshot after a real edit']);

    $service = app(PublicationService::class);
    expect($service->hasPendingChanges())->toBeTrue();

    $checkpoint = $service->commit($this->actor, 'Exact row copy');
    expect($checkpoint)->toBeInstanceOf(PublicationCheckpoint::class)
        ->and($service->hasPendingChanges())->toBeFalse();

    // A semantic diff is not enough: the complete snapshot (including
    // framework timestamps and newly added publication tables) must match.
    foreach (PublicationSnapshot::TABLES as $table) {
        $difference = DB::selectOne(
            "SELECT COUNT(*) AS mismatches
             FROM public.{$table} AS working
             FULL OUTER JOIN committed.{$table} AS committed USING (id)
             WHERE to_jsonb(working) IS DISTINCT FROM to_jsonb(committed)",
        );

        expect((int) $difference->mismatches)->toBe(0, "Committed {$table} must match Working row for row.");
    }

    $workingTimestamp = DB::table('public.public_content_settings')
        ->where('scope', $scope)->value('updated_at');
    $committedTimestamp = DB::table('committed.public_content_settings')
        ->where('scope', $scope)->value('updated_at');
    expect((string) $workingTimestamp)->toBe((string) $committedTimestamp)
        ->and((string) $committedTimestamp)->not->toBe((string) $beforeCommittedTimestamp)
        ->and(app(PublicationVersionService::class)->isRestorable($checkpoint))->toBeTrue();
});

it('persists redirect insert edit and delete as one immutable publication snapshot', function (): void {
    publicationWorkflowSetGradientBaseline();

    $firstId = (int) DB::table('redirects')->insertGetId([
        'source_path' => '/publication-change-first',
        'target_path' => '/publication-original',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $removedId = (int) DB::table('redirects')->insertGetId([
        'source_path' => '/publication-change-removed',
        'target_path' => '/publication-removed-target',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $publication = app(PublicationService::class);
    $baseline = $publication->commit($this->actor, 'Redirect baseline');
    expect($baseline)->toBeInstanceOf(PublicationCheckpoint::class);
    $baselineHash = (string) $baseline->snapshot_hash;
    $originalHistory = DB::table('publication_version_rows')
        ->where('publication_checkpoint_id', $baseline->getKey())
        ->where('table_name', 'redirects')
        ->orderBy('row_key')->pluck('payload', 'row_key')->all();

    DB::table('redirects')->where('id', $firstId)
        ->update(['target_path' => '/publication-edited']);
    DB::table('redirects')->where('id', $removedId)->delete();
    $addedId = (int) DB::table('redirects')->insertGetId([
        'source_path' => '/publication-change-added',
        'target_path' => '/publication-added-target',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $details = collect($publication->pendingDetails()['rows'])
        ->where('table', 'redirects')->pluck('change', 'row_key')->all();
    expect($details[(string) $firstId] ?? null)->toBe('changed')
        ->and($details[(string) $removedId] ?? null)->toBe('removed')
        ->and($details[(string) $addedId] ?? null)->toBe('added');

    $checkpoint = $publication->commit($this->actor, 'Mixed redirect mutation');
    expect($checkpoint)->toBeInstanceOf(PublicationCheckpoint::class)
        ->and($publication->hasPendingChanges())->toBeFalse()
        ->and(DB::table('committed.redirects')->where('id', $firstId)->value('target_path'))->toBe('/publication-edited')
        ->and(DB::table('committed.redirects')->where('id', $removedId)->exists())->toBeFalse()
        ->and(DB::table('committed.redirects')->where('id', $addedId)->value('target_path'))->toBe('/publication-added-target')
        ->and($baseline->fresh()->snapshot_hash)->toBe($baselineHash)
        ->and(DB::table('publication_version_rows')
            ->where('publication_checkpoint_id', $baseline->getKey())
            ->where('table_name', 'redirects')
            ->orderBy('row_key')->pluck('payload', 'row_key')->all())->toBe($originalHistory);

    // Repeating Commit without a new change cannot append a false checkpoint.
    $count = PublicationCheckpoint::query()->count();
    expect($publication->commit($this->actor))->toBeNull()
        ->and(PublicationCheckpoint::query()->count())->toBe($count);
});

it('rolls back an interrupted incremental Commit without changing LIVE or the staged edits', function (): void {
    publicationWorkflowSetGradientBaseline();

    $oldId = (int) DB::table('redirects')->insertGetId([
        'source_path' => '/publication-rollback-old',
        'target_path' => '/publication-rollback-before',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $publication = app(PublicationService::class);
    $live = $publication->commit($this->actor, 'Rollback baseline');
    expect($live)->toBeInstanceOf(PublicationCheckpoint::class);

    $committedBefore = DB::table('committed.redirects')->orderBy('id')->get()->toArray();
    $checkpointCount = PublicationCheckpoint::query()->count();
    $linkCount = PublicationCheckpointEvent::query()->count();

    DB::table('redirects')->where('id', $oldId)
        ->update(['target_path' => '/publication-rollback-after']);
    $newId = (int) DB::table('redirects')->insertGetId([
        'source_path' => '/publication-rollback-blocked',
        'target_path' => '/publication-rollback-added',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    // Force a failure in Committed only, after the delete phase has run.
    // Constraint changes belong to this isolated test transaction, not the app.
    DB::statement("ALTER TABLE committed.redirects ADD CONSTRAINT publication_copy_probe
        CHECK (source_path <> '/publication-rollback-blocked')");
    try {
        expect(fn () => $publication->commit($this->actor, 'Rejected mid-copy'))
            ->toThrow(QueryException::class);
    } finally {
        DB::statement('ALTER TABLE committed.redirects DROP CONSTRAINT publication_copy_probe');
    }

    expect(DB::table('committed.redirects')->orderBy('id')->get()->toArray())->toEqual($committedBefore)
        ->and(DB::table('redirects')->where('id', $oldId)->value('target_path'))->toBe('/publication-rollback-after')
        ->and(DB::table('redirects')->where('id', $newId)->exists())->toBeTrue()
        ->and(PublicationCheckpoint::query()->count())->toBe($checkpointCount)
        ->and(PublicationCheckpointEvent::query()->count())->toBe($linkCount)
        ->and((int) app(PublicationVersionService::class)
            ->currentLiveCheckpoint()?->getKey())->toBe((int) $live->getKey())
        ->and($publication->hasPendingChanges())->toBeTrue();
});

it('publishes Blog reorder and unpublish together without exposing Working changes early', function (): void {
    publicationWorkflowUseRenderableHome();
    $sections = app(SiteSectionEditorialService::class);
    $section = $sections->createJournal('Publication order journal', 'publication-order-journal', JournalTemplate::Blog->value);
    $sections->updatePlacement($section, 'published', null);
    $editor = app(BlogEditorialService::class);
    $posts = [];
    foreach (['First authored entry', 'Second authored entry', 'Withdrawn authored entry'] as $title) {
        $posts[] = $editor->publish($editor->createDraft([
            'site_section_id' => $section->id,
            'title' => $title,
            'body' => 'Publication ordering fixture.',
        ]));
    }
    [$first, $second, $withdrawn] = $posts;
    $publication = app(PublicationService::class);
    expect($publication->commit($this->actor, 'Publish baseline order'))->not->toBeNull();

    $index = route('site.section', ['section' => $section->slug]);
    $preview = route('preview.site.section', ['section' => $section->slug]);
    $detail = route('journal.show', ['section' => $section->slug, 'slug' => $withdrawn->id]);
    $before = [$withdrawn->title, $second->title, $first->title];
    $after = [$first->title, $second->title];

    Auth::guard('web')->logout();
    $this->get($index)->assertOk()->assertSeeInOrder($before);
    $this->get($detail)->assertOk()->assertSee($withdrawn->title);

    $this->actingAs($this->actor, 'web');
    expect($editor->move($first->fresh(), 'up'))->toBeTrue();
    $editor->unpublish($withdrawn->fresh());
    expect($publication->hasPendingChanges())->toBeTrue();
    $this->get($preview)->assertOk()->assertSeeInOrder($after)->assertDontSee($withdrawn->title);

    Auth::guard('web')->logout();
    $this->get($index)->assertOk()->assertSeeInOrder($before);
    $this->get($detail)->assertOk()->assertSee($withdrawn->title);

    $this->actingAs($this->actor, 'web');
    expect($publication->commit($this->actor, 'Publish reordered visible entries'))->not->toBeNull()
        ->and($publication->hasPendingChanges())->toBeFalse();

    Auth::guard('web')->logout();
    $this->get($index)->assertOk()->assertSeeInOrder($after)->assertDontSee($withdrawn->title);
    $this->get($detail)->assertNotFound();
});
