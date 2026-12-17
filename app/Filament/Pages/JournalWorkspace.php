<?php

namespace App\Filament\Pages;

use App\Domain\Admin\AdminAutoPublishPreferences;
use App\Domain\Admin\AdminNotificationActivity;
use App\Domain\Admin\AdminNotifier;
use App\Domain\Analytics\ArtistReportingService;
use App\Domain\Content\BlogEditorialService;
use App\Domain\Content\ExhibitionChronology;
use App\Domain\Content\ExhibitionDate;
use App\Domain\Content\ExhibitionEditorialService;
use App\Domain\Content\JournalEntryMediaService;
use App\Domain\Content\JournalEntryOrderService;
use App\Domain\Content\JournalSettingsService;
use App\Domain\Content\JournalTemplate;
use App\Domain\Content\RegionalFormats;
use App\Domain\Content\RichTextDocument;
use App\Domain\Content\SitePreviewContext;
use App\Domain\Content\SiteSectionType;
use App\Domain\Media\MediaPreviewVariant;
use App\Filament\Pages\Concerns\JournalWorkspaceDirectories;
use App\Filament\Pages\Concerns\JournalWorkspaceStage;
use App\Filament\Support\AdminRowAction;
use App\Filament\Support\Controls\AdminControl;
use App\Filament\Support\Controls\AdminPanelControl;
use App\Filament\Support\Dialogs\AdminDialog;
use App\Filament\Support\Dialogs\AdminDialogSize;
use App\Filament\Support\JournalEntryEditorSchema;
use App\Filament\Support\JournalEntryEditorState;
use App\Filament\Support\PageWorkspaceSettingsDialog;
use App\Filament\Support\VideoPlaybackFields;
use App\Models\BlogPost;
use App\Models\Exhibition;
use App\Models\JournalEntryMedia;
use App\Models\MediaAsset;
use App\Models\MediaVariant;
use App\Models\SiteSection;
use App\Models\User;
use App\Routing\SiteNodeRoute;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Session;
use Throwable;

/**
 * @property-read Schema $journalNewForm
 * @property-read Schema $journalSelectedForm
 * @property-read Schema $journalStageSettingsForm
 */
final class JournalWorkspace extends Page
{
    use JournalWorkspaceDirectories;
    use JournalWorkspaceStage;

    #[Locked]
    public array $journalSettingsOriginal = [];

    /** Journal presentation controls shared by Settings and the Stage. */
    public array $journalStageSettingsData = [];

    #[Locked]
    public array $entryEditorOriginal = [];

