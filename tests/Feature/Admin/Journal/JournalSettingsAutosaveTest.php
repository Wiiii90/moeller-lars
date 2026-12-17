<?php

use App\Domain\Admin\AdminActivityNotificationContext;
use App\Domain\Admin\AdminAuditService;
use App\Domain\Content\BlogEditorialService;
use App\Domain\Content\ExhibitionEditorialService;
use App\Domain\Content\JournalSettingsService;
use App\Domain\Content\JournalTemplate;
use App\Domain\Content\SiteSectionEditorialService;
use App\Domain\Content\SiteSectionPathPolicy;
use App\Filament\Pages\JournalWorkspace;
use App\Filament\Pages\SitePages;
use App\Filament\Support\RichTextEditorPlugin;
use App\Models\AdminNotification;
use App\Models\AuditEvent;
use App\Models\BlogPost;
use App\Models\Exhibition;
use App\Models\JournalSetting;
use App\Models\Redirect;
use App\Models\SiteSection;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Forms\Components\RichEditor\RichContentRenderer;
use Livewire\Livewire;

function journalSettingsFixture(string $template = 'blog'): SiteSection
{
    $thisActor = User::factory()->admin()->create();
    auth('web')->login($thisActor);
    Filament::setCurrentPanel('admin');
    Filament::bootCurrentPanel();

    return app(SiteSectionEditorialService::class)->createJournal('Journal before', 'journal-before', $template);
}

it('refreshes combined Journal title and presentation defaults with complete audit and single feedback', function (string $template): void {
    $section = journalSettingsFixture($template);
    JournalSetting::forSection($section)->update(['default_settings_enabled' => false, 'default_image_viewer_enabled' => false]);
    app(AdminActivityNotificationContext::class)->discard();
    $before = AuditEvent::query()->count();
    $editor = Livewire::test(JournalWorkspace::class, ['section' => $section->id])->mountAction('journalSettings')
        ->fillForm(['title' => 'Journal after', 'default_settings_enabled' => true, 'default_image_viewer_enabled' => true])
        ->callMountedAction()->assertHasNoFormErrors()->assertSee('Journal after');
    expect($section->fresh()->title)->toBe('Journal after')->and($section->fresh()->slug)->toBe('journal-before')
        ->and(JournalSetting::forSection($section)->default_settings_enabled)->toBeTrue()
        ->and(JournalSetting::forSection($section)->default_image_viewer_enabled)->toBeTrue()
        ->and(AuditEvent::query()->count())->toBe($before + 2)->and(AdminNotification::query()->count())->toBe(1)
        ->and(collect($editor->effects['dispatches'] ?? [])->where('name', 'admin-header-notification')->count())->toBe(1);
    $editor->callMountedAction()->assertNotDispatched('admin-header-notification');
    expect(AuditEvent::query()->count())->toBe($before + 2)->and(AdminNotification::query()->count())->toBe(1);
})->with(['blog', 'exhibitions']);

it('keeps duplicate Journal slugs on the mounted Pages editor and permits correction after rollback', function (): void {
    $section = journalSettingsFixture();
    app(SiteSectionEditorialService::class)->createCustomPage('Reserved', 'journal-reserved');
    $before = AuditEvent::query()->count();
    $editor = Livewire::test(SitePages::class)->mountAction('editPage', ['section' => $section->id])
        ->fillForm(['name' => 'Rejected name', 'slug' => 'journal-reserved'])->callMountedAction()
        ->assertHasFormErrors(['slug'])->assertNotDispatched('admin-header-notification');
    expect($section->fresh()->title)->toBe('Journal before')->and(AuditEvent::query()->count())->toBe($before)
        ->and(AdminNotification::query()->count())->toBe(0);
    $editor->set('mountedActions.0.data.slug', 'journal-corrected')->callMountedAction()->assertHasNoFormErrors();
    expect($section->fresh()->title)->toBe('Rejected name')->and($section->fresh()->slug)->toBe('journal-corrected');
});

it('rejects stale Journal settings instead of replacing a concurrent identity change', function (): void {
    $section = journalSettingsFixture();
    $editor = Livewire::test(JournalWorkspace::class, ['section' => $section->id])->mountAction('journalSettings');
    app(JournalSettingsService::class)->update($section, [
        'template' => 'blog', 'title' => 'Concurrent journal', 'navigation_label' => 'Concurrent journal', 'slug' => 'concurrent-journal',
    ]);
    app(AdminActivityNotificationContext::class)->discard();
    $before = AuditEvent::query()->count();
    $editor->set('mountedActions.0.data.title', 'Stale name')->callMountedAction()
        ->assertHasFormErrors(['title'])->assertNotDispatched('admin-header-notification');
    expect($section->fresh()->title)->toBe('Concurrent journal')->and($section->fresh()->slug)->toBe('concurrent-journal')
        ->and(AuditEvent::query()->count())->toBe($before)->and(AdminNotification::query()->count())->toBe(0);
});

