<?php

namespace App\Filament\Support;

use App\Domain\Content\ExhibitionDirectoryService;
use App\Domain\Content\ExhibitionMapAddress;
use App\Domain\Content\ExhibitionMapPresentation;
use App\Domain\Content\JournalTemplate;
use App\Domain\Content\PublicImageViewer;
use App\Domain\Content\RegionalFormats;
use App\Domain\Media\MediaTypePolicy;
use App\Filament\Pages\JournalWorkspace;
use App\Filament\Support\Controls\AdminControl;
use App\Filament\Support\Controls\AdminPanelControl;
use App\Models\BlogPost;
use App\Models\Exhibition;
use App\Models\ExhibitionOrganizerPreset;
use App\Models\ExhibitionVenuePreset;
use App\Models\JournalEntryMedia;
use App\Models\MediaAsset;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ViewField;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Livewire\Component;

final class JournalEntryEditorSchema
{
    public static function blog(Schema $schema, bool $editing = false): Schema
    {
        return self::entry($schema, JournalTemplate::Blog, editingBlog: $editing);
    }

    public static function exhibition(Schema $schema, ?Exhibition $exhibition = null): Schema
    {
        return self::entry($schema, JournalTemplate::Exhibitions, $exhibition);
    }

    /** The Stage reuses the canonical Journal fields in collapsible editor groups. */
    public static function stageEditor(Schema $schema, JournalTemplate $template, bool $creating = true): Schema
    {
        $fields = self::basicsFields($template, stage: true, creating: $creating);

        if ($template === JournalTemplate::Exhibitions) {
            $fields[] = self::dateFields();
            $fields[] = self::directoryFieldsRow();
            $fields[] = self::exhibitionDetailsPanel(stage: true);
            $fields[] = self::exhibitionDescriptionPanel(stage: true);
            $fields[] = self::exhibitionGalleryPanel(stage: true);
        } else {
            // New and Selected use the same canonical enabled/disclosed panels.
            $fields[] = self::editorialTextPanel('Excerpt', 'excerpt_enabled', 'excerpt', false, stage: true);
            $fields[] = self::editorialTextPanel('Text', 'text_enabled', 'body', true, stage: true);
            $fields[] = self::blogGalleryPanel(stage: true);
        }

        $fields[] = VideoPlaybackFields::overrides();

        return $schema->components($fields)->columns(['default' => 1]);
    }

    private static function entry(Schema $schema, JournalTemplate $template, ?Exhibition $exhibition = null, bool $editingBlog = false): Schema
    {
        if ($template === JournalTemplate::Exhibitions) {
            return $schema
                ->components([
                    ...self::basicsFields($template),
                    self::dateFields(),
                    self::directoryFieldsRow(),
                    self::exhibitionDetailsPanel(autosaving: $exhibition !== null),
                    self::exhibitionDescriptionPanel(),
                    self::exhibitionGalleryPanel(),
                    ...self::mapFields($exhibition),
                    self::exhibitionDefaultsPanel($exhibition),
                    VideoPlaybackFields::overrides(),
                ])
                ->columns(['md' => 2]);
        }

        return $schema->components([
            ...self::basicsFields($template, creating: ! $editingBlog),
            self::editorialTextPanel('Excerpt', 'excerpt_enabled', 'excerpt', false),
            self::editorialTextPanel('Text', 'text_enabled', 'body', true),
            self::blogGalleryPanel(),
            ...($editingBlog ? [self::blogDefaultsPanel()] : []),
            VideoPlaybackFields::overrides(),
        ])->columns(['default' => 1]);
    }

