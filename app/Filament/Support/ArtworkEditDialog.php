<?php

namespace App\Filament\Support;

use App\Domain\Artwork\ArtworkDate;
use App\Domain\Artwork\ArtworkDimensions;
use App\Domain\Artwork\ArtworkDraftService;
use App\Domain\Artwork\ArtworkGalleryAssignmentService;
use App\Domain\Artwork\ArtworkInformation;
use App\Domain\Artwork\ArtworkMaterialPresetService;
use App\Domain\Artwork\ArtworkPrimaryMediaService;
use App\Domain\Media\MediaTypePolicy;
use App\Filament\Support\Controls\AdminControl;
use App\Filament\Support\Controls\AdminPanelControl;
use App\Models\Artwork;
use App\Models\ArtworkCategory;
use App\Models\MediaAsset;
use Closure;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ViewField;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ArtworkEditDialog
{
    public static function materialField(string $help): ViewField
    {
        return AdminControl::catalogCombo(
            'medium', 'Material',
            fn (): array => app(ArtworkMaterialPresetService::class)->orderedNames(),
            $help,
        );
    }

    /** @return array<string, mixed> */
    public function fill(Artwork $artwork): array
    {
        $dimensions = ArtworkDimensions::split($artwork->getAttribute('dimensions'));
        $primary = $artwork->artworkMedia()->where('role', 'primary')->first();

        $gallery = $artwork->getRelationValue('category');
        $configuration = $gallery instanceof ArtworkCategory
            ? ArtworkInformation::effective($gallery, $artwork)
            : ArtworkInformation::defaults();

        return [
            ...ArtworkInformation::formValues($configuration),
            'title' => $artwork->getAttribute('title'),
            'slug' => $artwork->getAttribute('slug'),
            'artwork_category_id' => $artwork->getAttribute('artwork_category_id'),
            'medium' => $artwork->getAttribute('medium'),
            'dimension_height' => $dimensions['height'],
            'dimension_width' => $dimensions['width'],
            'dimension_depth' => $dimensions['depth'],
            'dimension_unit' => $dimensions['unit'],
            'description' => $artwork->getAttribute('description'),
            'description_enabled' => (bool) $artwork->getAttribute('description_enabled'),
            'primary_media_asset_id' => $primary?->getAttribute('media_asset_id'),
            'artwork_date' => ArtworkDate::fromArtwork($artwork),
        ];
    }

    /** @return list<mixed> */
    public function schema(bool $includeGalleryAssignment = false, bool $creating = false, bool $autosave = false, bool $primaryReadOnly = false, ?Closure $onPrimaryMediaChanged = null, ?int $positionCount = null, bool $positionEditable = true, ?Closure $onPositionChanged = null, ?Closure $positionSuggestion = null, bool $compact = false, ?Closure $titleSuggestion = null): array
    {
        $slug = TextInput::make('slug')
            ->label(AdminHelp::label(
                'Public URL slug',
                'Artwork public page address',
                'The final part of the Artwork page address, for example /artworks/abseitig. A new Artwork gets a slug from its title automatically if left blank. Each slug must be unique and cannot be changed after the first publication.',
            ))
            ->required(! $creating)
            ->maxLength(180)
            ->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/');
        if ($creating) {
            $slug->unique('artworks', 'slug');
        }

        $material = self::materialField(
            'Choose a saved material or enter a new name. New names are added when the Artwork is saved.',
        );
        if ($positionCount === null) {
            $material->columnSpanFull();
        }

        $dateControl = AdminPartialDateControl::make(
            liveUpdates: $creating,
        )
            ->rule(static fn (): Closure => static function (string $attribute, mixed $value, Closure $fail): void {
                try {
                    ArtworkDate::normalize($value);
                } catch (ValidationException $exception) {
                    $fail($exception->getMessage());
                }
            })
            ->columnSpanFull();

        if ($creating) {
            $dateControl->live();
        }

        if ($compact) {
            // Reuse the canonical Storage thumbnail/filename presentation.
            // The Stage queue owns the ID: this disabled picker never loads
            // options or submits a second media-assignment state.
            $primaryMedia = MediaAssetSelect::makeId(
                'primary_media_asset_id',
                'Media file',
                allowedMimeTypes: MediaTypePolicy::VISUAL_MIME_TYPES,
            )
                ->placeholder(__('No primary media'))
                ->disabled()
                ->dehydrated(false)
                ->selectablePlaceholder(false)
                ->columnSpanFull();
        } else {
            $primaryMedia = MediaAssetSelect::makeId(
                'primary_media_asset_id',
                'Media file',
                allowedMimeTypes: MediaTypePolicy::VISUAL_MIME_TYPES,
            )
                ->placeholder(__('No primary media'))
                ->nullable()
                ->disabled($primaryReadOnly)
                ->selectablePlaceholder(! $primaryReadOnly)
                ->extraFieldWrapperAttributes($primaryReadOnly ? [
                    'title' => $creating
                        ? 'This Media File belongs to the selected Gallery Stage item.'
                        : 'Unpublish this Artwork before changing or removing its primary Media File.',
                ] : [], merge: true)
                ->live()
                ->afterStateUpdated(static function (mixed $state) use ($onPrimaryMediaChanged): void {
                    // On Edit, persist only through the audited primary owner.
                    if ($onPrimaryMediaChanged instanceof Closure) {
                        $onPrimaryMediaChanged(filled($state) ? (int) $state : null);
                    }
                })
                ->columnSpanFull();
        }

        $position = $positionCount !== null
            ? $this->positionControl($positionCount, $positionEditable, $onPositionChanged)
            : null;
        if ($creating && $position !== null && $positionSuggestion instanceof Closure) {
            // The automatic rank is a grey hint, never a submitted manual
            // position. Only typing a number switches to explicit placement.
            $position->placeholder(static fn (callable $get): string => (string) $positionSuggestion($get));
        }

        return [
            // The Stage uses two immediate columns within its own editor pane;
            // ordinary Add/Edit Artwork retains its existing responsive schema.
            Grid::make($compact ? ['default' => 2] : ['md' => 2])
                ->schema([
                    TextInput::make('title')
                        ->required(! $creating)
                        ->maxLength(240)
                        ->placeholder($compact ? $titleSuggestion : null)
                        ->live(onBlur: true)
                        ->afterStateUpdated(function (?string $state, callable $set, callable $get) use ($compact): void {
                            if (! $compact && blank($get('slug')) && filled($state)) {
                                $set('slug', Str::slug($state));
                            }
                        }),
                    ...($compact ? [$dateControl->columnSpan(1)] : [$slug]),
                    ...($includeGalleryAssignment ? [
                        Select::make('artwork_category_id')
                            ->label('Gallery')
                            ->options(static fn (): array => ArtworkCategory::query()->orderBy('name')->pluck('name', 'id')->all())
                            ->required()
                            ->searchable()
                            ->preload()
                            ->columnSpanFull(),
                    ] : []),
                    ...($compact ? [] : [$primaryMedia]),
                    ...($compact ? [] : [
                        $dateControl,
                    ]),

                    // Creating, including Stage, presents Position before Material.
                    // Existing Edit dialogs retain their established order.
                    ...($creating && $position !== null
                        ? [$position, $material]
                        : [$material, ...($position !== null ? [$position] : [])]),

                    AdminDimensionsControl::make(),
                    ...($compact ? [$primaryMedia] : []),

                    // Add and Edit share the same persisted visibility and
                    // collapsible description panel. Stage remains compact.
                    ...($compact ? [] : [AdminPanelControl::make(
                        'Description',
                        'description_enabled',
                        AdminRichText::schema(
                            'description', 'Description', 10000,
                            hideLabel: true,
                            panelEmbedded: true,
                        ),
                        collapsible: true,
                        bodyColumns: ['default' => 1],
                        defaultEnabled: $creating ? true : null,
                        saveDisabledValues: $creating,
                    )]),

                    ...(! $creating ? [$this->individualInformationPanel()] : []),
                ]),
            ...($creating && $positionCount !== null ? [
                // Transient form intent only: never store a second ranking.
                Hidden::make('position_explicit')->default(false),
            ] : []),
        ];
    }

    /** One individually enabled override panel on the same Artwork edit path. */
    private function individualInformationPanel(): Group
    {
        $fields = [];
        foreach (ArtworkInformation::FIELDS as $field => $fieldLabel) {
            $fields[] = AdminControl::checkbox('info_'.$field, $fieldLabel)->live();
        }

        return AdminPanelControl::make(
            'Show Information',
            'info_enabled',
            $fields,
        );
    }

    /**
     * Position is an explicit user mutation, not data to reapply whenever an
     * unrelated Artwork field autosaves while the ranked list changes.
     */
    private function positionControl(int $count, bool $editable, ?Closure $onPositionChanged): TextInput
    {
        $field = TextInput::make('position')
            ->label('Position')
            ->numeric()
            ->integer()
            ->minValue(1)
            ->maxValue(max(1, $count))
            ->required(false)
            ->disabled(! $editable);

        if ($onPositionChanged instanceof Closure) {
            $field->live(onBlur: true)->afterStateUpdated($onPositionChanged);
        }

        return $field;
    }

    /**
     * Persist one primary Media File selection using the existing audited
     * primary-usage owner. Storage originals are never overwritten or deleted.
     */
    public function changePrimaryMedia(Artwork $artwork, ?int $assetId): bool
    {
        $artwork = Artwork::query()->findOrFail($artwork->getKey());
        $primary = $artwork->artworkMedia()->where('role', 'primary')->first();
        $currentId = $primary === null ? null : (int) $primary->getAttribute('media_asset_id');
        if ($currentId === $assetId) {
            return false;
        }

        if ((string) $artwork->getAttribute('state') !== 'draft') {
            throw ValidationException::withMessages([
                'primary_media_asset_id' => 'Unpublish this Artwork before changing or removing its primary Media File.',
            ]);
        }

        $service = app(ArtworkPrimaryMediaService::class);
        if ($assetId === null) {
            return $service->detachPrimary($artwork);
        }

        /** @var MediaAsset $asset */
        $asset = MediaAsset::query()->findOrFail($assetId);
        if ($primary === null) {
            $service->attachAsset($artwork, $asset);
        } else {
            $service->replaceAsset($artwork, $asset);
        }

        return true;
    }

    /** @param array<string, mixed> $data */
    public function save(Artwork $artwork, array $data, bool $allowGalleryAssignment = false, bool $savePrimaryMedia = true): bool
    {
        // Services below persist fresh models rather than updating the caller's
        // instance. Compare against persisted state, including on repeated saves.
        $artwork = Artwork::query()->findOrFail($artwork->getKey());
        $currentPrimary = $artwork->artworkMedia()->where('role', 'primary')->first();
        $currentAssetId = $currentPrimary === null ? 0 : (int) $currentPrimary->getAttribute('media_asset_id');
        $before = [
            'artwork' => $artwork->getAttributes(),
            'primary_media_asset_id' => $currentAssetId,
        ];
        $assetId = (int) ($data['primary_media_asset_id'] ?? 0);
        $currentGalleryId = $artwork->getAttribute('artwork_category_id');
        $currentGalleryId = $currentGalleryId === null ? null : (int) $currentGalleryId;
        $requestedGalleryId = $allowGalleryAssignment && filled($data['artwork_category_id'] ?? null)
            ? (int) $data['artwork_category_id']
            : ($allowGalleryAssignment ? null : $currentGalleryId);

        DB::transaction(function () use ($artwork, $data, $assetId, $currentGalleryId, $requestedGalleryId, $allowGalleryAssignment, $savePrimaryMedia): void {
            if ($allowGalleryAssignment && $requestedGalleryId !== $currentGalleryId) {
                $assignments = app(ArtworkGalleryAssignmentService::class);
                if ($requestedGalleryId === null) {
                    throw ValidationException::withMessages([
                        'artwork_category_id' => 'Choose a Gallery for this Artwork.',
                    ]);
                }

                /** @var ArtworkCategory $gallery */
                $gallery = ArtworkCategory::query()->findOrFail($requestedGalleryId);
                $assignments->reassign($artwork, $gallery);
            }

            app(ArtworkDraftService::class)->update(
                $artwork,
                $this->normalizeArtworkFormData($data, $requestedGalleryId, $artwork),
            );

            if ($savePrimaryMedia && array_key_exists('primary_media_asset_id', $data)) {
                $this->changePrimaryMedia($artwork, $assetId > 0 ? $assetId : null);
            }

        });

        /** @var Artwork $freshArtwork */
        $freshArtwork = Artwork::query()->findOrFail($artwork->getKey());
        $freshPrimary = $freshArtwork->artworkMedia()->where('role', 'primary')->first();
        $after = [
            'artwork' => $freshArtwork->getAttributes(),
            'primary_media_asset_id' => $freshPrimary === null ? 0 : (int) $freshPrimary->getAttribute('media_asset_id'),
        ];

        return $before !== $after;
    }

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function normalizeArtworkFormData(array $data, ?int $galleryId, ?Artwork $original = null): array
    {
        $data['artwork_category_id'] = $galleryId;
        if ($galleryId !== null && array_key_exists('info_enabled', $data)) {
            /** @var ArtworkCategory $gallery */
            $gallery = ArtworkCategory::query()->findOrFail($galleryId);
            $data['artwork_information_override'] = ArtworkInformation::individualFromForm($data, $gallery, $original);
        }
        foreach (['info_enabled', ...array_map(
            static fn (string $field): string => 'info_'.$field,
            array_keys(ArtworkInformation::FIELDS),
        )] as $field) {
            unset($data[$field]);
        }
        $data = array_merge($data, ArtworkDate::normalize($data['artwork_date'] ?? null));
        unset($data['artwork_date']);
        $data['medium'] = filled($data['medium'] ?? null) ? trim((string) $data['medium']) : null;
        $structuredDimensions = filled($data['dimension_height'] ?? null)
            || filled($data['dimension_width'] ?? null)
            || filled($data['dimension_depth'] ?? null);
        $legacyDimensions = $original === null
            ? null
            : ArtworkDimensions::split((string) ($original->getAttribute('dimensions') ?? ''))['custom'];

        // No separate custom-dimensions column exists. Preserve historical
        // freeform text when the new numeric controls are untouched; never
        // erase saved artist data as a side-effect of editing another field.
        $data['dimensions'] = ! $structuredDimensions && $legacyDimensions !== null
            ? $legacyDimensions
            : ArtworkDimensions::compose(
                $data['dimension_height'] ?? null,
                $data['dimension_width'] ?? null,
                $data['dimension_depth'] ?? null,
                $data['dimension_unit'] ?? null,
                null,
            );

        foreach ([
            'dimension_height',
            'dimension_width',
            'dimension_depth',
            'dimension_unit',
            'primary_media_asset_id',
            'primary_upload',
        ] as $field) {
            unset($data[$field]);
        }

        return $data;
    }
}