it('switches populated Journal templates while retaining entries and notifying once', function (string $template): void {
    $section = journalSettingsFixture($template);
    $model = $template === 'blog' ? new BlogPost : new Exhibition;
    $entry = $model->newQuery()->create([
        'site_section_id' => $section->id, 'title' => 'Existing entry', 'state' => 'draft',
        ...($template === 'blog' ? ['position' => 1] : []),
    ]);
    $before = AuditEvent::query()->count();
    $entryBefore = $entry->fresh()->attributesToArray();
    $target = $template === 'blog' ? 'exhibitions' : 'blog';
    $editor = Livewire::test(SitePages::class)
        ->call('changeJournalTemplate', $section->id, $target)
        ->assertHasNoErrors()->assertDispatched('admin-header-notification');
    expect($section->fresh()->template)->toBe($target)->and($section->fresh()->title)->toBe('Journal before')
        ->and($entry->fresh()->attributesToArray())->toBe($entryBefore)
        ->and(AuditEvent::query()->count())->toBe($before + 1)
        ->and(AdminNotification::query()->count())->toBe(1)
        ->and(collect($editor->effects['dispatches'] ?? [])->where('name', 'admin-header-notification')->count())->toBe(1);
    $editor->call('changeJournalTemplate', $section->id, $target)->assertNotDispatched('admin-header-notification');
    expect(AuditEvent::query()->count())->toBe($before + 1)
        ->and(AdminNotification::query()->count())->toBe(1);
})->with(['blog', 'exhibitions']);
it('rolls back combined Journal identity and display changes if the later audit fails', function (): void {
    $section = journalSettingsFixture();
    JournalSetting::forSection($section)->update(['default_settings_enabled' => false]);
    $before = AuditEvent::query()->count();
    $realAudit = app(AdminAuditService::class);
    $calls = 0;
    $audit = Mockery::mock($realAudit);
    $audit->shouldReceive('record')->twice()->andReturnUsing(function (...$parameters) use (&$calls, $realAudit) {
        if (++$calls === 2) {
            throw new RuntimeException('Audit unavailable');
        }

        return $realAudit->record(...$parameters);
    });
    app()->instance(AdminAuditService::class, $audit);
    expect(fn () => Livewire::test(JournalWorkspace::class, ['section' => $section->id])->mountAction('journalSettings')
        ->fillForm(['default_settings_enabled' => true, 'title' => 'Rejected identity'])->callMountedAction())
        ->toThrow(RuntimeException::class, 'Audit unavailable');
    expect($section->fresh()->template)->toBe('blog')->and($section->fresh()->title)->toBe('Journal before')
        ->and(JournalSetting::forSection($section)->default_settings_enabled)->toBeFalse()
        ->and(AuditEvent::query()->count())->toBe($before)->and(AdminNotification::query()->count())->toBe(0);
});

it('persists Blog edits in the actual mounted editor refreshes its row and repeats silently', function (): void {
    $section = journalSettingsFixture();
    $post = BlogPost::query()->create(['site_section_id' => $section->id, 'title' => 'Original Blog title', 'slug' => 'blog-editor', 'body' => 'Original body', 'position' => 1, 'state' => 'draft']);
    app(AdminActivityNotificationContext::class)->discard();
    $before = AuditEvent::query()->count();
    $formatted = '<p data-artist-line-spacing="1.0"><span class="color" data-color="#123456">Studio entry</span></p>'
        .'<table><tbody><tr><th>Medium</th></tr><tr><td>Oil</td></tr></tbody></table>';
    $editor = Livewire::test(JournalWorkspace::class, ['section' => $section->id])->mountAction('editPost', ['post' => $post->id])
        ->set('mountedActions.0.data.title', 'Current Blog title')
        ->set('mountedActions.0.data.body', $formatted)
        ->callMountedAction()->assertHasNoFormErrors()->assertSee('Current Blog title');
    expect($post->fresh()->title)->toBe('Current Blog title')->and($post->fresh()->body)->toContain('data-artist-line-spacing="1.0"', 'data-color="#123456"', 'Studio entry', '<td>Oil</td>')
        ->and(AuditEvent::query()->count())->toBe($before + 1)
        ->and(AdminNotification::query()->count())->toBe(1)
        ->and(collect($editor->effects['dispatches'] ?? [])->where('name', 'admin-header-notification')->count())->toBe(1);
    $editor->callMountedAction()->assertHasNoFormErrors()->assertNotDispatched('admin-header-notification');
    expect(AuditEvent::query()->count())->toBe($before + 1)->and(AdminNotification::query()->count())->toBe(1);
    $reopened = Livewire::test(JournalWorkspace::class, ['section' => $section->id])
        ->mountAction('editPost', ['post' => $post->id]);
    $rendered = RichContentRenderer::make(
        $reopened->get('mountedActions.0.data.body'),
    )->plugins([RichTextEditorPlugin::make()])->toHtml();
    expect($rendered)->toContain('data-artist-line-spacing="1.0"', 'data-color="#123456"', 'Studio entry', '<td>Oil</td>');
});

it('keeps concurrent Blog content when a stale mounted editor attempts to save', function (): void {
    $section = journalSettingsFixture();
    $post = BlogPost::query()->create(['site_section_id' => $section->id, 'title' => 'Original Blog title', 'slug' => 'stale-blog-editor', 'body' => 'Original body', 'position' => 1, 'state' => 'draft']);
    $editor = Livewire::test(JournalWorkspace::class, ['section' => $section->id])->mountAction('editPost', ['post' => $post->id]);
    app(BlogEditorialService::class)->update($post, [
        'site_section_id' => $section->id, 'title' => 'Concurrent Blog title', 'slug' => $post->slug,
        'body' => 'Concurrent body', 'state' => $post->state, 'position' => $post->position,
    ]);
    app(AdminActivityNotificationContext::class)->discard();
    $before = AuditEvent::query()->count();
    $editor->set('mountedActions.0.data.title', 'Stale Blog title')->callMountedAction()->assertHasFormErrors(['title']);
    expect($post->fresh()->title)->toBe('Concurrent Blog title')->and($post->fresh()->body)->toBe('Concurrent body')
        ->and(AuditEvent::query()->count())->toBe($before)
        ->and(collect($editor->effects['dispatches'] ?? [])->where('name', 'admin-header-notification')->where('params.notification.status', 'success')->count())->toBe(0);
});