    /** One Title/Cover row shared by Stage New, Stage Selected and Edit. */
    private static function basicsFields(JournalTemplate $template, bool $stage = false, bool $creating = false): array
    {
        $title = self::title();
        if ($creating) {
            $title->required(false);
        }

        $cover = $template === JournalTemplate::Exhibitions
            ? MediaAssetSelect::makeId(
                'cover_media_asset_id',
                __('Cover image or video'),
                allowedMimeTypes: MediaTypePolicy::VISUAL_MIME_TYPES,
            )->placeholder(__('No cover media'))
            : MediaAssetSelect::makeId('cover_media_asset_id', __('Cover image'), imagesOnly: true)
                ->placeholder(__('No cover image'));

        if ($stage) {
            $cover->live();
        }

        return [
            Grid::make()->columns(['default' => 2])
                ->schema([$title, $cover->nullable()])
                ->extraAttributes(['class' => 'journal-entry-heading-row'])
                ->columnSpanFull(),
            ...($template === JournalTemplate::Blog ? [
                Hidden::make('state')->default('draft')->dehydrated(false),
                self::blogCoverSettings($stage),
                self::blogSchedulePanel(),
            ] : []),
        ];
    }

    /** Cover options are ordinary fields immediately below the selected cover. */
    private static function blogCoverSettings(bool $stage): mixed
    {
        $alignment = AdminControl::select('cover_alignment', 'Alignment')
            ->options(array_map('__', BlogPost::COVER_ALIGNMENTS))
            ->default('left')
            ->native()
            ->required();
        $size = AdminControl::number('cover_scale_percent', 'Size')
            ->integer()
            ->minValue(BlogPost::MIN_COVER_SCALE_PERCENT)
            ->maxValue(BlogPost::MAX_COVER_SCALE_PERCENT)
            ->suffix('%')
            ->default(BlogPost::DEFAULT_COVER_SCALE_PERCENT)
            ->required();

        if ($stage) {
            $alignment->live();
            $size->live(onBlur: true);
        }

        return Grid::make()->columns(['default' => 2])
            ->schema([$alignment, $size])
            ->visibleJs('$get(\'cover_media_asset_id\')')
            ->columnSpanFull();
    }

    /** One optional schedule field for every Blog editor. */
    private static function blogSchedulePanel(): mixed
    {
        $blocked = static fn (Get $get): bool => in_array($get('state'), ['published', 'archived'], true);

        // A disabled input cannot reliably host a native tooltip itself.
        // Put the reason on its hoverable wrapper without changing the state.
        $disabledHint = static fn (Get $get): array => match ($get('state')) {
            'published' => ['title' => __('Published posts cannot be scheduled.')],
            'archived' => ['title' => __('Archived posts cannot be scheduled.')],
            default => [],
        };

        return AdminPanelControl::make(
            'Schedule publication',
            'schedule_enabled',
            [
                AdminControl::dateTime('publication_schedule', 'Publish at')
                    ->seconds(false)
                    ->nullable()
                    ->disabled($blocked)
                    ->extraFieldWrapperAttributes(['class' => 'admin-panel-inline-field'], merge: true)
                    ->extraFieldWrapperAttributes($disabledHint, merge: true),
            ],
            onUpdated: static function (mixed $state, Set $set): void {
                if (! (bool) $state) {
                    $set('publication_schedule', null);
                }
            },
            bodyColumns: ['default' => 1],
            defaultEnabled: false,
            toggleControl: AdminControl::toggle('schedule_enabled', 'Schedule publication')
                ->disabled($blocked)
                ->extraFieldWrapperAttributes($disabledHint, merge: true)
                ->live(),
        );
    }

    /** Individual media defaults are editable only in the full Blog editor. */
    private static function blogDefaultsPanel(): mixed
    {
        return AdminPanelControl::make(
            'Override Defaults',
            'override_defaults_enabled',
            [
                AdminControl::checkbox('image_viewer_enabled', PublicImageViewer::TOGGLE_LABEL)->default(false),
                AdminControl::checkbox('video_controls_enabled', 'Show video playback controls')->default(true),
            ],
            collapsible: true,
            bodyColumns: ['default' => 2],
            defaultEnabled: false,
            toggleControl: AdminControl::toggle('override_defaults_enabled', 'Override Defaults'),
        );
    }

