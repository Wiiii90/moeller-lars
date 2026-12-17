<?php

namespace App\Filament\Pages\Concerns;

use App\Domain\Admin\AdminAutoPublishPreferences;
use App\Domain\Content\CustomPageComponentPageService;
use App\Domain\Content\LayoutColumnWidths;
use App\Domain\Content\SitePageHeading;
use App\Domain\Content\VideoPlaybackPolicy;
use App\Domain\Media\MediaTypePolicy;
use App\Filament\Support\AdminHelp;
use App\Filament\Support\AdminRichText;
use App\Filament\Support\Controls\AdminControl;
use App\Filament\Support\Controls\AdminPanelControl;
use App\Filament\Support\MediaAssetSelect;
use App\Filament\Support\VideoPlaybackFields;
use App\Models\CustomPageSetting;
use Closure;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Validation\ValidationException;

trait CustomPageWorkspaceForms
{
    /** @param array<string,mixed> $layout
     * @return array<string,int>
     */
    private function layoutWidthData(array $layout): array
    {
        $data = [];
        foreach (LayoutColumnWidths::forBlock($layout) as $index => $width) {
            $data['column_width_'.($index + 1)] = $width;
        }

        return $data;
    }

    /** @return list<mixed> */
    private function layoutWidthInputs(): array
    {
        $inputs = [];
        for ($number = 1; $number <= 4; $number++) {
            $index = $number - 1;
            $inputs[] = TextInput::make('column_width_'.$number)
                ->label('Column '.$number.' width')
                ->integer()
                ->minValue(LayoutColumnWidths::MIN_PERCENT)
                ->maxValue(100)
                ->suffix('%')
                ->live(onBlur: true)
                ->visible(fn (Get $get): bool => $number <= (int) $get('columns'))
                ->afterStateUpdated(fn (mixed $state, Get $get, Set $set) => $this->rebalanceLayoutWidthInput($index, $state, $get, $set));
        }

        return $inputs;
    }

    private function rebalanceLayoutWidthInput(int $index, mixed $state, Get $get, Set $set): void
    {
        $count = max(1, min(4, (int) $get('columns')));
        $values = [];
        for ($number = 1; $number <= $count; $number++) {
            $values[] = (int) ($get('column_width_'.$number) ?? (int) (100 / $count));
        }
        $balanced = LayoutColumnWidths::rebalance(
            LayoutColumnWidths::resize($values, $count), $index, (int) $state,
        );
        foreach ($balanced as $number => $width) {
            $set('column_width_'.($number + 1), $width);
        }
    }

    private function onLayoutColumnsChanged(mixed $value, Get $get, Set $set): void
    {
        $previous = [];
        for ($number = 1; $number <= 4; $number++) {
            $width = $get('column_width_'.$number);
            if (is_numeric($width)) {
                $previous[] = (int) $width;
            }
        }
        foreach (LayoutColumnWidths::resize($previous ?: [100], (int) $value) as $index => $width) {
            $set('column_width_'.($index + 1), $width);
        }
    }

    /** @param array<string,mixed> $data
     * @param  array<string,mixed>|null  $existing
     * @return list<int>
     */
    private function editorColumnWidths(array $data, ?array $existing, int $columns): array
    {
        $fallback = LayoutColumnWidths::resize(
            LayoutColumnWidths::forBlock($existing ?? ['columns' => $columns]),
            $columns,
        );
        $widths = [];
        for ($number = 1; $number <= $columns; $number++) {
            $value = $data['column_width_'.$number] ?? $fallback[$number - 1];
            if (filter_var($value, FILTER_VALIDATE_INT) === false) {
                throw ValidationException::withMessages([
                    'column_width_'.$number => 'Choose a whole number percentage.',
                ]);
            }
            $widths[] = (int) $value;
        }

        return LayoutColumnWidths::validated($widths, $columns);
    }

    public function customStageSelectedForm(Schema $schema): Schema
    {
        return $schema
            ->components($this->componentEditorSchema(stage: true, selected: true))
            ->statePath('customStageSelectedData');
    }

    public function customStageNewForm(Schema $schema): Schema
    {
        return $schema
            ->components($this->componentEditorSchema(stage: true))
            ->statePath('customStageNewData');
    }