it('uses canonical Journal URL redirects and synchronizes only uncustomized listing titles', function (): void {
    $this->actingAs(User::factory()->admin()->create(), 'web');

    $section = app(SiteSectionEditorialService::class)->createJournal(
        'Initial Journal', 'journal-start', JournalTemplate::Blog->value,
    );
    $editor = app(JournalSettingsService::class);
    $editor->update($section, [
        'template' => JournalTemplate::Blog->value,
        'title' => 'Renamed Journal',
        'navigation_label' => '',
        'slug' => 'journal-renamed',
    ]);

    expect($section->fresh()->getAttribute('navigation_label'))->toBe('Renamed Journal')
        ->and(JournalSetting::forSection($section)->getAttribute('listing_title'))->toBe('Renamed Journal')
        ->and(Redirect::query()->where('source_path', '/journal-start')
            ->where('target_path', '/journal-renamed')
            ->where('reason', SiteSectionPathPolicy::CUSTOM_PAGE_SLUG_REDIRECT_REASON)
            ->where('status_code', 301)->where('enabled', true)->exists())->toBeTrue();

    JournalSetting::forSection($section)->update(['listing_title' => 'Curated Journal heading']);
    $editor->update($section->fresh(), [
        'template' => JournalTemplate::Blog->value,
        'title' => 'Final Journal',
        'navigation_label' => 'Nav short',
        'slug' => 'journal-final',
    ]);

    expect($section->fresh()->getAttribute('navigation_label'))->toBe('Nav short')
        ->and(JournalSetting::forSection($section)->getAttribute('listing_title'))->toBe('Curated Journal heading')
        ->and(Redirect::query()->where('source_path', '/journal-start')
            ->where('target_path', '/journal-final')->exists())->toBeTrue()
        ->and(Redirect::query()->where('source_path', '/journal-renamed')
            ->where('target_path', '/journal-final')->exists())->toBeTrue();
});

it('notifies on a real Journal Settings edit but not on an unchanged native autosave', function (): void {
    $this->actingAs(User::factory()->admin()->create(), 'web');
    Filament::setCurrentPanel('admin');
    Filament::bootCurrentPanel();

    $section = app(SiteSectionEditorialService::class)->createJournal(
        'Journal feedback', 'journal-feedback', JournalTemplate::Blog->value,
    );
    $component = Livewire::test(JournalWorkspace::class, ['section' => $section->getKey()])
        ->mountAction('journalSettings');
    $notifications = AdminNotification::query()->count();

    $component->call('callMountedAction')->assertHasNoFormErrors();
    expect(AdminNotification::query()->count())->toBe($notifications);

    $component->set('mountedActions.0.data.title', 'Updated feedback title')
        ->call('callMountedAction')
        ->assertHasNoFormErrors()
        ->assertActionDataSet(['title' => 'Updated feedback title'])
        ->assertSet('mountedActions.0.name', 'journalSettings')
        ->assertDispatched('admin-header-notification');

    expect($section->fresh()->getAttribute('title'))->toBe('Updated feedback title')
        ->and($section->fresh()->getAttribute('navigation_label'))->toBe('Updated feedback title')
        ->and(AdminNotification::query()->count())->toBe($notifications + 1);

    $component->call('callMountedAction')->assertHasNoFormErrors();
    expect(AdminNotification::query()->count())->toBe($notifications + 1);
});

it('preserves an authored navigation label across consecutive Journal autosaves and reopening', function (): void {
    $section = journalSettingsFixture();
    app(JournalSettingsService::class)->update($section, [
        'title' => 'Journal before', 'navigation_label' => 'Curated menu',
    ]);
    JournalSetting::forSection($section)->update(['default_settings_enabled' => false]);
    app(AdminActivityNotificationContext::class)->discard();
    $before = AuditEvent::query()->count();
    $editor = Livewire::test(JournalWorkspace::class, ['section' => $section->getKey()])
        ->mountAction('journalSettings')
        ->set('mountedActions.0.data.default_settings_enabled', true)
        ->call('callMountedAction')->assertHasNoFormErrors();
    expect(JournalSetting::forSection($section)->default_settings_enabled)->toBeTrue()
        ->and($section->fresh()->navigation_label)->toBe('Curated menu')
        ->and(AdminNotification::query()->count())->toBe(1)
        ->and(collect($editor->effects['dispatches'] ?? [])->where('name', 'admin-header-notification')->count())->toBe(1);
    $editor->set('mountedActions.0.data.title', 'Updated Journal heading')
        ->call('callMountedAction')->assertHasNoFormErrors()
        ->assertActionDataSet(['title' => 'Updated Journal heading', 'default_settings_enabled' => true]);
    expect($section->fresh()->title)->toBe('Updated Journal heading')
        ->and($section->fresh()->navigation_label)->toBe('Curated menu')
        ->and(AuditEvent::query()->count())->toBe($before + 2)
        ->and(AdminNotification::query()->count())->toBe(2)
        ->and(collect($editor->effects['dispatches'] ?? [])->where('name', 'admin-header-notification')->count())->toBe(1);
    $editor->call('callMountedAction')->assertHasNoFormErrors()->assertNotDispatched('admin-header-notification');
    expect(AuditEvent::query()->count())->toBe($before + 2)
        ->and(AdminNotification::query()->count())->toBe(2);
    Livewire::test(JournalWorkspace::class, ['section' => $section->getKey()])
        ->mountAction('journalSettings')
        ->assertActionDataSet(['title' => 'Updated Journal heading', 'default_settings_enabled' => true]);
});