    /** One real persisted master switch and two independently named checkboxes. */
    private static function exhibitionDefaultsPanel(?Exhibition $exhibition): mixed
    {
        $video = AdminControl::checkbox('cover_video_controls_enabled', 'Show video playback controls')
            ->formatStateUsing(static function (mixed $state) use ($exhibition): bool {
                if (is_bool($state)) {
                    return $state;
                }
                if ($state === 'show') {
                    return true;
                }
                if ($state === 'hide') {
                    return false;
                }

                $setting = $exhibition?->siteSection?->journalSetting;

                return $setting === null || ! (bool) $setting->getAttribute('default_settings_enabled')
                    || (bool) $setting->getAttribute('default_video_controls_enabled');
            })
            ->dehydrateStateUsing(static function (mixed $state) use ($exhibition): string {
                $saved = $exhibition?->mediaUsages()
                    ->where('role', JournalEntryMedia::ROLE_COVER)
                    ->first();
                $setting = $exhibition?->siteSection?->journalSetting;
                $journalDefault = $setting === null || ! (bool) $setting->getAttribute('default_settings_enabled')
                    || (bool) $setting->getAttribute('default_video_controls_enabled');
                if ($saved instanceof JournalEntryMedia
                    && $saved->videoControlsChoice() === 'inherit'
                    && (bool) $state === $journalDefault) {
                    return 'inherit';
                }

                return (bool) $state ? 'show' : 'hide';
            })
            ->default(true);

        return AdminPanelControl::make(
            'Override Defaults',
            'override_defaults_enabled',
            [
                AdminControl::checkbox('image_viewer_enabled', 'Enlarge images on click')->default(false),
                $video,
            ],
            collapsible: true,
            bodyColumns: ['default' => 2],
            defaultEnabled: false,
            toggleControl: AdminControl::toggle('override_defaults_enabled', 'Override Defaults'),
        );
    }

    /**
     * Website and address are independent Exhibition snapshots. Venue takes
     * priority, with Organizer as fallback. Neither creates a live link
     * from a published Exhibition to a mutable directory entry.
     */
    private static function exhibitionDetailsPanel(bool $stage = false, bool $autosaving = false): mixed
    {
        $toggle = AdminControl::toggle('override_details_enabled', 'Override Exhibition Details');
        if ($stage) {
            // The Stage wrapper already owns the native change/preview request.
            $toggle->extraAttributes(['data-admin-native-change' => 'true'], merge: true);
        } elseif (! $autosaving) {
            // Create and the standalone editor have no Edit autosave listener.
            $toggle->live();
        }

        return AdminPanelControl::make(
            'Override Exhibition Details',
            'override_details_enabled',
            [
                self::referencePair('organizer', 'Organizer'),
                self::referencePair('venue', 'Venue'),
                self::detailPair('external_url', 'Website', 2048),
                self::detailPair('location_text', 'Street address', 500),
                self::detailPair('postal_code', 'Postal code', 16),
                self::detailPair('city', 'City', 160),
                self::detailPair('country', 'Country', 160),
            ],
            collapsible: true,
            bodyColumns: ['default' => 1],
            defaultEnabled: false,
            onUpdated: static function (mixed $state, Get $get, Set $set): void {
                if ((bool) $state) {
                    return;
                }

                // Disable restores directory defaults, not hidden stale overrides.
                self::fillDirectorySnapshot($get, $set);
                foreach (Exhibition::PUBLIC_VISIBILITY_FIELDS as $field) {
                    $set('hide_'.$field, false);
                }
            },
            toggleControl: $toggle,
        );
    }

    /** Display the Organizer/Venue already chosen above, without a second editor. */
    private static function referencePair(string $name, string $label): Grid
    {
        $reference = AdminControl::text('detail_reference_'.$name, $label)
            ->readOnly()
            ->dehydrated(false)
            // Show precisely the current directory choice in the input,
            // muted as inherited text. An absent choice is simply empty.
            ->formatStateUsing(static fn (Get $get): ?string => is_string($get($name))
                ? (trim($get($name)) ?: null)
                : null)
            ->extraFieldWrapperAttributes(['class' => 'journal-exhibition-detail-reference'], merge: true);

        return AdminPanelControl::trailingCheckboxRow(
            $reference,
            self::hideDetailFlag($name, 'Hide'),
        );
    }

