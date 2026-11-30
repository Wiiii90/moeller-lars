<?php

namespace App\Filament\Pages\Concerns;

use App\Domain\Admin\AdminNotifier;
use App\Domain\Artwork\ArtworkDraftService;
use App\Domain\Artwork\ArtworkPrimaryMediaService;
use App\Domain\Artwork\ArtworkPublicationService;
use App\Domain\Artwork\GalleryEditorialService;
use App\Domain\Artwork\GalleryPresentation;
use App\Domain\Content\BlogEditorialService;
use App\Domain\Content\ExhibitionEditorialService;
use App\Domain\Content\GalleryHeroConfigurationService;
use App\Domain\Content\JournalTemplate;
use App\Filament\Support\ArtworkEditDialog;
use App\Filament\Support\JournalEntryEditorSchema;
use App\Filament\Support\JournalEntryEditorState;
use App\Filament\Support\Controls\AdminControl;
use App\Filament\Support\Dialogs\AdminDialog;
use App\Filament\Support\Dialogs\AdminDialogSize;
use App\Models\Artwork;
use App\Models\ArtworkCategory;
use App\Models\BlogPost;
use App\Models\CustomPageModule;
use App\Models\Exhibition;
use App\Models\GalleryHeroSetting;
use App\Models\JournalSetting;
use App\Models\MediaAsset;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Local embedded modules use the exact Gallery/Journal entry forms and
 * domain services. Every action resolves ownership server-side.
 */