it('mounts Blog Create and Edit with the centralized editorial schema and header Actions', function (): void {
    $this->actingAs(User::factory()->admin()->create(), 'web');
    Filament::setCurrentPanel('admin');
    Filament::bootCurrentPanel();

    $section = app(SiteSectionEditorialService::class)->createJournal(
        'Dialog Blog', 'dialog-blog', JournalTemplate::Blog->value,
    );
    $post = BlogPost::query()->create([
        'site_section_id' => $section->getKey(),
        'title' => 'Existing article',
        'slug' => 'existing-article',
        'body' => 'Existing rich text',
        'state' => 'draft',
        'position' => 0,
    ]);

    Livewire::test(JournalWorkspace::class, ['section' => $section->getKey()])
        ->mountAction('addPost')
        ->assertMountedActionModalSee('Add post');

    Livewire::test(JournalWorkspace::class, ['section' => $section->getKey()])
        ->mountAction('editPost', ['post' => $post->getKey()])
        ->assertMountedActionModalSee('Edit post');
});

it('mounts Exhibition Create and Edit with the centralized editorial schema and header Actions', function (): void {
    $this->actingAs(User::factory()->admin()->create(), 'web');
    Filament::setCurrentPanel('admin');
    Filament::bootCurrentPanel();

    $section = app(SiteSectionEditorialService::class)->createJournal(
        'Dialog Exhibitions', 'dialog-exhibitions', JournalTemplate::Exhibitions->value,
    );
    $entry = app(ExhibitionEditorialService::class)->createDraft([
        'site_section_id' => $section->getKey(),
        'title' => 'Existing exhibition',
    ]);

    Livewire::test(JournalWorkspace::class, ['section' => $section->getKey()])
        ->mountAction('addExhibition')
        ->assertMountedActionModalSee('Add exhibition');

    Livewire::test(JournalWorkspace::class, ['section' => $section->getKey()])
        ->mountAction('editExhibition', ['exhibition' => $entry->getKey()])
        ->assertMountedActionModalSee('Edit exhibition');
});

it('shares Blog cover settings between the Selected editor and mounted Edit dialog', function (): void {
    $section = journalSettingsFixture();
    $post = app(BlogEditorialService::class)->createDraft([
        'site_section_id' => $section->id,
        'title' => 'Cover settings entry',
        'body' => '<p>Reading text</p>',
    ]);
    $editor = Livewire::test(JournalWorkspace::class, ['section' => $section->id])
        ->assertSet('newJournalFormData.cover_alignment', 'left')
        ->assertSet('newJournalFormData.cover_scale_percent', 100)
        ->set('selectedPostIds', [$post->id])
        ->call('showJournalStagePanel', 'selected')
        ->assertSet('selectedJournalFormData.cover_alignment', 'left')
        ->set('selectedJournalFormData.cover_alignment', 'float-right')
        ->set('selectedJournalFormData.cover_scale_percent', 75);
    expect($post->fresh()->coverAlignment())->toBe('left');
    $editor->call('submitSelectedJournalEdit')->assertHasNoErrors();
    expect($post->fresh()->coverAlignment())->toBe('float-right')
        ->and($post->fresh()->coverScalePercent())->toBe(75);

    Livewire::test(JournalWorkspace::class, ['section' => $section->id])
        ->mountAction('editPost', ['post' => $post->id])
        ->assertSet('mountedActions.0.data.cover_alignment', 'float-right')
        ->assertSet('mountedActions.0.data.cover_scale_percent', 75)
        ->set('mountedActions.0.data.cover_alignment', 'center')
        ->set('mountedActions.0.data.cover_scale_percent', 150)
        ->callMountedAction()->assertHasNoFormErrors();
    expect($post->fresh()->coverAlignment())->toBe('center')
        ->and($post->fresh()->coverScalePercent())->toBe(150);
});

it('exposes Blog media overrides only in Edit and preserves defaults through Stage submissions', function (): void {
    $section = journalSettingsFixture();
    JournalSetting::forSection($section)->update([
        'default_settings_enabled' => true,
        'default_image_viewer_enabled' => true,
        'default_video_controls_enabled' => false,
    ]);
    $service = app(BlogEditorialService::class);
    $first = $service->createDraft([
        'site_section_id' => $section->id, 'title' => 'Viewer first', 'image_viewer_enabled' => false,
    ]);
    $second = $service->createDraft([
        'site_section_id' => $section->id, 'title' => 'Viewer second',
    ]);
    expect($first->shouldEnableImageViewer())->toBeFalse()
        ->and($first->shouldShowVideoPlaybackControls())->toBeFalse()
        ->and($second->shouldEnableImageViewer())->toBeTrue()
        ->and($second->overridesDefaults())->toBeFalse();

    $editor = Livewire::test(JournalWorkspace::class, ['section' => $section->id])
        ->set('newJournalFormData.title', 'Viewer new')
        ->call('submitNewJournalEntry')->assertHasNoErrors();
    $new = BlogPost::query()->where('site_section_id', $section->id)->where('title', 'Viewer new')->sole();
    expect($new->image_viewer_enabled)->toBeNull()->and($new->video_controls_enabled)->toBeNull()
        ->and($new->shouldEnableImageViewer())->toBeTrue();

    $editor->set('selectedPostIds', [$first->id])
        ->call('showJournalStagePanel', 'selected')
        ->set('selectedJournalFormData.title', 'Renamed Viewer first')
        ->call('submitSelectedJournalEdit')->assertHasNoErrors();
    expect($first->fresh()->image_viewer_enabled)->toBeFalse()
        ->and($first->fresh()->video_controls_enabled)->toBeNull();

    Livewire::test(JournalWorkspace::class, ['section' => $section->id])
        ->mountAction('editPost', ['post' => $first->id])
        ->assertSet('mountedActions.0.data.override_defaults_enabled', true)
        ->assertSet('mountedActions.0.data.image_viewer_enabled', false)
        ->assertSet('mountedActions.0.data.video_controls_enabled', false)
        ->set('mountedActions.0.data.title', 'Legacy preference retained')
        ->callMountedAction()->assertHasNoFormErrors();
    expect($first->fresh()->video_controls_enabled)->toBeNull();

    Livewire::test(JournalWorkspace::class, ['section' => $section->id])
        ->mountAction('editPost', ['post' => $second->id])
        ->assertSet('mountedActions.0.data.override_defaults_enabled', false)
        ->set('mountedActions.0.data.override_defaults_enabled', true)
        ->set('mountedActions.0.data.image_viewer_enabled', false)
        ->set('mountedActions.0.data.video_controls_enabled', true)
        ->callMountedAction()->assertHasNoFormErrors();
    expect($second->fresh()->image_viewer_enabled)->toBeFalse()
        ->and($second->fresh()->video_controls_enabled)->toBeTrue();

    Livewire::test(JournalWorkspace::class, ['section' => $section->id])
        ->mountAction('editPost', ['post' => $second->id])
        ->set('mountedActions.0.data.override_defaults_enabled', false)
        ->callMountedAction()->assertHasNoFormErrors();
    expect($second->fresh()->image_viewer_enabled)->toBeNull()
        ->and($second->fresh()->video_controls_enabled)->toBeNull()
        ->and($second->fresh()->shouldEnableImageViewer())->toBeTrue()
        ->and($second->fresh()->shouldShowVideoPlaybackControls())->toBeFalse()
        ->and($first->fresh()->image_viewer_enabled)->toBeFalse();
});