    private static function detailPair(string $name, string $label, int $maxLength): Grid
    {
        $field = $name === 'external_url'
            ? AdminControl::url($name, $label)
            : AdminControl::text($name, $label);

        // Inherited values are actual snapshot values, never placeholders
        // that would masquerade as an explicitly cleared override.
        $field->maxLength($maxLength)->nullable()
            ->extraFieldWrapperAttributes(static function (Get $get) use ($name): array {
                $reference = self::inheritedDetail($get, $name);
                $current = $get($name);

                return ['class' => $reference !== null
                    && is_string($current) && trim($current) === trim($reference)
                        ? 'admin-panel-inline-field journal-exhibition-detail--inherited'
                        : 'admin-panel-inline-field'];
            }, merge: true);

        return AdminPanelControl::trailingCheckboxRow(
            $field,
            self::hideDetailFlag($name, 'Hide'),
        );
    }

    private static function hideDetailFlag(string $name, string $label): Checkbox
    {
        // A distinct UI state avoids inverting the same persisted Show value
        // again when a Stage draft is rehydrated or navigation switches forms.
        return AdminControl::checkbox('hide_'.$name, $label)->default(false);
    }

    /** @return array<string,bool> */
    public static function visibilityFormState(Exhibition $entry): array
    {
        $state = [];
        foreach (Exhibition::PUBLIC_VISIBILITY_FIELDS as $field) {
            $state['hide_'.$field] = ! $entry->publicFieldVisible($field);
        }

        return $state;
    }

    /**
     * All Exhibition editors share one payload projection. Disabled details
     * cannot overwrite the saved snapshot; the domain restores defaults
     * when the override is turned off or directory selection changes.
     */
    public static function detailsPayload(array $form): array
    {
        $enabled = (bool) ($form['override_details_enabled'] ?? false);
        foreach (Exhibition::PUBLIC_VISIBILITY_FIELDS as $field) {
            $hideKey = 'hide_'.$field;
            if ($enabled && array_key_exists($hideKey, $form)) {
                $form['show_'.$field] = ! (bool) $form[$hideKey];
            } elseif (! $enabled) {
                unset($form['show_'.$field]);
                if (! in_array($field, ['organizer', 'venue'], true)) {
                    unset($form[$field]);
                }
            }
            unset($form[$hideKey]);
        }
        unset($form['detail_reference_organizer'], $form['detail_reference_venue']);

        return $form;
    }

    /** One directory-derived value source for inherited tint. */
    private static function inheritedDetail(Get $get, string $field): ?string
    {
        $venue = $get('venue');
        $organizer = $get('organizer');
        $values = app(ExhibitionDirectoryService::class)->inheritedDetails(
            is_string($venue) ? $venue : null,
            is_string($organizer) ? $organizer : null,
        );

        return $values[$field] ?? null;
    }

    /** Vernissage Help covers the three independent exhibition dates. */
    private static function dateFields(): Grid
    {
        return Grid::make()->columns(['default' => 3])
            ->extraAttributes(['class' => 'journal-entry-date-row'])
            ->schema([
                AdminPartialDateControl::makeDateTime(
                    'vernissage_at',
                    'Vernissage',
                    'Vernissage is the opening event date and time, or a time only if no date is needed. It is separate from the exhibition duration. Starts is the exhibition start; Ends is its last day. For a one-day exhibition, fill only Starts and leave Ends empty.',
                ),
                AdminPartialDateControl::make('starts_on', __('Starts'), region: RegionalFormats::adminRegion()),
                AdminPartialDateControl::make('ends_on', __('Ends'), region: RegionalFormats::adminRegion()),
            ])->columnSpanFull();
    }

    private static function blogGalleryPanel(bool $stage = false): mixed
    {
        return self::journalGalleryPanel('Gallery', JournalTemplate::Blog, $stage);
    }

    private static function carouselOptionDisabled(string $value, Get $get): bool
    {
        return $value === 'carousel' && ! self::hasCarouselMedia($get('gallery_images'));
    }

    private static function hasCarouselMedia(mixed $rows): bool
    {
        return is_array($rows)
            && count(array_filter($rows, static fn (mixed $row): bool => is_array($row) && filled($row['media_asset_id'] ?? null))) >= 3;
    }

    private static function reconcileCarouselEditor(mixed $rows, Get $get, Set $set): void
    {
        if ($get('gallery_presentation') === 'carousel' && ! self::hasCarouselMedia($rows)) {
            $set('gallery_presentation', 'slideshow');
        }
    }