    /** @return array<string,mixed> */
    private function defaultCustomStageNew(): array
    {
        return [
            'type' => 'text',
            'publication_state' => 'unpublished',
            'text_enabled' => true,
            'body' => '',
            'layout_area_id' => 'root',
            'layout_divider_before' => 'none',
            'layout_mode' => 'rows',
            'columns' => 2,
            'rows' => 1,
            'column_layout' => 'equal',
            'gap' => 'medium',
            'column_width_1' => 50,
            'column_width_2' => 50,
            'column_width_3' => 25,
            'column_width_4' => 25,
            'name' => '',
            ...CustomPageSetting::emptySpaceDimensions([]),
            'media_asset_id' => null,
            'image_scale_percent' => CustomPageSetting::DEFAULT_IMAGE_SCALE_PERCENT,
            'image_alignment' => 'left',
            'video_controls_enabled' => true,

        ];
    }

    /** @return list<mixed> */
    private function componentEditorSchema(?Closure $onTypeChange = null, ?Closure $onImageChange = null, ?Closure $onContactChange = null, bool $stage = false, bool $selected = false): array
    {
        $creating = ! $selected && $onTypeChange === null;
        $typeField = Select::make('type')
            ->label('Component')
            ->options(function (Get $get) use ($creating): array {
                $options = array_map('__', self::COMPONENT_LABELS);
                if ($creating) {
                    $result = [];
                    $referenceTypes = app(CustomPageComponentPageService::class)->referenceTypes();
                    foreach ($options as $type => $label) {
                        $result[$type] = $label;
                        if (in_array($type, $referenceTypes, true)) {
                            $result['reference:'.$type] = $label.'*';
                        }
                    }

                    return $result;
                }
                if (filled($get('reference_page_id')) && isset($options[$get('type')])) {
                    $options[$get('type')] .= '*';
                }

                return $options;
            })
            ->required()
            ->disabled($selected)
            ->dehydrated(! $selected)
            ->live()
            ->afterStateUpdated(
                $onTypeChange ?? function (Select $component, Set $set): void {
                    $set('reference_page_id', null);
                    $set('copy_from_page_id', null);
                    $component->getContainer()->getComponent('dynamicComponentFields')->getChildSchema()->fill();
                }
            );

        // Name is the single editorial and public heading identity.
        // Publication is controlled by the existing row/modal Action.
        $nameField = AdminControl::text('name', 'Name')
            ->maxLength(160)
            ->placeholder(fn (Get $get): string => self::COMPONENT_LABELS[str_replace('reference:', '', (string) ($get('type') ?? ''))] ?? 'Component');
        if ($stage) {
            $nameField->live(debounce: 300);
        }

        $dynamicFields = Grid::make()
            ->columns(['default' => 1, 'sm' => 2])
            ->schema(fn (Get $get): array => [
                ...$this->componentTypeFields((string) $get('type'), $onImageChange, $onContactChange, $stage, ! $creating, filled($get('reference_page_id'))),
            ])
            ->key('dynamicComponentFields')
            ->columnSpanFull();

        return [
            Grid::make()
                ->columns(['default' => 1, 'sm' => 2])
                ->schema(fn (Get $get): array => [
                    $nameField,
                    Select::make('layout_area_id')
                        ->label('Placement')
                        ->options(fn (): array => $this->componentPlacementOptions())
                        ->default('root')
                        ->formatStateUsing(static fn (mixed $state): mixed => $state === null || $state === '' ? 'root' : $state)
                        ->selectablePlaceholder(false)
                        ->visible(fn (Get $get): bool => $get('type') !== 'layout')
                        ->live(condition: $stage)
                        ->nullable(),
                    $typeField,
                    Select::make('layout_divider_before')
                        ->label('Separator above')
                        ->options(['none' => 'None', ...self::DIVIDER_LABELS])
                        ->default('none'),
                    Select::make('layout_mode')
                        ->label('Arrangement')
                        ->options(['rows' => 'Aligned rows', 'columns' => 'Independent columns'])
                        ->default('rows')
                        ->live()
                        ->visible(fn (Get $get): bool => $get('type') === 'layout')
                        ->afterStateUpdated(function (mixed $state, Set $set): void {
                            if ($state === 'columns') {
                                $set('rows', 1);
                            }
                        }),
                    $dynamicFields,
                ]),
        ];
    }