it('schedules Blog posts from New, Selected and Edit without a separate Schedule action', function (): void {
    $section = journalSettingsFixture();
    app(\App\Domain\Admin\AdminAutoPublishPreferences::class)->update('journal', true);
    $first = now()->addDays(3)->startOfMinute();
    $second = $first->copy()->addDay();
    $local = static fn ($date): string => $date->copy()->setTimezone(\App\Domain\Content\RegionalFormats::adminTimeZone())->format('Y-m-d H:i:s');
    $editor = Livewire::test(JournalWorkspace::class, ['section' => $section->id])
        ->set('newJournalFormData.title', 'Planned article')
        ->set('newJournalFormData.schedule_enabled', true)
        ->set('newJournalFormData.publication_schedule', $local($first))
        ->call('submitNewJournalEntry')->assertHasNoErrors();
    $post = BlogPost::query()->where('site_section_id', $section->id)->where('title', 'Planned article')->sole();
    expect($post->state)->toBe('scheduled')->and($post->scheduled_at->equalTo($first))->toBeTrue();

    $editor->set('selectedPostIds', [$post->id])
        ->call('showJournalStagePanel', 'selected')
        ->set('selectedJournalFormData.publication_schedule', $local($second));
    expect($post->fresh()->scheduled_at->equalTo($first))->toBeTrue();
    $editor->call('submitSelectedJournalEdit')->assertHasNoErrors();
    expect($post->fresh()->scheduled_at->equalTo($second))->toBeTrue();

    $dialog = Livewire::test(JournalWorkspace::class, ['section' => $section->id])
        ->mountAction('editPost', ['post' => $post->id]);
    $audits = AuditEvent::query()->count();
    $dialog->callMountedAction()->assertHasNoFormErrors();
    expect(AuditEvent::query()->count())->toBe($audits);
    $dialog->set('mountedActions.0.data.schedule_enabled', false)
        ->callMountedAction()->assertHasNoFormErrors();
    expect($post->fresh()->state)->toBe('draft')->and($post->fresh()->scheduled_at)->toBeNull();

    $editor->call('showJournalStagePanel', 'new')
        ->set('newJournalFormData.title', 'Immediate article')
        ->call('submitNewJournalEntry')->assertHasNoErrors();
    expect(BlogPost::query()->where('site_section_id', $section->id)->where('title', 'Immediate article')->sole()->state)->toBe('published');
});

it('retains the saved Journal editor when Delete is cancelled and removes it only after confirmation', function (string $template): void {
    $section = journalSettingsFixture($template);
    $blog = $template === 'blog';
    $service = $blog ? app(BlogEditorialService::class) : app(ExhibitionEditorialService::class);
    $kind = $blog ? 'post' : 'exhibition';
    $edit = 'edit'.ucfirst($kind);
    $delete = 'dialogDelete'.ucfirst($kind);
    $target = $service->createDraft(['site_section_id' => $section->id, 'title' => 'Delete target']);
    $survivor = $service->createDraft([
        'site_section_id' => $section->id, 'title' => 'Protected entry',
        ...($blog ? [] : ['starts_on' => '2027-07']),
    ]);
    $survivor = $blog ? app(BlogEditorialService::class)->publish($survivor)
        : app(ExhibitionEditorialService::class)->publish($survivor);
    $dialog = Livewire::test(JournalWorkspace::class, ['section' => $section->id])
        ->mountAction($edit, [$kind => $target->id])
        ->set('mountedActions.0.data.title', 'Saved before Delete')
        ->callMountedAction()->assertHasNoFormErrors();
    $dialog->mountAction($delete)
        ->assertHasNoErrors()
        ->assertSet('mountedActions.0.name', $edit)
        ->assertSet('mountedActions.1.name', $delete);
    expect($target->fresh()->title)->toBe('Saved before Delete');
    $dialog->call('unmountAction', false)
        ->assertSet('mountedActions.0.name', $edit)
        ->assertSet('mountedActions.0.data.title', 'Saved before Delete');
    expect($target->fresh()->title)->toBe('Saved before Delete');
    $dialog->mountAction($delete)
        ->assertSet('mountedActions.1.name', $delete)
        ->callMountedAction()->assertHasNoErrors()
        ->assertSet('mountedActions', []);
    expect($target->fresh())->toBeNull()->and($survivor->fresh())->not->toBeNull();
    $dialog->mountAction($edit, [$kind => $survivor->id]);
    expect($dialog->instance()->getMountedAction()->getModalAction($delete)->isDisabled())->toBeTrue();
})->with(['blog', 'exhibitions']);