    public static function canAccess(): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof User && $user->canAccessPanel(Filament::getCurrentPanel());
    }

    private const PAGE_SIZES = [25, 50, 100];

    private const DEFAULT_PAGE_SIZE = 50;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'pages/journal/{section}';

    protected static ?string $title = 'Journal';

    protected string $view = 'filament.pages.journal-workspace';

    #[Locked]
    public int $sectionId = 0;

    #[Locked]
    public string $template = '';

    public string $journalTitle = 'Journal';

    public ?string $journalPublicUrl = null;

    public ?string $journalPreviewUrl = null;

    public string $journalSlug = '';

    public array $metrics = [];

    public array $posts = [];

    public array $exhibitions = [];

    /** Unsaved inline directory creation fields; never part of Stage drafts. */
    public array $directoryDrafts = [];

    public int $unfilteredEntryCount = 0;

    public string $search = '';

    public string $statusFilter = 'any';

    public string $timingFilter = 'any';

    public array $selectedPostIds = [];

    public array $selectedExhibitionIds = [];

    /** Explicit editor focus may navigate the preview; ordinary mutations refresh in place. */
    public bool $journalPreviewAutoFocus = true;

    public int $page = 1;

    #[Session]
    public int $pageSize = self::DEFAULT_PAGE_SIZE;

    public int $total = 0;

    public int $pages = 1;

    public function mount(int|string $section): void
    {
        $siteSection = SiteSection::query()->whereKey((int) $section)->where('type', SiteSectionType::Journal->value)->firstOrFail();
        $template = $siteSection->journalTemplate();
        abort_unless($template instanceof JournalTemplate, 404);
        $this->sectionId = (int) $siteSection->getKey();
        $this->template = $template->value;
        $this->loadJournalContext($siteSection);
        $this->reloadEntries();
        $this->refreshJournalStageSettings();
        $this->restoreJournalStageEditor();
    }

    public function getTitle(): string
    {
        $title = trim($this->journalTitle);

        return $title !== '' ? $title : __('Journal');
    }

    public function updatedSearch(): void
    {
        $this->refreshFromFirstPage();
    }

    public function updatedStatusFilter(): void
    {
        $allowed = $this->journalTemplate() === JournalTemplate::Blog
            ? ['any', 'unscheduled', 'scheduled', 'published']
            : ['any', 'published', 'unpublished'];
        if (! in_array($this->statusFilter, $allowed, true)) {
            $this->statusFilter = 'any';
        }
        $this->refreshFromFirstPage();
    }

    public function updatedTimingFilter(): void
    {
        if (! in_array($this->timingFilter, ['any', 'upcoming', 'current', 'past', 'unknown'], true)) {
            $this->timingFilter = 'any';
        }
        $this->refreshFromFirstPage();
    }

    public function updatedPageSize(mixed $value): void
    {
        $this->pageSize = $this->normalizePageSize($value);
        $this->refreshFromFirstPage();
    }

    public function resetFilters(): void
    {
        $this->search = '';
        $this->statusFilter = 'any';
        $this->timingFilter = 'any';
        $this->refreshFromFirstPage();
    }

    public function previousPage(): void
    {
        if ($this->page > 1) {
            $this->page--;
            $this->reloadEntries(false);
        }
    }

    public function nextPage(): void
    {
        if ($this->page < $this->pages) {
            $this->page++;
            $this->reloadEntries(false);
        }
    }

    public function canDragSort(): bool
    {
        return $this->journalTemplate() === JournalTemplate::Blog
            && trim($this->search) === ''
            && $this->statusFilter === 'any'
            && $this->page === 1
            && $this->total <= $this->pageSize;
    }

    public function sortPost(int|string $id, int $position): void
    {
        if (! $this->canDragSort() || $this->journalTemplate() !== JournalTemplate::Blog || ! $this->validSortEntryId($id)) {
            return;
        }
        $post = $this->post((int) $id);
        $changed = app(JournalEntryOrderService::class)->moveToPosition($post, $position);
        if ($changed) {
            app(AdminNotifier::class)->notification(
                title: 'Journal order updated',
                status: 'success',
            );
        }
        $this->loadPosts(false);
        if ($changed) {
            $this->refreshJournalPreview();
        }
    }

    private function validSortEntryId(int|string $id): bool
    {
        return (is_int($id) || ctype_digit($id)) && (int) $id > 0;
    }

    /** One drag-sort owner for the shared Gallery table in Stage and Dialog. */
    public function sortJournalGalleryMedia(string $itemKey, int $position): void
    {
        $mounted = $this->getMountedAction()?->getName();
        $editing = in_array($mounted, ['editExhibition', 'editPost'], true);
        $schema = match (true) {
            $editing => $this->getMountedActionSchema(),
            $this->journalStagePanel === 'new' => $this->journalNewForm,
            $this->journalStagePanel === 'selected' && $this->selectedJournalEntryId !== null => $this->journalSelectedForm,
            default => null,
        };
        if (! $schema instanceof Schema) {
            return;
        }

        $state = $schema->getRawState();
        $items = $state['gallery_images'] ?? null;
        if (! is_array($items) || count($items) < 2) {
            return;
        }

        $keys = array_keys($items);
        $source = array_search($itemKey, array_map(strval(...), $keys), true);
        if ($source === false || $position < 0 || $position >= count($keys) || $source === $position) {
            return;
        }

        $moved = array_splice($keys, $source, 1);
        array_splice($keys, $position, 0, $moved);

        $ordered = [];
        foreach ($keys as $key) {
            $ordered[$key] = $items[$key];
        }

        $schema->partialRawState(['gallery_images' => $ordered]);
        if ($editing) {
            $this->callMountedAction();

            return;
        }

        if ($this->journalStagePanel === 'new') {
            $this->rememberNewJournalEntry();

            return;
        }

        $this->rememberSelectedJournalEdit();
    }

    public function togglePostSelection(int $id): void
    {
        $this->selectedPostIds = $this->toggleSelection($this->selectedPostIds, $id);
        $this->onJournalStageSelectionChanged();
    }

    public function toggleExhibitionSelection(int $id): void
    {
        $this->selectedExhibitionIds = $this->toggleSelection($this->selectedExhibitionIds, $id);
        $this->onJournalStageSelectionChanged();
    }

    public function toggleVisibleSelection(): void
    {
        if ($this->journalTemplate() === JournalTemplate::Blog) {
            $visible = collect($this->posts)->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();
            $this->selectedPostIds = $this->toggledVisibleSelection($this->selectedPostIds, $visible);
            $this->onJournalStageSelectionChanged();

            return;
        }
        $visible = collect($this->exhibitions)->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();
        $this->selectedExhibitionIds = $this->toggledVisibleSelection($this->selectedExhibitionIds, $visible);
        $this->onJournalStageSelectionChanged();
    }

    public function toggleJournalPreviewAutoFocus(): void
    {
        $this->journalPreviewAutoFocus = ! $this->journalPreviewAutoFocus;
        if ($this->journalPreviewAutoFocus) {
            if ($this->journalStagePanel === 'settings') {
                $this->focusJournalPreview();
            } else {
                $this->publishJournalEditorPreview(forceFocus: true);
            }
        }
    }

    public function journalStagePreviewUrl(): string
    {
        $snapshot = $this->journalEditorPreviewSnapshot();
        if ($snapshot !== null) {
            $url = $this->journalEditorPreviewUrl();

            if ($this->journalPreviewAutoFocus && $this->journalTemplate() === JournalTemplate::Exhibitions) {
                return $url.'#exhibition-'.($snapshot['entry_id'] ?? '-1');
            }

            return $url;
        }

        return $this->journalIndexPreviewUrl();
    }

    public function journalStagePreviewTitle(): string
    {
        if ($this->journalEditorPreviewSnapshot() !== null) {
            return $this->journalTemplate() === JournalTemplate::Blog
                ? 'Interactive Blog editor preview' : 'Interactive Exhibition editor preview';
        }

        return 'Interactive Journal preview';
    }

    private function journalIndexPreviewUrl(): string
    {
        return $this->journalPreviewUrl ?? route('preview.home');
    }

    private function journalEditorPreviewUrl(): string
    {
        return route('preview.journal.staged-entry', ['section' => $this->sectionId, 'token' => $this->getId()]);
    }

    private function journalPostPreviewUrl(int $id, bool $isHome): string
    {
        return $isHome
            ? route('preview.home.journal.show', ['slug' => $id])
            : route('preview.journal.show', ['section' => $this->journalSlug, 'slug' => $id]);
    }

    /** Explicit editor/selection focus, never a side effect of a content mutation. */
    private function focusJournalPreview(): void
    {
        $this->dispatch('admin-live-preview-updated',
            url: $this->journalStagePreviewUrl(), title: $this->journalStagePreviewTitle());
    }

    /** Refresh the viewed document; navigate only if that exact entry became unavailable. */
    private function refreshJournalPreview(array $invalidatedUrls = []): void
    {
        $this->refreshCleanJournalSelectedDraft();
        $snapshot = $this->journalEditorPreviewSnapshot();
        if ($snapshot !== null && ! $this->journalPreviewSnapshotAvailable($snapshot)) {
            session()->forget('journal.stage.preview.'.$this->getId());
            $invalidatedUrls[] = $this->journalEditorPreviewUrl();
        }
        if ($invalidatedUrls === []) {
            $this->dispatch('admin-live-preview-updated');

            return;
        }

        $this->dispatch('admin-live-preview-updated',
            invalidatedUrls: $invalidatedUrls, replacementUrl: $this->journalIndexPreviewUrl());
    }

    public function movePost(int $id, string $direction): void
    {
        $changed = app(BlogEditorialService::class)->move($this->post($id), $direction);
        if ($changed) {
            app(AdminNotifier::class)->notification(
                title: 'Journal order updated',
                status: 'success',
            );
        }
        $this->loadPosts(false);
        if ($changed) {
            $this->refreshJournalPreview();
        }
    }

    public function publishPost(int $id): void
    {
        $post = $this->post($id);
        $this->runEntryAction('Post published', $post, fn (BlogPost $target) => app(BlogEditorialService::class)->publish($target));
    }

    public function unpublishPost(int $id): void
    {
        $post = $this->post($id);
        $this->runEntryAction('Post unpublished', $post, fn (BlogPost $target) => app(BlogEditorialService::class)->unpublish($target));
    }

    public function restorePostDraft(int $id): void
    {
        $post = $this->post($id);
        $this->runEntryAction('Post restored to draft', $post, fn (BlogPost $target) => app(BlogEditorialService::class)->restoreDraft($target));
    }

    public function publishExhibition(int $id): void
    {
        $entry = $this->exhibition($id);
        $this->runEntryAction('Exhibition published', $entry, fn (Exhibition $target) => app(ExhibitionEditorialService::class)->publish($target));
    }

    public function unpublishExhibition(int $id): void
    {
        $entry = $this->exhibition($id);
        $this->runEntryAction('Exhibition unpublished', $entry, fn (Exhibition $target) => app(ExhibitionEditorialService::class)->unpublish($target));
    }

    public function moveSelectedEntries(string $direction): void
    {
        if (! $this->canDragSort() || ! in_array($direction, ['up', 'down'], true)) {
            return;
        }
        if ($this->journalTemplate() === JournalTemplate::Blog) {
            $records = $this->selectedPosts();
            if ($direction === 'down') {
                $records = $records->reverse();
            }
            [$ok, $failed] = $this->runEntryBatch($records, fn (BlogPost $post): bool => app(BlogEditorialService::class)->move($post, $direction));
            $this->notifyBatch('posts reordered', $ok, $failed);
            $this->loadPosts(false);
            if ($ok > 0) {
                $this->refreshJournalPreview();
            }

            return;
        }
    }

    public function publishSelectedPosts(): void
    {
        $this->runPostBatch('posts published', function (BlogPost $post): bool {
            if ($post->effectiveState() === 'published') {
                return false;
            }
            app(BlogEditorialService::class)->publish($post);

            return true;
        });
    }

    public function unpublishSelectedPosts(): void
    {
        $this->runPostBatch('posts unpublished', function (BlogPost $post): bool {
            if ($post->effectiveState() !== 'published') {
                return false;
            }
            app(BlogEditorialService::class)->unpublish($post);

            return true;
        });
    }

    public function restoreSelectedPosts(): void
    {
        $this->runPostBatch('posts restored to draft', function (BlogPost $post): bool {
            if (! in_array($post->effectiveState(), ['scheduled', 'unpublished', 'archived'], true)) {
                return false;
            }
            app(BlogEditorialService::class)->restoreDraft($post);

            return true;
        });
    }

    private function journalConvenienceSettings(): PageWorkspaceSettingsDialog
    {
        return new PageWorkspaceSettingsDialog(AdminAutoPublishPreferences::JOURNAL);
    }

    public function journalSettingsAction(): Action
    {
        $convenience = $this->journalConvenienceSettings();
        $action = Action::make('journalSettings')
            ->label('Settings')
            ->fillForm(function () use ($convenience): array {
                $section = $this->section();
                $this->journalSettingsOriginal = ['title' => (string) $section->getAttribute('title')];

                return [
                    ...$this->journalSettingsOriginal,
                    ...app(JournalSettingsService::class)->displayValues($section),
                    ...$convenience->fill(),
                ];
            })
            ->schema([$this->journalSettingFields(false), ...$convenience->schema(fn (array $data) => $convenience->save($data))])
            ->modalHeading(__('Journal settings'))
            ->action(function (array $data) use ($convenience): void {
                $section = $this->section();
                $before = (string) $section->getAttribute('title');
                $service = app(JournalSettingsService::class);
                try {
                    [$updated, $displayChanged] = DB::transaction(function () use ($section, $data, $service): array {
                        $updated = $service->update($section, $data, $this->journalSettingsOriginal);

                        return [$updated, $service->updateDisplay($updated, $data)];
                    });
                } catch (ValidationException $exception) {
                    $this->throwMountedValidation($exception);
                }

                $preferenceChanged = $convenience->save($data);
                $this->journalSettingsOriginal = ['title' => (string) $updated->getAttribute('title')];
                $this->loadJournalContext($updated);
                $this->reloadEntries();
                $this->refreshJournalStageSettings();
                if ($displayChanged || $before !== (string) $updated->getAttribute('title')) {
                    $this->refreshJournalPreview();
                    $this->forceRender();
                }
                if ($preferenceChanged || $displayChanged || $before !== (string) $updated->getAttribute('title')) {
                    app(AdminNotifier::class)->notification(title: 'Journal settings saved', status: 'success');
                }
            });

        return AdminDialog::edit($action, AdminDialogSize::Large);
    }

    /** Stage and dialog share the same public presentation controls. */
    private function journalSettingFields(bool $stage): Grid
    {
        $fields = [];
        if (! $stage) {
            $fields[] = AdminControl::text('title', 'Journal title')->required()->maxLength(160)->columnSpanFull();
        }
        $viewer = AdminControl::checkbox('default_image_viewer_enabled', 'Enlarge images on click');
        $videoControls = AdminControl::checkbox('default_video_controls_enabled', 'Show video playback controls');
        if ($stage) {
            $viewer->live()->afterStateUpdated(fn (mixed $state) => $this->updateJournalStageSetting('default_image_viewer_enabled', (bool) $state));
            $videoControls->live()->afterStateUpdated(fn (mixed $state) => $this->updateJournalStageSetting('default_video_controls_enabled', (bool) $state));
        }

        // One Journal Settings panel for both Blog and Exhibitions.
        // Gallery presentation belongs to the individual entry, not here.
        $fields[] = AdminPanelControl::make(
            'Override Defaults',
            'default_settings_enabled',
            [$viewer, $videoControls],
            $stage ? fn (mixed $state) => $this->updateJournalStageSetting('default_settings_enabled', (bool) $state) : null,
            collapsible: true,
            bodyColumns: ['default' => 2],
        );

        $fields[] = VideoPlaybackFields::settings(
            $stage ? fn (string $field, bool $value) => $this->updateJournalStageSetting($field, $value) : null,
        );

        return Grid::make(['default' => 1])->schema($fields);
    }

    public function journalStageSettingsForm(Schema $schema): Schema
    {
        return $schema
            ->components([$this->journalSettingFields(true)])
            ->statePath('journalStageSettingsData');
    }

    private function refreshJournalStageSettings(): void
    {
        $this->journalStageSettingsForm->fill(app(JournalSettingsService::class)->displayValues($this->section()));
    }

    private function updateJournalStageSetting(string $field, mixed $state): void
    {
        try {
            $changed = app(JournalSettingsService::class)->updateDisplay($this->section(), [$field => $state]);
        } catch (ValidationException $exception) {
            $this->refreshJournalStageSettings();
            $this->notifyValidationFailure('Journal settings unchanged', $exception);

            return;
        }

        $this->refreshJournalStageSettings();
        if ($changed) {
            $this->refreshJournalPreview();
            app(AdminNotifier::class)->notification(title: 'Journal settings saved', status: 'success');
        }
    }

    /** Both creation surfaces respect the same per-administrator preference. */
    private function createJournalEntry(array $data): BlogPost|Exhibition
    {
        return DB::transaction(function () use ($data): BlogPost|Exhibition {
            $autoPublish = app(AdminAutoPublishPreferences::class)->enabled(AdminAutoPublishPreferences::JOURNAL);
            if ($this->journalTemplate() === JournalTemplate::Blog) {
                $service = app(BlogEditorialService::class);
                $post = $service->createDraft($data);
                if (! $autoPublish || $post->getAttribute('state') === 'scheduled') {
                    return $post;
                }
                try {
                    app(JournalEntryMediaService::class)->assertPublicReady($post);
                } catch (ValidationException) {
                    return $post;
                }

                return $service->publish($post);
            }

            $service = app(ExhibitionEditorialService::class);
            $entry = $service->createDraft($data);
            if (! $autoPublish) {
                return $entry;
            }
            try {
                $service->assertPublicReady($entry);
            } catch (ValidationException) {
                return $entry;
            }

            return $service->publish($entry);
        });
    }

    public function addPostAction(): Action
    {
        $action = Action::make('addPost')->label('Add post')->visible(fn (): bool => $this->journalTemplate() === JournalTemplate::Blog)
            ->schema(fn (Schema $schema): Schema => JournalEntryEditorSchema::blog($schema))
            ->fillForm(fn (): array => app(JournalSettingsService::class)->editorDefaults($this->section()))
            ->modalHeading(__('Add post'))
            ->action(function (Action $action, array $data): void {
                $data['site_section_id'] = $this->sectionId;
                try {
                    $post = $this->createJournalEntry($data);
                } catch (ValidationException $exception) {
                    $this->notifyValidationFailure('Post was not created', $exception);
                    $action->halt();

                    return;
                }
                $this->loadPosts();
                $this->refreshJournalPreview();
                app(AdminNotifier::class)->notification(
                    title: match ($post->getAttribute('state')) {
                        'scheduled' => 'Publication scheduled',
                        'published' => 'Post published',
                        default => 'Post draft created',
                    },
                    status: 'success',
                );
            });

        return AdminDialog::create($action, 'Create', AdminDialogSize::Large);
    }

    public function editPostAction(): Action
    {
        $action = Action::make('editPost')->label('Edit')->visible(fn (): bool => $this->journalTemplate() === JournalTemplate::Blog)
            ->fillForm(function (array $arguments): array {
                $post = $this->post((int) ($arguments['post'] ?? 0));

                $this->entryEditorOriginal = JournalEntryEditorState::mutationSnapshot($post);

                return [...$post->attributesToArray(), ...app(JournalEntryEditorState::class)->for($post, editingBlog: true)];
            })
            ->schema(fn (Schema $schema): Schema => JournalEntryEditorSchema::blog($schema, editing: true))
            ->modalHeading(__('Edit post'))
            ->extraModalFooterActions(fn (array $arguments): array => $this->journalEditHeaderActions($arguments, 'post'))
            ->action(function (Action $action, array $data, array $arguments): void {
                $post = $this->post((int) ($arguments['post'] ?? 0));
                $before = JournalEntryEditorState::mutationSnapshot($post);
                $data = [...$data, 'site_section_id' => $this->sectionId, 'state' => $post->getAttribute('state'), 'position' => $post->getAttribute('position'), 'published_at' => $post->getAttribute('published_at'), 'scheduled_at' => $post->getAttribute('scheduled_at')];
                try {
                    $updated = $this->saveEditedEntry($post, $data);
                } catch (ValidationException $exception) {
                    $this->notifyValidationFailure('Post unchanged', $exception);
                    $this->throwMountedValidation($exception);
                }
                $changed = $before !== JournalEntryEditorState::mutationSnapshot($updated);
                $this->loadPosts(false);
                if ($changed) {
                    $this->refreshJournalPreview();
                    $this->forceRender();
                    app(AdminNotifier::class)->notification(
                        title: 'Post saved',
                        status: 'success',
                    );
                }
            });

        return AdminDialog::edit($action, AdminDialogSize::Large);
    }

    public function addExhibitionAction(): Action
    {
        $action = Action::make('addExhibition')->label('Add exhibition')->visible(fn (): bool => $this->journalTemplate() === JournalTemplate::Exhibitions)
            ->schema(fn (Schema $schema): Schema => JournalEntryEditorSchema::exhibition($schema))
            ->fillForm(fn (): array => app(JournalSettingsService::class)->editorDefaults($this->section()))
            ->modalHeading(__('Add exhibition'))
            ->action(function (Action $action, array $data): void {
                $data = JournalEntryEditorSchema::detailsPayload($data);
                $data['site_section_id'] = $this->sectionId;
                try {
                    $entry = $this->createJournalEntry($data);
                } catch (ValidationException $exception) {
                    $this->notifyValidationFailure('Exhibition was not created', $exception);
                    $action->halt();

                    return;
                }
                $this->loadExhibitions();
                $this->refreshJournalPreview();
                app(AdminNotifier::class)->notification(
                    title: $entry->getAttribute('state') === 'published' ? 'Exhibition published' : 'Exhibition draft created',
                    status: 'success',
                );
            });

        return AdminDialog::create(
            $action,
            'Create',
            AdminDialogSize::Large,
            readinessFields: ['title', 'starts_on'],
        );
    }

    public function editExhibitionAction(): Action
    {
        $action = Action::make('editExhibition')->label('Edit')->visible(fn (): bool => $this->journalTemplate() === JournalTemplate::Exhibitions)
            ->fillForm(function (array $arguments): array {
                $entry = $this->exhibition((int) ($arguments['exhibition'] ?? 0));

                $this->entryEditorOriginal = JournalEntryEditorState::mutationSnapshot($entry);

                return [
                    ...$entry->attributesToArray(),
                    ...app(JournalEntryEditorState::class)->for($entry),
                    ...JournalEntryEditorSchema::visibilityFormState($entry),
                ];
            })
            ->schema(fn (Schema $schema, array $arguments): Schema => JournalEntryEditorSchema::exhibition(
                $schema,
                $this->exhibition((int) ($arguments['exhibition'] ?? 0)),
            ))
            ->modalHeading(__('Edit exhibition'))
            ->extraModalFooterActions(fn (array $arguments): array => $this->journalEditHeaderActions($arguments, 'exhibition'))
            ->action(function (Action $action, Schema $schema, array $data, array $arguments): void {
                $entry = $this->exhibition((int) ($arguments['exhibition'] ?? 0));
                $before = JournalEntryEditorState::mutationSnapshot($entry);
                $data = JournalEntryEditorSchema::detailsPayload($data);
                $data['site_section_id'] = $this->sectionId;
                try {
                    $updated = $this->saveEditedEntry($entry, $data);
                } catch (ValidationException $exception) {
                    // A rejected map toggle must not remain visually enabled
                    // merely because Alpine updated its local switch state.
                    // Reconcile the committed map state, not unrelated fields.
                    $saved = $entry->fresh();
                    $schema->partialRawState([
                        'map_enabled' => (bool) $saved->getAttribute('map_enabled'),
                    ]);
                    $this->notifyValidationFailure('Exhibition unchanged', $exception);
                    $this->throwMountedValidation($exception);
                }
                // Reflect the normalized, persisted directory snapshot after
                // each successful autosave, including an override reset.
                $schema->partialRawState([
                    ...array_intersect_key($updated->attributesToArray(), array_flip([
                        ...Exhibition::PUBLIC_VISIBILITY_FIELDS, 'override_details_enabled',
                    ])),
                    ...JournalEntryEditorSchema::visibilityFormState($updated),
                    'detail_reference_organizer' => $updated->getAttribute('organizer'),
                    'detail_reference_venue' => $updated->getAttribute('venue'),
                ]);
                $changed = $before !== JournalEntryEditorState::mutationSnapshot($updated);
                $this->loadExhibitions(false);
                if ($changed) {
                    $this->refreshJournalPreview();
                    $this->forceRender();
                    app(AdminNotifier::class)->notification(
                        title: 'Exhibition saved',
                        status: 'success',
                    );
                }
            });

        return AdminDialog::edit($action, AdminDialogSize::Large);
    }

    /**
     * Edit headers reuse the same domain mutations, roles and modal tasks
     * as their table rows. Only the native Edit dialog owns autosave.
     *
     * @param  array<string,mixed>  $arguments
     * @return list<Action>
     */
    private function journalEditHeaderActions(array $arguments, string $kind): array
    {
        $isPost = $kind === 'post';
        $id = (int) ($arguments[$kind] ?? 0);
        $entry = $isPost ? $this->post($id) : $this->exhibition($id);
        $state = $entry instanceof BlogPost ? $entry->effectiveState() : (string) $entry->getAttribute('state');
        $target = [$kind => $id];
        $editAction = $isPost ? 'editPost' : 'editExhibition';
        $actions = [];
        if ($isPost) {
            $availability = app(JournalEntryOrderService::class)->movementAvailability($entry);
            foreach (['up' => AdminRowAction::MoveUp, 'down' => AdminRowAction::MoveDown] as $direction => $role) {
                $canMove = $availability[$direction];
                $actions[] = AdminDialog::headerAction('dialogMove'.ucfirst($direction), $role, function () use ($id, $direction, $editAction, $target): void {
                    $this->movePost($id, $direction);
                    $this->replaceMountedAction($editAction, $target);
                })->disabled(! $canMove);
            }
        }

        if (! $isPost) {
            $published = $state === 'published';
            $actions[] = AdminDialog::headerAction(
                'dialogExhibitionPublication',
                $published ? AdminRowAction::Unpublish : AdminRowAction::Publish,
                function () use ($published, $id, $editAction, $target): void {
                    if ($published) {
                        $this->unpublishExhibition($id);
                    } else {
                        $this->publishExhibition($id);
                    }
                    $this->replaceMountedAction($editAction, $target);
                },
            );
            $actions[] = $this->journalDeleteHeaderAction('exhibition', $target, $published);

            return $actions;
        }

        $publicationRole = match ($state) {
            'published' => AdminRowAction::Unpublish,
            'scheduled' => AdminRowAction::CancelSchedule,
            'archived' => AdminRowAction::Restore,
            default => AdminRowAction::Publish,
        };
        $actions[] = AdminDialog::headerAction(
            'dialogPostPublication',
            $publicationRole,
            function () use ($state, $id, $editAction, $target): void {
                if ($state === 'published') {
                    $this->unpublishPost($id);
                } elseif (in_array($state, ['scheduled', 'archived'], true)) {
                    $this->restorePostDraft($id);
                } else {
                    $this->publishPost($id);
                }
                $this->replaceMountedAction($editAction, $target);
            },
        );

        $actions[] = $this->journalDeleteHeaderAction('post', $target, in_array($state, ['published', 'scheduled'], true));

        return $actions;
    }

    /** A nested confirmation retains the saved Edit when dismissed. */
    private function journalDeleteHeaderAction(string $kind, array $target, bool $blocked): Action
    {
        return $this->deleteAction('dialogDelete'.ucfirst($kind), $kind, $target)
            ->disabled($blocked)->tooltip(__($blocked
                ? ($kind === 'post' ? 'Unpublish or cancel schedule before deleting' : 'Unpublish this exhibition before deleting')
                : 'Delete'));
    }

    public function deletePostAction(): Action
    {
        return $this->deleteAction('deletePost', 'post');
    }

    public function deleteExhibitionAction(): Action
    {
        return $this->deleteAction('deleteExhibition', 'exhibition');
    }

    private function deleteAction(string $name, string $type, ?array $headerTarget = null): Action
    {
        $delete = function (Action $action, array $arguments) use ($type, $headerTarget): void {
            $id = (int) (($headerTarget ?? $arguments)[$type] ?? 0);
            try {
                if ($type === 'post') {
                    app(BlogEditorialService::class)->delete($this->post($id));
                    $this->selectedPostIds = array_values(array_filter($this->selectedPostIds, fn (mixed $selected): bool => (int) $selected !== $id));
                    $this->loadPosts();
                } else {
                    app(ExhibitionEditorialService::class)->delete($this->exhibition($id));
                    $this->selectedExhibitionIds = array_values(array_filter($this->selectedExhibitionIds, fn (mixed $selected): bool => (int) $selected !== $id));
                    $this->loadExhibitions();
                }
            } catch (ValidationException $exception) {
                $this->notifyValidationFailure(ucfirst($type).' was not deleted', $exception);
                $action->halt();

                return;
            }
            $this->onJournalStageSelectionChanged(focusPreview: false);
            $this->refreshJournalPreview();
            app(AdminNotifier::class)->notification(
                title: ucfirst($type).' deleted',
                status: 'success',
            );
            if ($headerTarget !== null) {
                // The record is gone: close both dialogs before Filament
                // attempts to render the deleted record's editor schema.
                $this->unmountAction(cancelParentActions: true);
                $this->forceRender();
                $action->halt();
            }
        };
        $action = $headerTarget === null
            ? Action::make($name)->label('Delete')->color('danger')->action($delete)
            : AdminDialog::headerAction($name, AdminRowAction::Delete, $delete);

        return AdminDialog::confirm(
            $action,
            'Delete '.$type.'?',
            'Files in Storage are preserved. Only this Journal entry and its references are removed.',
            'Delete',
            danger: true,
            // This domain operation removes no independent dependent content.
            condition: fn (): bool => ! $this->journalConvenienceSettings()->deleteWithoutConfirmation(),
        );
    }

    public function deleteSelectedPostsAction(): Action
    {
        $action = Action::make('deleteSelectedPosts')->label('Delete selected')->color('danger')
            ->action(function (): void {
                [$ok, $failed] = $this->runEntryBatch($this->selectedPosts(), fn (BlogPost $post): bool => tap(true, fn () => app(BlogEditorialService::class)->delete($post)));
                $this->selectedPostIds = [];
                $this->notifyBatch('posts deleted', $ok, $failed);
                $this->loadPosts();
                $this->onJournalStageSelectionChanged(focusPreview: false);
                if ($ok > 0) {
                    $this->refreshJournalPreview();
                }
            });

        return AdminDialog::confirm(
            $action,
            'Delete posts?',
            'Published and scheduled posts are kept. Files in Storage are preserved.',
            'Delete',
            danger: true,
            condition: fn (): bool => ! $this->journalConvenienceSettings()->deleteWithoutConfirmation(),
        );
    }

    public function deleteSelectedExhibitionsAction(): Action
    {
        $action = Action::make('deleteSelectedExhibitions')->label('Delete selected')->color('danger')
            ->action(function (): void {
                [$ok, $failed] = $this->runEntryBatch($this->selectedExhibitions(), fn (Exhibition $entry): bool => tap(true, fn () => app(ExhibitionEditorialService::class)->delete($entry)));
                $this->selectedExhibitionIds = [];
                $this->notifyBatch('exhibitions deleted', $ok, $failed);
                $this->loadExhibitions();
                $this->onJournalStageSelectionChanged(focusPreview: false);
                if ($ok > 0) {
                    $this->refreshJournalPreview();
                }
            });

        return AdminDialog::confirm(
            $action,
            'Delete exhibitions?',
            'Published exhibitions are kept. Files in Storage are preserved.',
            'Delete',
            danger: true,
            condition: fn (): bool => ! $this->journalConvenienceSettings()->deleteWithoutConfirmation(),
        );
    }

    private function refreshFromFirstPage(): void
    {
        $this->page = 1;
        $this->reloadEntries(false);
    }

    private function loadJournalContext(?SiteSection $section = null): void
    {
        $section ??= $this->section();
        $this->journalTitle = (string) $section->getAttribute('title');
        $this->journalSlug = (string) $section->getAttribute('slug');
        $this->journalPublicUrl = $section->getAttribute('state') === 'published' ? app(SiteNodeRoute::class)->url($section) : null;
        $this->journalPreviewUrl = (string) $section->getAttribute('state') === 'published'
            ? app(SitePreviewContext::class)->previewUrlFor($section) : null;
    }

    private function loadPosts(bool $refreshMetrics = true): void
    {
        if ($refreshMetrics) {
            $this->loadPostMetrics();
        }
        $now = now();
        $query = BlogPost::query()->where('site_section_id', $this->sectionId)
            ->publicationTiming($this->statusFilter, $now);
        $term = trim($this->search);
        if ($term !== '') {
            $query->where(fn (Builder $search) => $search->where('title', 'ilike', '%'.$term.'%')->orWhere('excerpt', 'ilike', '%'.$term.'%'));
        }
        $this->total = (clone $query)->count();
        $this->setPagination($this->total);

        // Rank the whole Section before applying the table's search/status filters.
        $canonicalOrder = BlogPost::query()->where('site_section_id', $this->sectionId)
            ->selectRaw('id as ranked_post_id, row_number() over (order by position, id) as canonical_rank, count(*) over () as canonical_count');
        $query->with(['mediaUsages' => function ($usages): void {
            $usages->where('role', JournalEntryMedia::ROLE_COVER)->with('mediaAsset.variants');
        }]);
        /** @var EloquentCollection<int, BlogPost> $records */
        $records = $query->joinSub($canonicalOrder, 'canonical_order', 'canonical_order.ranked_post_id', '=', 'blog_posts.id')
            ->orderBy('blog_posts.position')->orderBy('blog_posts.id')
            ->forPage($this->page, $this->pageSize)
            ->get(['blog_posts.*', 'canonical_order.canonical_rank', 'canonical_order.canonical_count']);
        $isHome = $this->section()->isHome();
        $this->posts = $records->map(function (BlogPost $post) use ($now, $isHome): array {
            $state = $post->effectiveState($now);
            $timing = $post->publicationTiming($now);
            $date = $post->publicationDate();
            $publication = $date !== null ? RegionalFormats::adminDateTime($date) : null;
            $rank = (int) $post->getAttribute('canonical_rank');
            $count = (int) $post->getAttribute('canonical_count');

            return [
                'id' => (int) $post->getKey(), 'rank' => $rank, 'title' => (string) $post->getAttribute('title'),
                'excerpt' => $this->postTableExcerpt($post),
                'publication' => $publication, 'timing' => $timing,
                'state' => $state, 'thumbnail_url' => $this->coverThumbnailUrl($post),
                'public_url' => $this->journalPublicUrl !== null && $post->isPublicAt($now) ? route('journal.show', ['section' => $this->journalSlug, 'slug' => $post->getKey()]) : null,
                'preview_url' => $this->journalPreviewUrl === null || ! $post->isPublicAt($now)
                    ? null : $this->journalPostPreviewUrl((int) $post->getKey(), $isHome),
                'can_move_up' => $rank > 1, 'can_move_down' => $rank < $count,
                'can_delete' => ! in_array($state, ['published', 'scheduled'], true),
                'delete_help' => in_array($state, ['published', 'scheduled'], true) ? 'Unpublish or cancel schedule before deleting' : null,
            ];
        })->all();
    }

    /** Display the existing summary, or a plain-text preview when no excerpt was authored. */
    private function postTableExcerpt(BlogPost $post): ?string
    {
        $excerpt = trim((string) ($post->getAttribute('excerpt') ?? ''));
        $body = trim((string) ($post->getAttribute('body') ?? ''));
        $source = RichTextDocument::plainText($excerpt !== '' ? $excerpt : $body);

        return $source !== '' ? Str::limit($source, 140) : null;
    }

    private function loadExhibitions(bool $refreshMetrics = true): void
    {
        if ($refreshMetrics) {
            $this->loadExhibitionMetrics();
        }
        $query = Exhibition::query()->where('site_section_id', $this->sectionId);
        if ($this->statusFilter === 'published') {
            $query->where('state', 'published');
        } elseif ($this->statusFilter === 'unpublished') {
            $query->where('state', '!=', 'published');
        }
        $term = trim($this->search);
        if ($term !== '') {
            $query->where(function (Builder $search) use ($term): void {
                $search->where('title', 'ilike', '%'.$term.'%')->orWhere('organizer', 'ilike', '%'.$term.'%')->orWhere('venue', 'ilike', '%'.$term.'%')
                    ->orWhere('location_text', 'ilike', '%'.$term.'%')->orWhere('postal_code', 'ilike', '%'.$term.'%')->orWhere('city', 'ilike', '%'.$term.'%')
                    ->orWhere('country', 'ilike', '%'.$term.'%')->orWhere('starts_on', 'like', '%'.$term.'%')->orWhere('ends_on', 'like', '%'.$term.'%');
            });
        }
        // Sort and filter the lightweight list projection using the same
        // partial-date rules as Public and Preview. Load covers only after
        // pagination, not for every matching Exhibition.
        /** @var EloquentCollection<int, Exhibition> $records */
        $records = $query->get([
            'id', 'state', 'title', 'organizer', 'venue', 'show_organizer', 'show_venue',
            'starts_on', 'ends_on', 'vernissage_at', 'opening_text',
        ]);
        $now = now();
        if (in_array($this->timingFilter, ['upcoming', 'current', 'past', 'unknown'], true)) {
            $records = $records->filter(fn (Exhibition $entry): bool => $entry->temporalState($now) === $this->timingFilter);
        }
        $this->setPagination($records->count());
        $records = ExhibitionChronology::order($records, $now)->forPage($this->page, $this->pageSize);
        $records->load(['mediaUsages' => function ($usages): void {
            $usages->where('role', JournalEntryMedia::ROLE_COVER)->with('mediaAsset.variants');
        }]);
        $this->exhibitions = $records->map(function (Exhibition $entry) use ($now): array {
            $internalState = (string) $entry->getAttribute('state');
            $state = $internalState === 'published' ? 'published' : 'unpublished';
            $location = $entry->summaryAttribution();

            $dateRange = ExhibitionDate::display(
                $entry->getAttribute('starts_on'),
                $entry->getAttribute('ends_on'),
                RegionalFormats::adminRegion(),
            ) ?? '';
            $vernissage = $entry->vernissageDisplay(admin: true);

            return [
                'id' => (int) $entry->getKey(), 'title' => (string) $entry->getAttribute('title'), 'location' => $location,
                'state' => $state, 'timing' => $entry->temporalState($now), 'vernissage' => $vernissage,
                'date_range' => $dateRange,
                'thumbnail_url' => $this->coverThumbnailUrl($entry),
                'public_url' => $this->journalPublicUrl !== null && $internalState === 'published' ? $this->journalPublicUrl : null,
                'preview_url' => $internalState !== 'published' || $this->journalPreviewUrl === null
                    ? null : $this->journalPreviewUrl.'#exhibition-'.$entry->getKey(),
                'can_delete' => $internalState !== 'published',
                'delete_help' => $internalState === 'published' ? 'Unpublish this exhibition before deleting' : null,
            ];
        })->all();
    }

    private function loadPostMetrics(): void
    {
        $counts = BlogPost::query()->where('site_section_id', $this->sectionId)
            ->selectRaw("CASE WHEN state = 'scheduled' AND scheduled_at <= ? THEN 'published' ELSE state END AS effective_state, count(*) as aggregate", [now()])
            ->groupBy('effective_state')
            ->pluck('aggregate', 'effective_state');
        $this->unfilteredEntryCount = (int) $counts->sum();
        $entryIds = BlogPost::query()->where('site_section_id', $this->sectionId)->pluck('id')->map(static fn ($id): int => (int) $id)->all();
        $analytics = app(ArtistReportingService::class)->blog(null, '30d', $entryIds);
        $this->metrics = [
            ['label' => 'Reads · 30d', 'value' => $this->analyticsValue($analytics['reads'] ?? null), 'description' => $this->analyticsDescription($analytics, 'Posts opened')],
            ['label' => 'Published', 'value' => (int) $counts->get('published', 0), 'description' => 'Working state, commit to go live'],
            ['label' => 'Scheduled', 'value' => (int) $counts->get('scheduled', 0), 'description' => 'Upcoming publication'],
            ['label' => 'Draft', 'value' => (int) $counts->get('draft', 0), 'description' => 'Work in progress'],
            ['label' => 'Unpublished', 'value' => (int) $counts->get('unpublished', 0), 'description' => 'Offline posts'],
            ['label' => 'Total', 'value' => $this->unfilteredEntryCount, 'description' => 'All posts'],
        ];
    }

    private function loadExhibitionMetrics(): void
    {
        $records = Exhibition::query()->where('site_section_id', $this->sectionId)->get(['id', 'state', 'starts_on', 'ends_on']);
        $this->unfilteredEntryCount = $records->count();
        $now = now();
        $timing = $records->map(fn (Exhibition $entry): string => $entry->temporalState($now));
        $analytics = app(ArtistReportingService::class)->exhibitions(
            '30d',
            app(SiteNodeRoute::class)->path($this->section()) ?? '/',
            $records->modelKeys(),
        );
        $this->metrics = [
            ['label' => 'Visits · 30d', 'value' => $this->analyticsValue($analytics['page']['visits'] ?? null), 'description' => $this->analyticsDescription($analytics, 'Journal page')],
            ['label' => 'Views · 30d', 'value' => $this->analyticsValue($analytics['page']['views'] ?? null), 'description' => $this->analyticsDescription($analytics, 'Journal page')],
            ['label' => 'Published', 'value' => $records->where('state', 'published')->count(), 'description' => 'Working state, commit to go live'],
            ['label' => 'Current', 'value' => $timing->filter(fn (string $value): bool => $value === 'current')->count(), 'description' => 'Happening now'],
            ['label' => 'Upcoming', 'value' => $timing->filter(fn (string $value): bool => $value === 'upcoming')->count(), 'description' => 'Coming next'],
            ['label' => 'Interactions · 30d', 'value' => $this->analyticsSum($analytics['opens'] ?? null, $analytics['external_clicks'] ?? null, $analytics['directions_clicks'] ?? null), 'description' => $this->analyticsDescription($analytics, 'Opens, external and map')],
        ];
    }

    private function analyticsValue(mixed $metric): int|string
    {
        $value = ArtistReportingService::availableMetricValue($metric);

        return $value === null ? '—' : (int) round($value);
    }

    private function analyticsSum(mixed ...$metrics): int|string
    {
        $sum = 0.0;
        foreach ($metrics as $metric) {
            $value = ArtistReportingService::availableMetricValue($metric);
            if ($value === null) {
                return '—';
            }
            $sum += $value;
        }

        return (int) round($sum);
    }

    private function analyticsDescription(array $report, string $base): string
    {
        return match ((string) ($report['status'] ?? 'unavailable')) {
            'stale' => $base.' · stale',
            'loading' => $base.' · loading',
            'unavailable' => $base.' · unavailable',
            default => $base,
        };
    }

    private function coverThumbnailUrl(BlogPost|Exhibition $entry): ?string
    {
        $usage = $entry->getRelationValue('mediaUsages')->first();
        if (! $usage instanceof JournalEntryMedia) {
            return null;
        }
        $asset = $usage->getRelationValue('mediaAsset');
        if (! $asset instanceof MediaAsset) {
            return null;
        }
        $variant = MediaPreviewVariant::preview($asset);

        return $variant instanceof MediaVariant ? route('admin.media.variant', $variant) : null;
    }

    private function reloadEntries(bool $refreshMetrics = true): void
    {
        $isBlog = $this->journalTemplate() === JournalTemplate::Blog;
        $isBlog ? $this->loadPosts($refreshMetrics) : $this->loadExhibitions($refreshMetrics);
        $ids = $this->journalStageSelectedIds();
        $previous = $isBlog ? $this->selectedPostIds : $this->selectedExhibitionIds;
        if ($isBlog) {
            $this->selectedPostIds = $ids;
        } else {
            $this->selectedExhibitionIds = $ids;
        }
        if ($ids !== array_map('intval', $previous)
            || ($this->selectedJournalEntryId !== null && ! in_array($this->selectedJournalEntryId, $ids, true))) {
            $this->onJournalStageSelectionChanged(activateSelected: false, focusPreview: false);
        }
    }

    private function setPagination(int $total): void
    {
        $this->pageSize = $this->normalizePageSize($this->pageSize);
        $this->total = $total;
        $this->pages = max(1, (int) ceil($total / $this->pageSize));
        $this->page = min(max(1, $this->page), $this->pages);
    }

    private function normalizePageSize(mixed $value): int
    {
        $size = is_numeric($value) ? (int) $value : self::DEFAULT_PAGE_SIZE;

        return in_array($size, self::PAGE_SIZES, true) ? $size : self::DEFAULT_PAGE_SIZE;
    }

    private function toggleSelection(array $selected, int $id): array
    {
        $ids = collect($selected)->map(fn (mixed $value): int => (int) $value)->unique()->values();

        return $ids->containsStrict($id) ? $ids->reject(fn (int $value): bool => $value === $id)->values()->all() : $ids->push($id)->unique()->values()->all();
    }

    private function toggledVisibleSelection(array $selected, array $visible): array
    {
        $selectedIds = collect($selected)->map(fn (mixed $id): int => (int) $id)->unique()->values();
        $all = $visible !== [] && collect($visible)->every(fn (int $id): bool => $selectedIds->containsStrict($id));

        return $all ? $selectedIds->reject(fn (int $id): bool => in_array($id, $visible, true))->values()->all() : $selectedIds->merge($visible)->unique()->values()->all();
    }

    private function runEntryAction(string $successTitle, BlogPost|Exhibition $entry, callable $action): void
    {
        $changed = false;
        $invalidatedUrls = [];
        $wasPublic = $entry instanceof BlogPost && $entry->isPublicAt(now());
        try {
            $before = JournalEntryEditorState::mutationSnapshot($entry);
            $updated = $action($entry);
            $changed = ($updated instanceof BlogPost || $updated instanceof Exhibition)
                && $before !== JournalEntryEditorState::mutationSnapshot($updated);
            if ($changed) {
                if ($wasPublic && $updated instanceof BlogPost && ! $updated->isPublicAt(now())) {
                    $invalidatedUrls[] = $this->journalPostPreviewUrl((int) $updated->getKey(), $this->section()->isHome());
                }
                app(AdminNotifier::class)->notification(
                    title: $successTitle,
                    status: 'success',
                );
            }
        } catch (ValidationException $exception) {
            $this->notifyValidationFailure('Journal entry unchanged', $exception);
        }
        $this->reloadEntries();
        if ($changed) {
            $this->refreshJournalPreview($invalidatedUrls);
        }
    }

    private function runPostBatch(string $label, callable $action): void
    {
        $posts = $this->selectedPosts();
        $publicIds = $posts->filter(fn (BlogPost $post): bool => $post->isPublicAt(now()))->modelKeys();
        [$ok, $failed] = $this->runEntryBatch($posts, $action);
        $this->selectedPostIds = [];
        $this->notifyBatch($label, $ok, $failed);
        $this->loadPosts();
        $this->onJournalStageSelectionChanged(focusPreview: false);
        if ($ok > 0) {
            $stillPublic = BlogEditorialService::publicQuery()->whereKey($publicIds)->pluck('id')->all();
            $isHome = $this->section()->isHome();
            $invalidatedUrls = array_map(fn (int $id): string => $this->journalPostPreviewUrl($id, $isHome),
                array_values(array_diff($publicIds, $stillPublic)));
            $this->refreshJournalPreview($invalidatedUrls);
        }
    }

    private function runEntryBatch(iterable $records, callable $action): array
    {
        try {
            return DB::transaction(function () use ($records, $action): array {
                $changed = 0;
                foreach ($records as $record) {
                    if ($action($record) !== false) {
                        $changed++;
                    }
                }

                return [$changed, 0];
            });
        } catch (ValidationException) {
            return [0, 1];
        } catch (Throwable $exception) {
            report($exception);

            return [0, 1];
        }
    }

    private function notifyBatch(string $label, int $changed, int $failed): void
    {
        if ($changed === 0 && $failed === 0) {
            return;
        }

        app(AdminNotifier::class)->notification(
            title: ucfirst($label),
            body: $changed.' changed'.($failed > 0 ? ' · '.$failed.' failed' : ''),
            status: $failed > 0 ? 'warning' : 'success',
            activity: $changed > 0 && $failed > 0
                ? AdminNotificationActivity::ActionSummary
                : AdminNotificationActivity::Canonical,
        );
    }

    /** @param array<string, mixed> $data */
    private function saveEditedEntry(BlogPost|Exhibition $entry, array $data): BlogPost|Exhibition
    {
        $updated = DB::transaction(function () use ($entry, $data): BlogPost|Exhibition {
            $locked = $entry->newQuery()->whereKey($entry->getKey())->lockForUpdate()->firstOrFail();
            if (JournalEntryEditorState::mutationSnapshot($locked) !== $this->entryEditorOriginal) {
                throw ValidationException::withMessages(['title' => 'This entry changed. Reopen the editor.']);
            }

            return $locked instanceof BlogPost
                ? app(BlogEditorialService::class)->update($locked, $data)
                : app(ExhibitionEditorialService::class)->update($locked, $data);
        });
        $this->entryEditorOriginal = JournalEntryEditorState::mutationSnapshot($updated);

        return $updated;
    }

    private function throwMountedValidation(ValidationException $exception): never
    {
        $path = $this->getMountedActionSchema()->getStatePath();
        $errors = [];
        foreach ($exception->errors() as $field => $messages) {
            $errors[$path.'.'.$field] = $messages;
        }
        throw ValidationException::withMessages($errors);
    }

    private function notifyValidationFailure(string $title, ValidationException $exception): void
    {
        $message = collect($exception->errors())->flatten()->first();
        app(AdminNotifier::class)->notification(
            title: $title,
            body: is_string($message) ? $message : 'The requested Journal change is not valid.',
            status: 'danger',
        );
    }

    /** @return array{publish:bool,unpublish:bool,restore:bool,delete:bool} */
    public function selectedEntryCapabilities(): array
    {
        $isBlog = $this->journalTemplate() === JournalTemplate::Blog;
        $records = $isBlog ? $this->selectedPosts() : $this->selectedExhibitions();
        $states = $records->map(static fn (BlogPost|Exhibition $entry): string => (string) $entry->getAttribute('state')
        );

        return [
            'publish' => $isBlog && $states->contains(static fn (string $state): bool => in_array($state, ['draft', 'scheduled', 'unpublished'], true)
            ),
            'unpublish' => $isBlog && $states->contains('published'),
            'restore' => $isBlog && $states->contains(static fn (string $state): bool => in_array($state, ['scheduled', 'unpublished', 'archived'], true)
            ),
            'delete' => $states->contains(static fn (string $state): bool => $isBlog ? ! in_array($state, ['published', 'scheduled'], true) : $state !== 'published'
            ),
        ];
    }

    /** @return EloquentCollection<int, BlogPost> */
    private function selectedPosts(): EloquentCollection
    {
        $ids = collect($this->selectedPostIds)->map(fn (mixed $id): int => (int) $id)->unique()->all();

        return BlogPost::query()->where('site_section_id', $this->sectionId)->whereKey($ids)->orderBy('position')->orderBy('id')->get();
    }

    /** @return EloquentCollection<int, Exhibition> */
    private function selectedExhibitions(): EloquentCollection
    {
        $ids = collect($this->selectedExhibitionIds)->map(fn (mixed $id): int => (int) $id)->unique()->all();

        return ExhibitionChronology::order(Exhibition::query()
            ->where('site_section_id', $this->sectionId)->whereKey($ids)->get());
    }

    private function post(int $id): BlogPost
    {
        abort_unless($this->journalTemplate() === JournalTemplate::Blog, 404);

        return BlogPost::query()->where('site_section_id', $this->sectionId)->findOrFail($id);
    }

    private function exhibition(int $id): Exhibition
    {
        abort_unless($this->journalTemplate() === JournalTemplate::Exhibitions, 404);

        return Exhibition::query()->where('site_section_id', $this->sectionId)->findOrFail($id);
    }

    private function section(): SiteSection
    {
        return SiteSection::query()->whereKey($this->sectionId)->where('type', SiteSectionType::Journal->value)->where('template', $this->journalTemplate()->value)->firstOrFail();
    }

    private function journalTemplate(): JournalTemplate
    {
        $template = JournalTemplate::tryFrom($this->template);
        abort_unless($template instanceof JournalTemplate, 404);

        return $template;
    }
}