    /** @return list<mixed> */
    private function componentTypeFields(string $type, ?Closure $onImageChange = null, ?Closure $onContactChange = null, bool $stage = false, bool $editHeading = false, bool $existingReference = false): array
    {
        $reference = str_starts_with($type, 'reference:') || $existingReference;
        $type = str_replace('reference:', '', $type);
        if ($reference && in_array($type, CustomPageSetting::EMBEDDED_COMPONENT_TYPES, true)) {
            return [
                AdminControl::select('reference_page_id', 'Page')
                    ->options(fn (): array => app(CustomPageComponentPageService::class)->sourceOptions($type))
                    ->placeholder('Choose Page')->required()->live(condition: $stage)->columnSpanFull(),
                ...($editHeading ? [$this->componentHeadingPanel()] : []),
            ];
        }

        return match ($type) {
            'image', 'video' => [
                $this->mediaSelectField($onImageChange, $type, $stage),
                TextInput::make('image_scale_percent')
                    ->label('Media size')
                    ->numeric()
                    ->rules(['integer'])
                    ->minValue(CustomPageSetting::MIN_IMAGE_SCALE_PERCENT)
                    ->maxValue(CustomPageSetting::MAX_IMAGE_SCALE_PERCENT)
                    ->step(1)
                    ->suffix('%')
                    ->default(CustomPageSetting::DEFAULT_IMAGE_SCALE_PERCENT)
                    ->required(),
                Select::make('image_alignment')
                    ->label('Image alignment')
                    ->options(['left' => __('Left'), 'center' => __('Center'), 'right' => __('Right')])
                    ->default('left')
                    ->required(),
                ...($type === 'video' ? [
                    Toggle::make('video_controls_enabled')->label('Show video playback controls')->default(true),
                    VideoPlaybackFields::overrides(),
                ] : []),
                ...($editHeading ? [$this->componentHeadingPanel()] : []),
            ],
            'empty_space' => [
                AdminControl::number('height', 'Height')
                    ->integer()
                    ->minValue(1)
                    ->maxValue(fn (Get $get): int => CustomPageSetting::SPACE_HEIGHT_LIMITS[(string) $get('unit')]
                        ?? CustomPageSetting::SPACE_HEIGHT_LIMITS[CustomPageSetting::DEFAULT_SPACE_UNIT])
                    ->default(CustomPageSetting::DEFAULT_SPACE_HEIGHT)
                    ->validationMessages([
                        'required' => 'Enter a height.',
                        'numeric' => fn (Get $get): string => CustomPageSetting::emptySpaceHeightMessage((string) $get('unit')),
                        'integer' => fn (Get $get): string => CustomPageSetting::emptySpaceHeightMessage((string) $get('unit')),
                        'min' => fn (Get $get): string => CustomPageSetting::emptySpaceHeightMessage((string) $get('unit')),
                        'max' => fn (Get $get): string => CustomPageSetting::emptySpaceHeightMessage((string) $get('unit')),
                    ])
                    ->required()
                    ->live(onBlur: true, condition: $stage),
                AdminControl::select('unit')
                    ->label(AdminHelp::label('Unit', 'Space unit help',
                        'px: Fixed height in CSS pixels. vh: Relative to the viewport height; 25 vh is one quarter of the browser viewport height.'))
                    ->options(['px' => 'px', 'vh' => 'vh'])
                    ->default(CustomPageSetting::DEFAULT_SPACE_UNIT)
                    ->required()
                    ->live(condition: $stage),
            ],
            'layout' => [
                Select::make('rows')->label('Rows')->options(array_combine(
                    range(1, 12), array_map('strval', range(1, 12)),
                ))->default(1)->disabled(fn (Get $get): bool => $get('layout_mode') === 'columns'),
                Select::make('columns')->label('Columns')->options([
                    1 => '1', 2 => '2', 3 => '3', 4 => '4',
                ])->default(2)->live()
                    ->afterStateUpdated(fn (mixed $state, Get $get, Set $set) => $this->onLayoutColumnsChanged($state, $get, $set)),
                Grid::make()->columns(fn (Get $get): int => max(1, min(4, (int) $get('columns'))))
                    ->schema($this->layoutWidthInputs())
                    ->columnSpanFull(),
            ],
            'gallery', 'hero_artworks', 'exhibitions', 'blog' => [
                // The copy choice is a creation instruction, not a saved
                // component setting or a permanent connection to the source.
                ...(! $editHeading ? [
                    AdminControl::select('copy_from_page_id', 'Copy from Existing Page')
                        ->options(fn (): array => app(CustomPageComponentPageService::class)->sourceOptions($type))
                        ->visible(fn (): bool => app(CustomPageComponentPageService::class)->sourceOptions($type) !== [])
                        ->placeholder('None')->selectablePlaceholder(true)->nullable()->columnSpanFull(),
                ] : []),
                ...($editHeading ? [$this->componentHeadingPanel()] : []),
            ],
            'text' => [
                ...($editHeading ? [$this->componentHeadingPanel()] : []),
                AdminPanelControl::make(
                    'Text Editor',
                    'text_enabled',
                    AdminRichText::schema(
                        'body', 'Text Editor', null,
                        allowEmbeddedMedia: true,
                        hideLabel: true,
                        stageCompact: $stage,
                        panelEmbedded: true,
                        previewLive: $stage,
                    ),
                    collapsible: true,
                    bodyColumns: ['default' => 1],
                    defaultEnabled: true,
                ),
            ],
            'contact' => [
                ...($editHeading ? [$this->componentHeadingPanel($onContactChange)] : []),
                $this->contactEditorField(
                    Toggle::make('contact_form_enabled')->label('Contact Form')
                        ->default(true)->live(),
                    'contact_form_enabled', $onContactChange,
                ),
            ],
            default => [],
        };
    }