it('shares personal Journal convenience settings between templates, not the Stage, and keeps media when deletion bypass is enabled', function (string $template): void {
    $section = journalSettingsFixture($template);
    $actor = auth('web')->user();
    $blog = $template === 'blog';
    $kind = $blog ? 'post' : 'exhibition';
    $service = $blog ? app(BlogEditorialService::class) : app(ExhibitionEditorialService::class);
    $asset = \App\Models\MediaAsset::query()->create([
        'storage_key' => 'originals/journal-convenience.jpg',
        'original_filename' => 'journal-convenience.jpg',
        'mime_type' => 'image/jpeg',
        'byte_size' => 16,
        'sha256' => hash('sha256', 'journal-convenience'),
        'state' => 'available',
    ]);
    $target = $service->createDraft(['site_section_id' => $section->id, 'title' => 'Delete one']);
    $other = $service->createDraft(['site_section_id' => $section->id, 'title' => 'Keep one']);
    foreach ([$target, $other] as $entry) {
        $entry->mediaUsages()->create([
            'media_asset_id' => $asset->id, 'role' => 'cover', 'position' => 0,
        ]);
    }

    $settings = Livewire::test(JournalWorkspace::class, ['section' => $section->id])
        ->mountAction('journalSettings')
        ->assertSet('mountedActions.0.data.journal_delete_without_confirmation', false)
        ->assertSet('mountedActions.0.data.journal_auto_publish', false)
        ->set('mountedActions.0.data.journal_delete_without_confirmation', true)
        ->set('mountedActions.0.data.journal_auto_publish', true)
        ->callMountedAction()->assertHasNoFormErrors();
    expect($actor->fresh()->journal_delete_without_confirmation)->toBeTrue()
        ->and($actor->fresh()->admin_auto_publish_preferences['journal'])->toBeTrue()
        ->and($actor->fresh()->pages_delete_without_confirmation)->toBeFalse()
        ->and(array_intersect_key($settings->get('journalStageSettingsData'), array_flip(['journal_delete_without_confirmation', 'journal_auto_publish'])))->toBe([]);

    $dialog = Livewire::test(JournalWorkspace::class, ['section' => $section->id])
        ->mountAction('edit'.ucfirst($kind), [$kind => $target->id])
        ->mountAction('dialogDelete'.ucfirst($kind))->assertHasNoErrors()
        ->assertSet('mountedActions', []);
    expect($target->fresh())->toBeNull()
        ->and($asset->fresh())->not->toBeNull()
        ->and($other->fresh()->mediaUsages()->where('media_asset_id', $asset->id)->exists())->toBeTrue();

    $third = $service->createDraft(['site_section_id' => $section->id, 'title' => 'Delete batch']);
    Livewire::test(JournalWorkspace::class, ['section' => $section->id])
        ->set($blog ? 'selectedPostIds' : 'selectedExhibitionIds', [$other->id, $third->id])
        ->mountAction($blog ? 'deleteSelectedPosts' : 'deleteSelectedExhibitions')->assertHasNoErrors();
    expect($other->fresh())->toBeNull()->and($third->fresh())->toBeNull()->and($asset->fresh())->not->toBeNull();

    $opposite = app(SiteSectionEditorialService::class)->createJournal(
        'Other template', 'other-template', $blog ? 'exhibitions' : 'blog',
    );
    Livewire::test(JournalWorkspace::class, ['section' => $opposite->id])
        ->mountAction('journalSettings')
        ->assertSet('mountedActions.0.data.journal_delete_without_confirmation', true)
        ->assertSet('mountedActions.0.data.journal_auto_publish', true);
    auth('web')->login(User::factory()->admin()->create());
    Livewire::test(JournalWorkspace::class, ['section' => $section->id])
        ->mountAction('journalSettings')
        ->assertSet('mountedActions.0.data.journal_delete_without_confirmation', false)
        ->assertSet('mountedActions.0.data.journal_auto_publish', false);
})->with(['blog', 'exhibitions']);

it('applies the same automatic publication preference to Journal Stage and Create dialog', function (string $template, bool $enabled): void {
    $section = journalSettingsFixture($template);
    app(\App\Domain\Admin\AdminAutoPublishPreferences::class)->update('journal', $enabled);
    $blog = $template === 'blog';
    $model = $blog ? BlogPost::class : Exhibition::class;
    $stage = Livewire::test(JournalWorkspace::class, ['section' => $section->id])
        ->set('newJournalFormData.title', 'Stage entry');
    if (! $blog) {
        $stage->set('newJournalFormData.starts_on', '2027-07');
    }
    $stage->call('submitNewJournalEntry')->assertHasNoErrors();
    $modal = Livewire::test(JournalWorkspace::class, ['section' => $section->id])
        ->mountAction($blog ? 'addPost' : 'addExhibition')
        ->set('mountedActions.0.data.title', 'Dialog entry');
    if (! $blog) {
        $modal->set('mountedActions.0.data.starts_on', '2027-07');
    }
    $modal->callMountedAction()->assertHasNoFormErrors();
    expect($model::query()->where('site_section_id', $section->id)->pluck('state')->all())
        ->toBe(array_fill(0, 2, $enabled ? 'published' : 'draft'));
})->with(['blog', 'exhibitions'])->with([false, true]);