    private static function exhibitionDescriptionPanel(bool $stage = false): mixed
    {
        return self::editorialTextPanel('Description', 'description_enabled', 'description', true, $stage);
    }

    private static function editorialTextPanel(string $title, string $enabledField, string $field, bool $allowEmbeddedMedia, bool $stage = false): mixed
    {
        return AdminPanelControl::make(
            $title,
            $enabledField,
            AdminRichText::schema(
                $field, __($title), null,
                allowEmbeddedMedia: $allowEmbeddedMedia,
                pageAutosave: $stage,
                hideLabel: true,
                stageCompact: $stage,
                panelEmbedded: true,
                previewLive: $stage,
            ),
            collapsible: true,
            bodyColumns: ['default' => 1],
        );
    }

    private static function exhibitionGalleryPanel(bool $stage = false): mixed
    {
        return self::journalGalleryPanel('Exhibition gallery', JournalTemplate::Exhibitions, $stage);
    }

    /** The same master switch, presentation field, picker and table for both Journals. */
    private static function journalGalleryPanel(string $title, JournalTemplate $template, bool $stage): mixed
    {
        $blog = $template === JournalTemplate::Blog;
        $presentation = AdminControl::select('gallery_presentation', 'Presentation')
            ->options([
                ...($blog ? ['sequence' => __('Media sequence')] : []),
                'grid' => __('Grid'),
                'mosaic' => __('Mosaic'),
                'slideshow' => __('Slideshow'),
                'carousel' => __('Carousel'),
            ])
            ->disableOptionWhen(static fn (string $value, Get $get): bool => self::carouselOptionDisabled($value, $get))
            ->default($blog ? 'sequence' : 'grid')
            ->nullable()
            ->columnSpanFull();
        if ($stage) {
            $presentation->live();
        }

        return AdminPanelControl::make(
            $title,
            'gallery_enabled',
            [$presentation, self::galleryImages(stage: $stage)],
            collapsible: true,
            bodyColumns: ['default' => 1],
            compactRows: true,
        );
    }

    /** The map panel shows only the existing geocoded location. */
    private static function mapFields(?Exhibition $exhibition): array
    {
        $toggle = AdminControl::toggle('map_enabled', 'Map enabled')
            ->label(AdminHelp::label(
                'Map enabled', 'Map location help',
                'Requires Country and either City or Postal code.',
            ))
            ->disabled(fn (Get $get): bool => ! (bool) $get('map_enabled')
                && ! ExhibitionMapAddress::isSufficient([
                    'postal_code' => $get('postal_code'),
                    'city' => $get('city'),
                    'country' => $get('country'),
                ]));

        return [
            AdminPanelControl::make(
                'Map enabled', 'map_enabled',
                [
                    Placeholder::make('map_preview')
                        ->label('Map preview')->hiddenLabel()
                        ->content(static function () use ($exhibition): HtmlString {
                            $saved = $exhibition instanceof Exhibition ? $exhibition->fresh() : null;
                            $presentation = $saved instanceof Exhibition
                                ? app(ExhibitionMapPresentation::class)->for($saved)
                                : null;
                            if ($presentation === null) {
                                return new HtmlString('');
                            }

                            return new HtmlString(
                                '<div class="journal-entry-editor__map">'
                                .'<iframe src="'.e($presentation['embed_url']).'" title="Venue map preview" loading="lazy" referrerpolicy="no-referrer-when-downgrade"></iframe>'
                                .'</div>',
                            );
                        })->columnSpanFull(),
                ],
                bodyColumns: ['default' => 1],
                collapsible: false,
                hideWhenDisabled: true,
                toggleControl: $toggle,
            ),
        ];
    }

    private static function title(): TextInput
    {
        return TextInput::make('title')->required()->maxLength(240)->live(onBlur: true);
    }

    /** Each media entry can inherit the Journal's playback setting or override it. */
    private static function videoControlsChoice(string $name): Select
    {
        return AdminControl::select($name, 'Show video playback controls')
            ->options([
                'inherit' => 'Use default',
                'show' => 'Show',
                'hide' => 'Hide',
            ])
            ->default('inherit')
            ->required();
    }