    /** Edit/Selected override only; New/Add inherit the Custom Page default.
     * Name supplies the heading text. Alignment and Divider use the same
     * responsive two-field panel row as the Page heading settings.
     */
    private function componentHeadingPanel(?Closure $onContactChange = null): Group
    {
        $alignment = AdminControl::select('heading_alignment', 'Alignment')
            ->options(SitePageHeading::ALIGNMENTS)
            ->default($this->settings()->componentHeadingAlignment())
            ->native()->live();
        $divider = AdminControl::select('heading_divider', 'Divider')
            ->options(SitePageHeading::DIVIDERS)
            ->default($this->settings()->componentHeadingDivider())
            ->native()->live();

        if ($onContactChange !== null) {
            $alignment->afterStateUpdated(
                fn (mixed $state) => $onContactChange('heading_alignment', $state),
            );
            $divider->afterStateUpdated(
                fn (mixed $state) => $onContactChange('heading_divider', $state),
            );
        }

        return AdminPanelControl::make(
            'Override heading', 'heading_enabled',
            [AdminPanelControl::inlineFields([$alignment, $divider])],
            $onContactChange === null ? null : fn (mixed $state) => $onContactChange('heading_enabled', (bool) $state),
            collapsible: true,
            bodyColumns: ['default' => 1],
        );
    }

    /** @param array<string,mixed>|null $existing */
    private function componentHeadingOverride(array $data, ?array $existing): ?bool
    {
        if ($existing === null) {
            return null;
        }
        $old = $this->settings()->componentHeadingOverride($existing);
        if (! array_key_exists('heading_enabled', $data)) {
            return $old;
        }
        $requested = (bool) $data['heading_enabled'];
        // The UI switch represents an explicit individual override, not the
        // current global visibility. Keep old explicit hidden values when
        // editing unrelated fields, but a newly disabled override inherits.
        if ($requested) {
            return true;
        }

        return $old === false ? false : null;
    }

    /** @param array<string,mixed> $data
     * @param  array<string,mixed>|null  $existing
     * @return array<string,string>
     */
    private function componentHeadingAppearancePayload(array $data, ?array $existing): array
    {
        if ($existing === null) {
            return []; // New/Add always inherit the Custom Page defaults.
        }

        if ($this->componentHeadingOverride($data, $existing) !== true) {
            return []; // Inherit both style values when no local heading override.
        }

        $settings = $this->settings();
        $spec = [
            'heading_alignment' => [SitePageHeading::ALIGNMENTS, $settings->componentHeadingAlignment()],
            'heading_divider' => [SitePageHeading::DIVIDERS, $settings->componentHeadingDivider()],
        ];
        $attributes = [];
        foreach ($spec as $field => [$options, $default]) {
            $requested = $data[$field] ?? ($existing[$field] ?? $default);
            if (! is_string($requested) || ! array_key_exists($requested, $options)) {
                throw ValidationException::withMessages([
                    $field => 'Choose a supported heading appearance.',
                ]);
            }
            // Persist an explicit style even when it equals the global
            // default today. Future global changes must not override it.
            $attributes[$field] = $requested;
        }

        return $attributes;
    }