it('keeps an Exhibition that is not ready for automatic publication as a draft', function (): void {
    $section = journalSettingsFixture('exhibitions');
    app(\App\Domain\Admin\AdminAutoPublishPreferences::class)->update('journal', true);
    Livewire::test(JournalWorkspace::class, ['section' => $section->id])
        ->set('newJournalFormData.title', 'Incomplete exhibition')
        ->call('submitNewJournalEntry')->assertHasNoErrors();
    expect(Exhibition::query()->where('site_section_id', $section->id)->sole()->state)->toBe('draft');
});

it('uses real Blog section switches without discarding content from disabled panels', function (): void {
    $section = journalSettingsFixture();
    $post = app(BlogEditorialService::class)->createDraft([
        'site_section_id' => $section->id,
        'title' => 'Retained content',
        'excerpt' => '<p>Saved excerpt</p>',
        'body' => '<p>Saved body</p>',
    ]);
    $asset = \App\Models\MediaAsset::query()->create([
        'storage_key' => 'originals/blog-panel.mp4',
        'original_filename' => 'blog-panel.mp4',
        'mime_type' => 'video/mp4',
        'alt_text' => 'Saved gallery video',
        'byte_size' => 16,
        'sha256' => hash('sha256', 'blog-panel'),
        'state' => 'available',
    ]);
    $post->mediaUsages()->create(['media_asset_id' => $asset->id, 'role' => 'gallery', 'position' => 1]);
    $dialog = Livewire::test(JournalWorkspace::class, ['section' => $section->id])
        ->mountAction('editPost', ['post' => $post->id])
        ->assertSet('mountedActions.0.data.excerpt_enabled', true)
        ->assertSet('mountedActions.0.data.text_enabled', true)
        ->assertSet('mountedActions.0.data.gallery_enabled', true)
        ->assertDontSee('Leave empty for no schedule');
    foreach (['excerpt_enabled', 'text_enabled', 'gallery_enabled'] as $field) {
        $dialog->set('mountedActions.0.data.'.$field, false)
            ->callMountedAction()->assertHasNoFormErrors();
    }
    $saved = $post->fresh();
    expect($saved->excerpt_enabled)->toBeFalse()
        ->and($saved->text_enabled)->toBeFalse()
        ->and($saved->gallery_enabled)->toBeFalse()
        ->and($saved->excerpt)->toContain('Saved excerpt')
        ->and($saved->body)->toContain('Saved body')
        ->and($saved->mediaUsages()->where('role', 'gallery')->count())->toBe(1);

    $stage = Livewire::test(JournalWorkspace::class, ['section' => $section->id])
        ->set('selectedPostIds', [$post->id])
        ->call('showJournalStagePanel', 'selected')
        ->assertSet('selectedJournalFormData.excerpt_enabled', false)
        ->assertSet('selectedJournalFormData.text_enabled', false)
        ->assertSet('selectedJournalFormData.gallery_enabled', false)
        ->set('selectedJournalFormData.title', 'Renamed hidden sections')
        ->call('submitSelectedJournalEdit')->assertHasNoErrors();
    expect($post->fresh()->body)->toContain('Saved body')
        ->and($post->fresh()->mediaUsages()->where('role', 'gallery')->count())->toBe(1);
    $dialog = Livewire::test(JournalWorkspace::class, ['section' => $section->id])
        ->mountAction('editPost', ['post' => $post->id])
        ->set('mountedActions.0.data.excerpt_enabled', true)
        ->callMountedAction()->assertHasNoFormErrors()
        ->set('mountedActions.0.data.text_enabled', true)
        ->callMountedAction()->assertHasNoFormErrors()
        ->set('mountedActions.0.data.gallery_enabled', true)
        ->callMountedAction()->assertHasNoFormErrors();
    expect($post->fresh()->excerpt_enabled)->toBeTrue()
        ->and($post->fresh()->text_enabled)->toBeTrue()
        ->and($post->fresh()->gallery_enabled)->toBeTrue()
        ->and($post->fresh()->body)->toContain('Saved body');
});

it('allocates default Blog titles for empty New and Add submissions without overwriting authored titles', function (): void {
    $section = journalSettingsFixture();
    $service = app(BlogEditorialService::class);
    $service->createDraft(['site_section_id' => $section->id, 'title' => 'blog 1']);
    $stage = Livewire::test(JournalWorkspace::class, ['section' => $section->id])
        ->call('submitNewJournalEntry')->assertHasNoErrors();
    $first = BlogPost::query()->where('site_section_id', $section->id)->where('title', 'Blog 2')->sole();
    expect($first->state)->toBe('draft');

    Livewire::test(JournalWorkspace::class, ['section' => $section->id])
        ->mountAction('addPost')->callMountedAction()->assertHasNoFormErrors();
    expect(BlogPost::query()->where('site_section_id', $section->id)->where('title', 'Blog 3')->sole()->state)->toBe('draft');

    app(\App\Domain\Admin\AdminAutoPublishPreferences::class)->update('journal', true);
    $stage->call('submitNewJournalEntry')->assertHasNoErrors();
    expect(BlogPost::query()->where('site_section_id', $section->id)->where('title', 'Blog 4')->sole()->state)->toBe('published');
    $stage->set('newJournalFormData.schedule_enabled', true)->call('submitNewJournalEntry');
    expect(BlogPost::query()->where('site_section_id', $section->id)->count())->toBe(4);
});