trait CustomPageWorkspaceModuleActions
{
    /** @param array<string,mixed> $arguments */
    private function ownedModule(array $arguments): CustomPageModule
    {
        $id = filter_var($arguments['moduleId'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1) {
            throw ValidationException::withMessages(['module' => 'Choose a valid component module.']);
        }
        $owner = $this->settings();
        $module = CustomPageModule::owned($id, $owner);
        $present = collect($owner->components())->contains(
            static fn (array $block): bool => (int) ($block['module_id'] ?? 0) === $id
                && ($block['type'] ?? null) === $module->getAttribute('type'),
        );
        if (! $present) {
            throw ValidationException::withMessages(['module' => 'This module is no longer on the page.']);
        }

        return $module;
    }

    /** @return Artwork|BlogPost|Exhibition */
    private function ownedModuleEntry(CustomPageModule $module, int $id): Artwork|BlogPost|Exhibition
    {
        return match ($module->getAttribute('type')) {
            'gallery' => Artwork::query()->whereKey($id)
                ->where('artwork_category_id', $module->getAttribute('artwork_category_id'))->firstOrFail(),
            'blog' => BlogPost::query()->whereKey($id)
                ->where('custom_page_module_id', $module->getKey())->firstOrFail(),
            'exhibitions' => Exhibition::query()->whereKey($id)
                ->where('custom_page_module_id', $module->getKey())->firstOrFail(),
            default => throw ValidationException::withMessages(['module' => 'This module has no editable entries.']),
        };
    }

    private function moduleEntrySchema(Schema $schema, CustomPageModule $module, bool $creating): Schema
    {
        return match ($module->getAttribute('type')) {
            'gallery' => $schema->components(app(ArtworkEditDialog::class)->schema(
                creating: $creating,
                positionCount: ($module->artworkCategory?->artworks()->count() ?? 0) + 1,
                positionEditable: false,
            )),
            'blog' => JournalEntryEditorSchema::blog($schema),
            'exhibitions' => JournalEntryEditorSchema::exhibition($schema),
            default => throw ValidationException::withMessages(['module' => 'This module cannot create entries.']),
        };
    }

    private function moduleEntrySaved(): void
    {
        $this->reloadWorkspace();
        $this->syncCustomPreviewFocus(forceRefresh: true);
        $this->forceRender();
        app(AdminNotifier::class)->notification(title: 'Module content saved', status: 'success');
    }

    public function addModuleEntryAction(): Action
    {
        $action = Action::make('addModuleEntry')->label('Add entry')
            ->fillForm(fn (array $arguments): array => [
                'title' => '', 'slug' => '', 'primary_media_asset_id' => null,
                'image_viewer_enabled' => false,
                'artwork_date' => null,
            ])
            ->schema(fn (Schema $schema, array $arguments): Schema =>
                $this->moduleEntrySchema($schema, $this->ownedModule($arguments), true))
            ->modalHeading('Add module entry')
            ->action(function (array $data, array $arguments): void {
                $module = $this->ownedModule($arguments);
                $type = $module->getAttribute('type');
                if ($type === 'gallery') {
                    $category = $module->artworkCategory;
                    $dialog = app(ArtworkEditDialog::class);
                    $payload = $dialog->normalizeArtworkFormData(
                        $data, (int) $category->getKey(),
                    );
                    unset($payload['position'], $payload['primary_media_asset_id']);
                    DB::transaction(function () use ($payload, $data): void {
                        $assetId = (int) ($data['primary_media_asset_id'] ?? 0);
                        $artwork = app(ArtworkDraftService::class)->create(
                            $payload, $assetId > 0 ? $assetId : null,
                        );
                        if ($assetId > 0) {
                            $asset = MediaAsset::query()->findOrFail($assetId);
                            app(ArtworkPrimaryMediaService::class)->attachAsset($artwork, $asset);
                        }
                    });
                } elseif ($type === 'blog') {
                    app(BlogEditorialService::class)->createDraft([
                        ...$data, 'site_section_id' => null,
                        'custom_page_module_id' => (int) $module->getKey(),
                    ]);
                } elseif ($type === 'exhibitions') {
                    app(ExhibitionEditorialService::class)->createDraft([
                        ...$data, 'site_section_id' => null,
                        'custom_page_module_id' => (int) $module->getKey(),
                    ]);
                }
                $this->moduleEntrySaved();
            });

        return AdminDialog::create($action, 'Create draft', AdminDialogSize::Large);
    }

    public function editModuleEntryAction(): Action
    {
        $action = Action::make('editModuleEntry')->label('Edit')
            ->fillForm(function (array $arguments): array {
                $module = $this->ownedModule($arguments);
                $entry = $this->ownedModuleEntry($module, (int) ($arguments['entryId'] ?? 0));

                return $entry instanceof Artwork
                    ? app(ArtworkEditDialog::class)->fill($entry)
                    : [...$entry->attributesToArray(), ...app(JournalEntryEditorState::class)->for($entry)];
            })
            ->schema(fn (Schema $schema, array $arguments): Schema =>
                $this->moduleEntrySchema($schema, $this->ownedModule($arguments), false))
            ->modalHeading('Edit module entry')
            ->action(function (array $data, array $arguments): void {
                $module = $this->ownedModule($arguments);
                $entry = $this->ownedModuleEntry($module, (int) ($arguments['entryId'] ?? 0));
                if ($entry instanceof Artwork) {
                    app(ArtworkEditDialog::class)->save($entry, $data);
                } elseif ($entry instanceof BlogPost) {
                    app(BlogEditorialService::class)->update($entry, [
                        ...$data, 'site_section_id' => null,
                        'custom_page_module_id' => (int) $module->getKey(),
                        'state' => $entry->getAttribute('state'),
                        'position' => $entry->getAttribute('position'),
                        'published_at' => $entry->getAttribute('published_at'),
                        'scheduled_at' => $entry->getAttribute('scheduled_at'),
                    ]);
                } else {
                    app(ExhibitionEditorialService::class)->update($entry, [
                        ...$data, 'site_section_id' => null,
                        'custom_page_module_id' => (int) $module->getKey(),
                    ]);
                }
                $this->moduleEntrySaved();
            });

        return AdminDialog::edit($action, AdminDialogSize::Large);
    }

    /** Visibility is owned by the entry's canonical publication service. */
    public function toggleModuleEntry(int $moduleId, int $entryId): void
    {
        $module = $this->ownedModule(['moduleId' => $moduleId]);
        $entry = $this->ownedModuleEntry($module, $entryId);
        $published = (string) $entry->getAttribute('state') === 'published';
        if ($entry instanceof Artwork) {
            $service = app(ArtworkPublicationService::class);
            $published ? $service->unpublish($entry) : $service->publish($entry);
        } elseif ($entry instanceof BlogPost) {
            $service = app(BlogEditorialService::class);
            $published ? $service->unpublish($entry) : $service->publish($entry);
        } else {
            $service = app(ExhibitionEditorialService::class);
            $published ? $service->unpublish($entry) : $service->publish($entry);
        }
        $this->moduleEntrySaved();
    }

    /** Swap only siblings owned by this local module. Gallery uses its
     * canonical order service; Journal uses the same native position field.
     */
    public function moveModuleEntry(int $moduleId, int $entryId, string $direction): void
    {
        if (! in_array($direction, ['up', 'down'], true)) {
            throw ValidationException::withMessages(['position' => 'Choose an ordering direction.']);
        }
        $module = $this->ownedModule(['moduleId' => $moduleId]);
        $entry = $this->ownedModuleEntry($module, $entryId);
        $type = (string) $module->getAttribute('type');
        $model = match ($type) {
            'gallery' => Artwork::class,
            'blog' => BlogPost::class,
            'exhibitions' => Exhibition::class,
        };
        $ownerField = $type === 'gallery' ? 'artwork_category_id' : 'custom_page_module_id';
        $ownerId = $type === 'gallery' ? $module->getAttribute('artwork_category_id') : $moduleId;
        DB::transaction(function () use ($model, $ownerField, $ownerId, $entryId, $direction, $type, $module): void {
            $rows = $model::query()->where($ownerField, $ownerId)
                ->orderBy('position')->orderBy('id')->lockForUpdate()->get();
            if ($type === 'gallery') {
                $rows = GalleryPresentation::orderArtworks(
                    $model::query()->where($ownerField, $ownerId), $module->artworkCategory,
                )->get();
            }
            $ids = $rows->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();
            $index = array_search($entryId, $ids, true);
            if ($index === false) {
                throw ValidationException::withMessages(['position' => 'The entry is no longer part of this module.']);
            }
            $other = $index + ($direction === 'up' ? -1 : 1);
            if (! isset($ids[$other])) {
                return;
            }
            [$ids[$index], $ids[$other]] = [$ids[$other], $ids[$index]];

            if ($type === 'gallery') {
                app(GalleryEditorialService::class)->reorderArtworks($module->artworkCategory, $ids);

                return;
            }
            // Stable negative temporary positions avoid PostgreSQL unique
            // constraint collisions during a full native Journal reorder.
            foreach ($rows as $offset => $row) {
                $row->setAttribute('position', -($offset + 1));
                $row->save();
            }
            foreach ($ids as $offset => $id) {
                $model::query()->whereKey($id)->where($ownerField, $ownerId)
                    ->update(['position' => $offset + 1]);
            }
            app(\App\Domain\Admin\AdminAuditService::class)->record(
                app(\App\Domain\Admin\AdminAuditService::class)->requireActor(),
                $type === 'blog' ? 'blog_post.updated' : 'exhibition.updated',
                $type === 'blog' ? 'blog_post' : 'exhibition',
                $entryId,
            );
        });
        $this->moduleEntrySaved();
    }

    public function deleteModuleEntryAction(): Action
    {
        $action = Action::make('deleteModuleEntry')->label('Delete')
            ->action(function (array $arguments): void {
                $module = $this->ownedModule($arguments);
                $entry = $this->ownedModuleEntry($module, (int) ($arguments['entryId'] ?? 0));
                if ($entry instanceof Artwork) {
                    app(ArtworkDraftService::class)->delete($entry);
                } elseif ($entry instanceof BlogPost) {
                    app(BlogEditorialService::class)->delete($entry);
                } else {
                    app(ExhibitionEditorialService::class)->delete($entry);
                }
                $this->moduleEntrySaved();
            });

        return AdminDialog::confirm(
            $action, 'Delete module entry?', submitLabel: 'Delete', danger: true,
            condition: fn (): bool => ! $this->customPageDeleteWithoutConfirmation(),
        );
    }

    /** Shared Gallery presentation controls, persisted on the native category. */
    public function moduleSettingsAction(): Action
    {
        $action = Action::make('moduleSettings')->label('Module settings')
            ->fillForm(function (array $arguments): array {
                $module = $this->ownedModule($arguments);

                return match ($module->getAttribute('type')) {
                    'gallery' => $module->artworkCategory->getAttributes(),
                    'hero_artworks' => app(GalleryHeroConfigurationService::class)
                        ->configuration(GalleryHeroSetting::forModule($module)),
                    'blog', 'exhibitions' => JournalSetting::forModule($module)->getAttributes(),
                };
            })
            ->schema(function (array $arguments): array {
                $module = $this->ownedModule($arguments);
                return match ($module->getAttribute('type')) {
                    'gallery' => [
                        AdminControl::select('sort_mode', 'Artwork order')
                            ->options(GalleryPresentation::SORT_OPTIONS)->native(),
                        AdminControl::checkbox('show_artwork_information', 'Show Artwork information'),
                        AdminControl::checkbox('show_media_credits', 'Show media credits'),
                        AdminControl::checkbox('show_media_copyright', 'Show copyright'),
                        AdminControl::select('caption_layout', 'Information arrangement')
                            ->options(GalleryPresentation::CAPTION_LAYOUTS)->native(),
                        AdminControl::checkbox('media_viewer_enabled', 'Enlarge images on click'),
                        AdminControl::checkbox('viewer_navigation_enabled', 'Viewer navigation'),
                    ],
                    'hero_artworks' => [
                        Select::make('enabled_gallery_ids')->label('Gallery sources')->multiple()
                            ->options(fn (): array => ArtworkCategory::query()
                                ->whereHas('siteSection', static fn ($section) =>
                                $section->where('state', 'published'))
                                ->orderBy('name')->pluck('name', 'id')->all())
                            ->searchable(),
                        AdminControl::select('group_source', 'Source mode')->native()
                            ->options(['automatic' => 'Automatic', 'semi_automatic' => 'Semi-automatic', 'manual' => 'Manual']),
                        AdminControl::select('display_strategy', 'Display')->native()
                            ->options(['ordered' => 'Ordered', 'random' => 'Random', 'sequential' => 'Sequential']),
                        AdminControl::select('source_rule', 'Ranking')->native()
                            ->options(GalleryHeroConfigurationService::SOURCE_RULES),
                        AdminControl::select('selection_mode', 'Selection')->native()
                            ->options(GalleryHeroConfigurationService::SELECTION_MODES),
                        AdminControl::text('group_size', 'Number of artworks')->numeric()->minValue(1)->maxValue(50),
                        AdminControl::checkbox('show_details', 'Show Artwork details'),
                        AdminControl::checkbox('show_navigation', 'Show navigation'),
                        AdminControl::checkbox('enable_viewer', 'Enable viewer'),
                        AdminControl::checkbox('show_media_credits', 'Show media credits'),
                        AdminControl::checkbox('show_media_copyright', 'Show copyright'),
                    ],
                    'blog', 'exhibitions' => [
                        AdminControl::checkbox('default_settings_enabled', 'Override Defaults'),
                        AdminControl::checkbox('default_image_viewer_enabled', 'Enlarge images on click'),
                        AdminControl::checkbox('default_video_controls_enabled', 'Show video playback controls'),
                    ],
                };
            })
            ->modalHeading('Module settings')
            ->action(function (array $data, array $arguments): void {
                $module = $this->ownedModule($arguments);
                $type = $module->getAttribute('type');
                if ($type === 'gallery') {
                    app(GalleryEditorialService::class)->update($module->artworkCategory, $data);
                } elseif ($type === 'hero_artworks') {
                    $settings = GalleryHeroSetting::forModule($module);
                    $service = app(GalleryHeroConfigurationService::class);
                    $current = $service->configuration($settings);
                    $requested = array_values(array_unique(array_map('intval', $data['enabled_gallery_ids'] ?? [])));
                    $enable = array_values(array_diff($requested, $current['enabled_gallery_ids']));
                    $disable = array_values(array_diff($current['enabled_gallery_ids'], $requested));
                    DB::transaction(function () use ($service, $settings, $data, $enable, $disable): void {
                        if ($disable !== []) {
                            $service->setRegularGalleriesEnabled($settings, $disable, false);
                        }
                        if ($enable !== []) {
                            $service->setRegularGalleriesEnabled($settings, $enable, true);
                        }
                        unset($data['enabled_gallery_ids']);
                        $service->updateArtworkSettings($settings, $data);
                    });
                } else {
                    $settings = JournalSetting::forModule($module);
                    $settings->forceFill([
                        'default_settings_enabled' => (bool) ($data['default_settings_enabled'] ?? false),
                        'default_image_viewer_enabled' => (bool) ($data['default_image_viewer_enabled'] ?? false),
                        'default_video_controls_enabled' => (bool) ($data['default_video_controls_enabled'] ?? false),
                    ])->save();
                }
                $this->moduleEntrySaved();
            });

        return AdminDialog::edit($action, AdminDialogSize::Large);
    }
}