    /**
     * Canonical Journal Gallery editor in Stage and Dialog.
     * The always-empty picker is a transient Filament field; only real media
     * choices are appended to the canonical gallery_images Repeater state.
     * The table itself has no alternate Add action or heading row.
     */
    private static function galleryImages(bool $stage = false): Grid
    {
        $onMediaChanged = static function (mixed $state, Get $get, Set $set): void {
            self::reconcileCarouselEditor($state, $get, $set);
        };

        $draft = MediaAssetSelect::makeId(
            'gallery_media_draft',
            __('Image or video'),
            allowedMimeTypes: MediaTypePolicy::VISUAL_MIME_TYPES,
        )
            ->hiddenLabel()
            ->placeholder(__('Image or video'))
            ->nullable()
            ->dehydrated(false)
            ->live()
            ->extraAlpineAttributes(['data-admin-edit-change-owner' => 'livewire'], merge: true)
            ->afterStateUpdated(static function (mixed $state, Get $get, Set $set, Component $livewire): void {
                $id = filter_var($state, FILTER_VALIDATE_INT);
                if ($id === false || $id <= 0) {
                    return;
                }

                $rows = $get('gallery_images');
                $rows = is_array($rows) ? $rows : [];
                $rows[(string) Str::uuid()] = [
                    'media_asset_id' => (int) $id,
                    'video_controls_enabled' => 'inherit',
                ];

                $set('gallery_images', $rows);
                $set('gallery_media_draft', null);
                self::reconcileCarouselEditor($rows, $get, $set);

                // Edit dialogs autosave this complete selection once, after
                // the new item is in Repeater state. New/Selected Stage retain
                // their existing explicit Submit boundary.
                if ($livewire instanceof JournalWorkspace
                    && in_array($livewire->getMountedAction()?->getName(), ['editExhibition', 'editPost'], true)) {
                    $livewire->callMountedAction();
                }
            })
            ->columnSpanFull();

        $repeater = AdminTableRepeater::make('gallery_images')
            ->label(__('Gallery media'))
            ->hiddenLabel()
            ->table($stage
                ? [TableColumn::make(__('Image or video'))]
                : [TableColumn::make(__('Image or video')), TableColumn::make(__('Video controls'))])
            ->compact()
            ->schema([
                MediaAssetSelect::makeId(
                    'media_asset_id',
                    __('Image or video'),
                    allowedMimeTypes: MediaTypePolicy::VISUAL_MIME_TYPES,
                )
                    ->hiddenLabel()
                    ->required()
                    ->live()
                    ->extraAlpineAttributes(['data-admin-edit-change-owner' => 'livewire'], merge: true)
                    ->skipRenderAfterStateUpdated()
                    ->afterStateUpdated(static function (mixed $state, Component $livewire): void {
                        if (filled($state)
                            && $livewire instanceof JournalWorkspace
                            && in_array($livewire->getMountedAction()?->getName(), ['editExhibition', 'editPost'], true)) {
                            $livewire->callMountedAction();
                        }
                    }),
                ...($stage ? [] : [
                    self::videoControlsChoice('video_controls_enabled')
                        ->hiddenLabel()
                        ->visible(static function (Get $get): bool {
                            $assetId = filter_var($get('media_asset_id'), FILTER_VALIDATE_INT);

                            return $assetId !== false
                                && $assetId > 0
                                && MediaAsset::query()
                                    ->whereKey((int) $assetId)
                                    ->whereIn('mime_type', MediaTypePolicy::VIDEO_MIME_TYPES)
                                    ->exists();
                        }),
                ]),
            ])
            // There is no separate gallery Add action: the draft picker above
            // creates entries directly. The Repeater still owns delete/reorder.
            ->addable(false)
            ->extraAttributes($stage ? ['data-admin-stage-gallery' => 'true'] : [])
            ->reorderableWithButtons()
            ->reorderableWithDragAndDrop(false)
            ->deleteAction(fn (Action $action): Action => $action->after(
                static fn (Component $livewire) => $livewire->dispatch('admin-edit-list-updated'),
            ))
            ->moveUpAction(fn (Action $action): Action => $action->after(
                static fn (Component $livewire) => $livewire->dispatch('admin-edit-list-updated'),
            ))
            ->moveDownAction(fn (Action $action): Action => $action->after(
                static fn (Component $livewire) => $livewire->dispatch('admin-edit-list-updated'),
            ))
            ->afterStateUpdated($onMediaChanged)
            ->live()
            ->columnSpanFull();

        return Grid::make()
            ->columns(1)
            ->gap(false)
            ->schema([$draft, $repeater])
            ->extraAttributes(['class' => 'admin-gallery-media-editor'])
            ->columnSpanFull();
    }