    /**
     * Contact controls are Filament/Livewire state, not reliable native DOM
     * change events on the modal window. Persist their changed value through
     * one canonical per-field callback; create dialogs keep draft form state.
     */
    private function contactEditorField(mixed $field, string $key, ?Closure $save, bool $blur = false): mixed
    {
        if ($save === null) {
            return $field;
        }
        if ($blur) {
            $field->live(onBlur: true);
        } else {
            $field->live();
        }

        return $field->afterStateUpdated(static fn (mixed $state) => $save($key, $state));
    }

    /** @return array<string, string> */
    /** @param list<array<string,mixed>>|null $blocks */
    public function layoutAreaOptions(?array $blocks = null): array
    {
        $options = [];
        $document = $blocks ?? $this->settings()->components();
        foreach ($document as $block) {
            if (($block['type'] ?? null) !== 'layout') {
                continue;
            }
            $name = CustomPageSetting::layoutLabel($block, $document);
            $options['before:'.$block['id']] = 'Before '.$name.' (full width)';
            foreach ($block['areas'] ?? [] as $index => $area) {
                if (is_array($area) && is_string($area['id'] ?? null)) {
                    $options[$area['id']] = 'Inside '.$name.': Area '.($index + 1);
                }
            }
            $options['after:'.$block['id']] = 'After '.$name.' (full width)';
        }

        return $options;
    }

    /** @return array<string,string> */
    public function componentPlacementOptions(?array $blocks = null): array
    {
        return ['root' => 'Full width', ...$this->layoutAreaOptions($blocks)];
    }

    public function hasLayoutComponents(?array $blocks = null): bool
    {
        foreach ($blocks ?? $this->settings()->components() as $block) {
            if (($block['type'] ?? null) === 'layout') {
                return true;
            }
        }

        return false;
    }

    private function mediaSelectField(?Closure $onImageChange, string $type, bool $stage = false): Select
    {
        $allowed = $type === 'video' ? MediaTypePolicy::VIDEO_MIME_TYPES : MediaTypePolicy::IMAGE_MIME_TYPES;
        $label = $type === 'video' ? 'Video from Storage' : 'Image from Storage';
        $field = MediaAssetSelect::makeId('media_asset_id', $label, allowedMimeTypes: $allowed)
            ->required();

        // Searchable Filament selects update their Livewire state without a
        // reliable native change event on the surrounding Edit dialog.
        // Persist only on an actual field update; the existing action remains
        // the owner of the other component fields.
        if ($onImageChange !== null) {
            $field->live()->afterStateUpdated($onImageChange);
        } elseif ($stage) {
            $field->live();
        }

        return $field;
    }

    /** @param array<string,mixed> $block */
    private function componentEditorData(array $block): array
    {
        $data = [
            ...$block,
            'name' => $block['name'] ?? ($block['title'] ?? ''),
            'layout_area_id' => $block['layout_area_id'] ?? 'root',
            'heading_enabled' => $this->settings()->componentHeadingOverride($block) === true,
            'heading_alignment' => $this->settings()->componentHeadingAlignmentFor($block),
            'heading_divider' => $this->settings()->componentHeadingDividerFor($block),
            'text_enabled' => filled($block['body'] ?? null),
            'publication_state' => CustomPageSetting::componentPublished($block) ? 'published' : 'unpublished',
        ];
        if (in_array($block['type'] ?? null, CustomPageSetting::MEDIA_COMPONENT_TYPES, true)) {
            $data['image_scale_percent'] = CustomPageSetting::imageScalePercent($block);
            $data['image_alignment'] = CustomPageSetting::imageAlignment($block);
            $data['video_controls_enabled'] = CustomPageSetting::videoControls($block);
        }
        if (($block['type'] ?? null) === 'layout') {
            $data += $this->layoutWidthData($block);
        }
        if (($block['type'] ?? null) === 'contact') {
            $children = collect((new CustomPageSetting)->contactChildren($block))->keyBy('type');
            $form = $children->get('contact_form');
            $data['contact_form_enabled'] = is_array($form) && CustomPageSetting::contactChildPublished($form);
        }

        return $data;
    }