it('projects Blog timing and actions independently of the stored lifecycle state', function (): void {
    $section = journalSettingsFixture();
    $service = app(BlogEditorialService::class);
    $date = now()->addDay()->startOfMinute();
    $pending = $service->createDraft(['site_section_id' => $section->id, 'title' => 'Upcoming', 'publication_schedule' => $date]);
    $draft = $service->createDraft(['site_section_id' => $section->id, 'title' => 'Unscheduled']);
    $component = Livewire::test(JournalWorkspace::class, ['section' => $section->id]);
    $rows = collect($component->get('posts'))->keyBy('id');
    expect($rows[$pending->id]['timing'])->toBe('scheduled')
        ->and($rows[$pending->id]['state'])->toBe('scheduled')
        ->and($rows[$draft->id]['timing'])->toBe('unscheduled');
    $component->set('statusFilter', 'scheduled')->assertSet('total', 1);
    $this->travelTo($date->copy()->addMinute());
    try {
        $component->set('statusFilter', 'published')->assertSet('total', 1);
        $row = $component->get('posts')[0];
        expect($row['timing'])->toBe('published')->and($row['state'])->toBe('published')
            ->and($row['publication'])->toBe(\App\Domain\Content\RegionalFormats::adminDateTime($date))
            ->and($pending->fresh()->state)->toBe('scheduled');
        $component->call('unpublishPost', $pending->id)->assertHasNoErrors();
        expect($pending->fresh()->state)->toBe('unpublished')
            ->and($pending->fresh()->published_at->equalTo($date))->toBeTrue();
        $row = $component->get('posts')[0];
        expect($row['timing'])->toBe('published')->and($row['state'])->toBe('unpublished');
    } finally {
        $this->travelBack();
    }
});

it('opens a published Journal index and focuses its draft only on explicit editor activity', function (): void {
    $section = journalSettingsFixture();
    $section->forceFill(['state' => 'published'])->save();
    $post = BlogPost::query()->create([
        'site_section_id' => $section->id, 'title' => 'Existing post',
        'body' => 'Public text', 'state' => 'published', 'position' => 1,
        'published_at' => now(),
    ]);
    $editor = Livewire::test(JournalWorkspace::class, ['section' => $section->id]);
    $index = route('preview.site.section', ['section' => $section->slug]);
    $draft = route('preview.journal.staged-entry', ['section' => $section->id, 'token' => $editor->instance()->getId()]);
    expect($editor->instance()->journalStagePreviewUrl())->toBe($index);
    $editor->call('showJournalStagePanel', 'new')->assertDispatched('admin-live-preview-updated', url: $draft, title: 'Interactive Blog editor preview');
    expect($editor->instance()->journalStagePreviewUrl())->toBe($draft);
    $editor->call('togglePostSelection', $post->id);
    expect($editor->instance()->journalStagePreviewUrl())->toBe($draft);
    $editor->call('togglePostSelection', $post->id)->assertDispatched('admin-live-preview-updated', url: $index, title: 'Interactive Journal preview');
    expect($editor->instance()->journalStagePreviewUrl())->toBe($index);
});

it('refreshes ordinary Journal publication mutations without refocusing the New editor', function (): void {
    $section = journalSettingsFixture();
    $section->forceFill(['state' => 'published'])->save();
    $post = BlogPost::query()->create([
        'site_section_id' => $section->id, 'title' => 'Existing post',
        'body' => 'Public text', 'state' => 'published', 'position' => 1,
        'published_at' => now(),
    ]);
    $editor = Livewire::test(JournalWorkspace::class, ['section' => $section->id]);
    $editor->call('showJournalStagePanel', 'new');
    $editor->call('unpublishPost', $post->id)->assertHasNoErrors();
    $events = collect($editor->effects['dispatches'] ?? [])->where('name', 'admin-live-preview-updated')->values();
    expect($events)->toHaveCount(1)
        ->and($events[0]['params'])->toBe([
            'invalidatedUrls' => [route('preview.journal.show', ['section' => $section->slug, 'slug' => $post->id])],
            'replacementUrl' => route('preview.site.section', ['section' => $section->slug]),
        ]);
    $editor->call('publishPost', $post->id)->assertHasNoErrors();
    $events = collect($editor->effects['dispatches'] ?? [])->where('name', 'admin-live-preview-updated')->values();
    expect($events)->toHaveCount(1)->and($events[0]['params'])->toBe([]);
});

it('does not replace the viewed Journal draft when navigating Selected with Auto-focus off', function (): void {
    $section = journalSettingsFixture();
    $section->forceFill(['state' => 'published'])->save();
    $first = BlogPost::query()->create([
        'site_section_id' => $section->id, 'title' => 'First draft',
        'body' => 'First body', 'state' => 'draft', 'position' => 1,
    ]);
    $second = BlogPost::query()->create([
        'site_section_id' => $section->id, 'title' => 'Second draft',
        'body' => 'Second body', 'state' => 'draft', 'position' => 2,
    ]);
    $editor = Livewire::test(JournalWorkspace::class, ['section' => $section->id])
        ->call('togglePostSelection', $first->id);
    $key = 'journal.stage.preview.'.$editor->instance()->getId();
    expect(session()->get($key)['entry_id'])->toBe((int) $first->id);
    $editor->call('toggleJournalPreviewAutoFocus')
        ->call('togglePostSelection', $second->id)
        ->call('navigateSelectedJournalEntry', 1)
        ->assertSet('selectedJournalEntryId', (int) $second->id);
    expect(session()->get($key)['entry_id'])->toBe((int) $first->id);
    $editor->call('toggleJournalPreviewAutoFocus');
    expect(session()->get($key)['entry_id'])->toBe((int) $second->id);
});