    /** Stage and Edit use the identical one-row free-text catalog controls. */
    private static function directoryFieldsRow(): Grid
    {
        return Grid::make()->columns(['default' => 2])
            ->schema([
                self::directoryInput('organizer'),
                self::directoryInput('venue'),
            ])
            ->extraAttributes([
                'class' => 'journal-entry-directory-row',
                'data-admin-catalog-batch' => 'true',
                // Ignore internal Organizer <-> Venue focus changes: a Livewire
                // response between them can destroy the newly opened listbox.
                // One ordinary change after leaving both fields preserves the
                // existing Stage draft and Edit persistence callbacks.
                'x-on:focusout' => <<<'JS'
                    if ($el.contains($event.relatedTarget)) return
                    if ($el.dataset.catalogDirty !== 'true') return
                    $el.dataset.catalogDirty = 'false'
                    $el.dispatchEvent(new Event('change', { bubbles: true }))
                    JS,
            ])
            ->columnSpanFull();
    }

    /** Save-time domain resolution creates unknown catalog names atomically. */
    private static function directoryInput(string $kind): ViewField
    {
        $isVenue = $kind === 'venue';
        $label = $isVenue ? 'Venue' : 'Organizer';
        $field = AdminControl::catalogCombo(
            $kind,
            $label,
            $isVenue
                ? fn (): array => ExhibitionVenuePreset::query()->orderByRaw('LOWER(name)')->orderBy('name')->pluck('name')->all()
                : fn (): array => ExhibitionOrganizerPreset::query()->orderByRaw('LOWER(name)')->orderBy('name')->pluck('name')->all(),
            $isVenue
                ? 'Choose a saved venue or enter a new name. The venue address and website take priority. If no venue address or website is stored, the corresponding organizer details are used. New names are added when the exhibition is saved.'
                : 'Choose a saved organizer or enter a new name. The organizer address is used when the venue has no address; the organizer website is used when the venue has no website. New names are added when the exhibition is saved.',
        );

        $field->afterStateUpdated(static function (mixed $state, mixed $old, Get $get, Set $set) use ($kind): void {
            // Keep the nonpersistent reference in sync with the real catalog
            // name. Both directory selections may change the website source.
            $set('detail_reference_'.$kind, is_string($state) ? trim($state) : null);
            $previousVenue = $kind === 'venue' ? $old : $get('venue');
            $previousOrganizer = $kind === 'organizer' ? $old : $get('organizer');
            $previous = app(ExhibitionDirectoryService::class)->inheritedDetails(
                is_string($previousVenue) ? $previousVenue : null,
                is_string($previousOrganizer) ? $previousOrganizer : null,
            );
            self::fillDirectorySnapshot($get, $set, $previous);
        });

        return $field;
    }

    /**
     * Refresh directory-derived values with Venue-first address and Website.
     * With override enabled, a value that differs from its previous inherited
     * value is authored content (including an explicitly cleared value).
     * Equal values continue to follow the selected directory.
     */
    private static function fillDirectorySnapshot(Get $get, Set $set, ?array $previous = null): void
    {
        $venue = $get('venue');
        $organizer = $get('organizer');
        $overridden = (bool) $get('override_details_enabled');

        foreach (app(ExhibitionDirectoryService::class)->inheritedDetails(
            is_string($venue) ? $venue : null,
            is_string($organizer) ? $organizer : null,
        ) as $field => $value) {
            $current = $get($field);
            $previousValue = $previous[$field] ?? null;
            if (! $overridden || ($previous !== null
                && trim((string) $current) === trim((string) $previousValue))) {
                $set($field, $value);
            }
        }
    }
}