    /** @return array<string,mixed> */
    private function componentPayload(array $data, ?array $existing = null): array
    {
        $choice = $data['type'] ?? null;
        $reference = (is_string($choice) && str_starts_with($choice, 'reference:'))
            || ($existing !== null && CustomPageComponentPageService::isReference($existing));
        $type = is_string($choice) ? str_replace('reference:', '', $choice) : null;
        if (! is_string($type) || ! array_key_exists($type, self::COMPONENT_LABELS)) {
            throw ValidationException::withMessages(['type' => 'Choose a supported component type.']);
        }
        $published = $existing !== null
            ? CustomPageSetting::componentPublished($existing)
            : (($data['publication_state'] ?? (app(AdminAutoPublishPreferences::class)
                ->enabled(AdminAutoPublishPreferences::CUSTOM_PAGE) ? 'published' : 'unpublished')) === 'published');

        $payload = match ($type) {
            'image', 'video' => [
                'type' => $type,
                'published' => $published,
                'media_asset_id' => is_numeric($data['media_asset_id'] ?? null) ? (int) $data['media_asset_id'] : null,
                'image_decorative' => (bool) ($data['image_decorative'] ?? ($existing['image_decorative'] ?? false)),
                ...$this->imageAlignmentPayload($data, $existing),
                ...($type === 'video' ? [
                    ...$this->videoControlsPayload($data, $existing),
                    ...array_filter(VideoPlaybackPolicy::input([...($existing ?? []), ...$data], nullable: true), static fn ($value) => $value !== null),
                ] : []),
                ...$this->imageScalePayload($data, $existing),
            ],
            'layout' => CustomPageSetting::layoutBlock(
                $published,
                (int) ($data['columns'] ?? 2),
                ($data['layout_mode'] ?? ($existing['layout_mode'] ?? 'rows')) === 'columns' ? 1 : (int) ($data['rows'] ?? 1),
                (string) ($data['gap'] ?? 'medium'),
                $existing,
                (string) ($data['column_layout'] ?? ($existing['column_layout'] ?? 'equal')),
                (string) ($data['layout_mode'] ?? ($existing['layout_mode'] ?? 'rows')),
                $this->editorColumnWidths($data, $existing, (int) ($data['columns'] ?? 2)),
                (string) ($data['name'] ?? ($existing['name'] ?? '')),
            ),
            'gallery' => [
                'type' => 'gallery',
                'published' => $published,
                'page_id' => is_numeric($data['page_id'] ?? ($existing['page_id'] ?? null))
                    ? (int) ($data['page_id'] ?? $existing['page_id']) : null,
            ],
            'hero_artworks', 'exhibitions', 'blog' => [
                'type' => $type,
                'published' => $published,
                'page_id' => is_numeric($data['page_id'] ?? ($existing['page_id'] ?? null))
                    ? (int) ($data['page_id'] ?? $existing['page_id']) : null,
            ],
            'text' => [
                'type' => 'text',
                'published' => $published,
                'body' => ($data['text_enabled'] ?? true)
                    ? ($data['body'] ?? ($existing['body'] ?? null)) : null,
            ],
            'empty_space' => ['type' => 'empty_space', 'published' => $published,
                ...CustomPageSetting::emptySpaceDimensions([
                    'height' => array_key_exists('height', $data) ? $data['height'] : ($existing['height'] ?? CustomPageSetting::DEFAULT_SPACE_HEIGHT),
                    'unit' => array_key_exists('unit', $data) ? $data['unit'] : ($existing['unit'] ?? CustomPageSetting::DEFAULT_SPACE_UNIT),
                ]),
            ],
            'contact' => $this->contactComponentPayload($data, $published, $existing),
        };

        if ($reference && in_array($type, CustomPageSetting::EMBEDDED_COMPONENT_TYPES, true)) {
            $id = filter_var($data['reference_page_id'] ?? ($existing['reference_page_id'] ?? null), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id === false) {
                throw ValidationException::withMessages(['reference_page_id' => 'Choose an existing Page.']);
            }
            unset($payload['page_id']);
            $payload['reference_page_id'] = $id;
        }

        if (! in_array($type, ['layout', 'empty_space'], true)) {
            $headingOverride = $this->componentHeadingOverride($data, $existing);
            if ($headingOverride !== null) {
                $payload['heading_enabled'] = $headingOverride;
            }
            $payload = [...$payload, ...$this->componentHeadingAppearancePayload($data, $existing)];
        }

        if ($type !== 'layout') {
            $name = trim((string) ($data['name'] ?? ($existing['name'] ?? '')));
            if (mb_strlen($name) > 160) {
                throw ValidationException::withMessages(['name' => 'Component name must not exceed 160 characters.']);
            }
            if ($name !== '') {
                $payload['name'] = $name;
            }
        }

        if ($type !== 'layout' && is_string($data['layout_area_id'] ?? null)
            && ! in_array($data['layout_area_id'], ['', 'root'], true)
            && ! preg_match('/^(before|after):[a-z0-9-]{8,64}$/i', $data['layout_area_id'])) {
            $payload['layout_area_id'] = $data['layout_area_id'];
        }
        if (is_string($data['layout_divider_before'] ?? null)
            && $data['layout_divider_before'] !== 'none') {
            $payload['layout_divider_before'] = $data['layout_divider_before'];
        }

        return $payload;
    }

    /** Relative position is a form instruction, not a persisted Layout Area. */
    private function componentPlacement(array $data): ?string
    {
        $value = $data['layout_area_id'] ?? null;

        return ($data['type'] ?? null) !== 'layout'
            && is_string($value)
            && preg_match('/^(before|after):[a-z0-9-]{8,64}$/i', $value)
            ? $value : null;
    }

    /** Left is implicit to preserve the historical image representation. */
    private function imageAlignmentPayload(array $data, ?array $existing): array
    {
        $alignment = $data['image_alignment'] ?? ($existing['image_alignment'] ?? 'left');
        if (! is_string($alignment) || ! in_array($alignment, CustomPageSetting::IMAGE_ALIGNMENTS, true)) {
            throw ValidationException::withMessages(['image_alignment' => 'Choose Left, Center or Right alignment.']);
        }

        return $alignment === 'left' ? [] : ['image_alignment' => $alignment];
    }

    private function videoControlsPayload(array $data, ?array $existing): array
    {
        $enabled = $data['video_controls_enabled'] ?? ($existing['video_controls_enabled'] ?? true);
        if (! is_bool($enabled)) {
            throw ValidationException::withMessages(['video_controls_enabled' => 'Choose whether to show video playback controls.']);
        }

        return $enabled ? [] : ['video_controls_enabled' => false];
    }

    /** @param array<string, mixed> $data
     * @param  array<string, mixed>|null  $existing
     * @return array<string, int>
     */
    private function imageScalePayload(array $data, ?array $existing): array
    {
        $value = $data['image_scale_percent']
            ?? ($existing['image_scale_percent'] ?? CustomPageSetting::DEFAULT_IMAGE_SCALE_PERCENT);
        $scale = filter_var($value, FILTER_VALIDATE_INT, [
            'options' => [
                'min_range' => CustomPageSetting::MIN_IMAGE_SCALE_PERCENT,
                'max_range' => CustomPageSetting::MAX_IMAGE_SCALE_PERCENT,
            ],
        ]);
        if ($scale === false) {
            throw ValidationException::withMessages(['image_scale_percent' => 'Image size must be a whole percentage between 25 and 200.']);
        }

        return $scale === CustomPageSetting::DEFAULT_IMAGE_SCALE_PERCENT
            ? []
            : ['image_scale_percent' => $scale];
    }

    /** @param array<string,mixed> $data
     * @param  array<string,mixed>|null  $existing
     * @return array<string,mixed>
     */
    private function contactComponentPayload(array $data, bool $published, ?array $existing): array
    {
        return [
            'type' => 'contact',
            'published' => $published,
            ...(($this->componentHeadingOverride($data, $existing) !== null)
                ? ['heading_enabled' => $this->componentHeadingOverride($data, $existing)] : []),
            ...$this->componentHeadingAppearancePayload($data, $existing),
            ...((trim((string) ($data['name'] ?? ($existing['name'] ?? ''))) !== '')
                ? ['name' => trim((string) ($data['name'] ?? ($existing['name'] ?? '')))] : []),
            'children' => [
                [
                    'type' => 'contact_form',
                    'published' => (bool) ($data['contact_form_enabled'] ?? ($existing === null || array_any(
                        $this->settings()->contactChildren($existing), CustomPageSetting::contactChildPublished(...),
                    ))),
                ],
            ],
        ];
    }

    /** The visual canvas projects the same layout document as the Public renderer. */
    public function stageLayoutItems(): array
    {
        return CustomPageSetting::layoutProjection($this->settings()->components());
    }
}
