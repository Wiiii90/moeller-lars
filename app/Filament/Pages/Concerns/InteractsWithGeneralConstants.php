<?php

namespace App\Filament\Pages\Concerns;

use App\Domain\Admin\AdminNotifier;
use App\Domain\Admin\AdminSettingsService;
use App\Domain\Content\ArtistSocialIcon;
use App\Domain\Content\ExternalLinks;
use App\Domain\Content\LegalPageSettings;
use App\Domain\Content\PublicAppearance;
use App\Domain\Content\PublicLegalContent;
use App\Domain\Content\PublicSiteChrome;
use App\Domain\Content\RichTextDocument;
use App\Domain\Content\TextConstants;
use App\Domain\Media\MediaTypePolicy;
use App\Filament\Support\AdminRichText;
use App\Filament\Support\Controls\AdminControl;
use App\Filament\Support\Dialogs\AdminDialog;
use App\Filament\Support\Dialogs\AdminDialogSize;
use App\Filament\Support\MediaAssetSelect;
use App\Models\MediaAsset;
use App\Models\PublicContentSetting;
use Filament\Actions\Action;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;

trait InteractsWithGeneralConstants
{
    public const CONSTANT_GROUPS = [
        'contact' => 'Contact',
        'legal' => 'Legal',
        'links' => 'Links',
        'media' => 'Media',
        'site' => 'Site',
        'texts' => 'Texts',
    ];

    private const SELECTABLE_GROUPS = ['links' => 'external_links', 'texts' => 'text_constants', 'media' => 'text_constants'];

    private const CONSTANT_PAGE_SIZES = [25, 50, 100];

    private const FIXED_CONSTANTS = [
        'header_name_text' => ['label' => 'Title', 'group' => 'site', 'maxLength' => PublicAppearance::HEADER_TEXT_MAX_LENGTH],
        'public_email' => ['label' => 'Public email', 'group' => 'contact', 'maxLength' => 254],
        'contact_recipient_email' => ['label' => 'Contact form recipient', 'group' => 'contact', 'maxLength' => 254],
        'footer_contact_action_text' => ['label' => 'Contact form button', 'group' => 'contact', 'maxLength' => null],
        'default_media_copyright_notice' => ['label' => 'Copyright Notice', 'group' => 'texts', 'maxLength' => null],
    ];

    public string $constantSearch = '';

    #[Locked]
    public string $constantType = 'all';

    #[Locked]
    public int $constantPage = 1;

    #[Locked]
    public int $constantPageSize = 25;

    #[Locked]
    public string $inlineConstantId = '';

    /** Selection is scoped to the same group as the destructive action. */
    #[Locked]
    public array $selectedConstantRows = [];

    public function updatedConstantSearch(): void
    {
        $this->closeInlineConstantEditor();
        $this->constantPage = 1;
        $this->selectedConstantRows = [];
        unset($this->constantRows, $this->constantTable);
        // A recently closed action can still own the next partial response.
        // Refresh the table and selection scope with the same search update.
        $this->forceRender();
    }

    public function selectConstantType(string $type): void
    {
        if ($type === $this->constantType || ($type !== 'all' && ! isset(self::CONSTANT_GROUPS[$type]))
            || ! $this->closeInlineConstantEditor()) {
            return;
        }

        if ($this->legalEditorOpen && $type !== 'all' && $type !== 'legal') {
            if (! $this->persistActiveLegalEditor()) {
                return;
            }

            $this->legalEditorOpen = false;
        }
        $this->constantType = $type;
        $this->constantPage = 1;
        $this->selectedConstantRows = [];
        unset($this->constantRows, $this->constantTable);
    }

    public function clearConstantFilters(): void
    {
        $this->constantSearch = '';
        $this->constantType = 'all';
        $this->constantPage = 1;
        $this->selectedConstantRows = [];
        unset($this->constantRows, $this->constantTable);
    }

    public function setConstantPageSize(int $size): void
    {
        if (! in_array($size, self::CONSTANT_PAGE_SIZES, true) || $size === $this->constantPageSize
            || ! $this->closeConstantEditors()) {
            return;
        }

        $this->constantPageSize = $size;
        $this->constantPage = 1;
        $this->selectedConstantRows = [];
        unset($this->constantRows, $this->constantTable);
    }

    public function moveConstantPage(int $step): void
    {
        $pagination = $this->constantTable;
        $next = max(1, min($pagination['pages'], $pagination['page'] + max(-1, min(1, $step))));

        if ($next !== $pagination['page'] && $this->closeConstantEditors()) {
            $this->constantPage = $next;
            $this->selectedConstantRows = [];
            unset($this->constantRows, $this->constantTable);
        }
    }

    private function closeConstantEditors(): bool
    {
        if (! $this->closeInlineConstantEditor() || ! $this->persistActiveLegalEditor()) {
            return false;
        }

        $this->legalEditorOpen = false;

        return true;
    }

    /** @return array{total:int, unfilled:int, custom:int, drafts:int, complete:int, selected:int} */
    private function constantOverview(): array
    {
        $record = $this->generalSettingsRecord();
        $custom = count($record->text_constants ?? []);
        foreach ($record->external_links ?? [] as $row) {
            $type = ExternalLinks::type($row);
            if (is_string($type) && isset(ExternalLinks::TYPES[$type])) {
                $custom++;
            }
        }

        // These are optional editor values, not publication requirements.
        $unfilled = count(array_filter(
            $record->only(['favicon_media_asset_id', 'public_email', 'contact_recipient_email', 'default_media_copyright_notice']),
            static fn (mixed $value): bool => blank($value),
        ));

        $drafts = 0;
        $complete = 0;
        foreach (array_keys(PublicLegalContent::LOCALES) as $locale) {
            if (PublicLegalContent::sections($record, $locale) !== []) {
                $drafts++;
                $complete += (int) (PublicLegalContent::unfinishedFields($record, $locale) === []);
            }
        }

        return [
            'total' => count(self::FIXED_CONSTANTS) + 1 /* Favicon */ + count(self::LEGAL_SECTIONS) + $custom,
            'unfilled' => $unfilled,
            'custom' => $custom,
            'drafts' => $drafts,
            'complete' => $complete,
            'selected' => count(PublicLegalContent::pageFields($record)),
        ];
    }

    #[Computed]
    public function constantTable(): array
    {
        $all = $this->constantRows;
        $groups = array_fill_keys(array_keys(self::CONSTANT_GROUPS), []);
        foreach ($all['fixed'] as $row) {
            $groups[$row['type']][] = $row;
        }
        // Fixed entries retain their editorial sequence; only extensible
        // lists are sorted by name. Legal uses the same order as Public.
        foreach (array_keys(self::SELECTABLE_GROUPS) as $group) {
            $entries = $all[$group];
            usort($entries, static fn (array $a, array $b): int => strnatcasecmp(Str::ascii($a['name']), Str::ascii($b['name']))
                ?: strcmp($a['id'], $b['id']));
            $groups[$group] = [...$groups[$group], ...$entries];
        }

        $total = array_sum(array_map('count', $groups));
        $pages = max(1, (int) ceil($total / $this->constantPageSize));
        $page = min($this->constantPage, $pages);
        $start = ($page - 1) * $this->constantPageSize;
        $members = [];
        $cursor = 0;
        foreach ($groups as $group => $rows) {
            $offset = max(0, $start - $cursor);
            $limit = max(0, $start + $this->constantPageSize - max($cursor, $start));
            $cursor += count($rows);
            $visible = array_slice($rows, $offset, $limit);
            if ($visible !== []) {
                $members[$group] = $visible;
            }
        }

        return [
            'members' => $members,
            'counts' => array_map('count', $groups),
            'selectableIds' => array_filter(array_map(
                static fn (array $rows): array => array_column(array_filter($rows, static fn (array $row): bool => ! $row['fixed']), 'id'),
                array_intersect_key($members, self::SELECTABLE_GROUPS),
            )),
            'total' => $total,
            'pages' => $pages,
            'page' => $page,
            'start' => $total === 0 ? 0 : $start + 1,
            'end' => min($total, $start + $this->constantPageSize),
        ];
    }

    #[Computed]
    public function constantRows(): array
    {
        $record = $this->generalSettingsRecord();
        $search = mb_strtolower(trim($this->constantSearch));
        $matches = fn (string $type, string $text): bool => ($this->constantType === 'all' || $this->constantType === $type)
            && ($search === '' || str_contains(mb_strtolower($text), $search));
        $fixed = [];
        foreach (self::FIXED_CONSTANTS as $field => $constant) {
            $name = __($constant['label']);
            $value = $this->fixedConstantValue($field);
            if ($matches($constant['group'], $name.' '.$value)) {
                $fixed[] = [
                    'id' => $field,
                    'name' => $name,
                    'value' => $value,
                    'type' => $constant['group'],
                    'maxLength' => $constant['maxLength'],
                    'valuePlaceholder' => $field === 'footer_contact_action_text' ? PublicSiteChrome::footerContactActionLabel() : null,
                    'fixed' => true,
                ];
            }
        }

        if (in_array($this->constantType, ['all', 'site'], true)) {
            $favicon = $record->favicon_media_asset_id === null ? null : $record->faviconMediaAsset()->first();
            $name = __('Favicon');
            $value = (string) $favicon?->original_filename;
            if ($matches('site', $name.' '.$value)) {
                $fixed[] = [
                    'id' => 'favicon_media_asset_id',
                    'name' => $name,
                    'value' => $value,
                    'type' => 'site',
                    'assetId' => $favicon?->getKey(),
                    'fixed' => true,
                ];
            }
        }

        $translations = PublicLegalContent::translations($record);
        $panes = array_flip(array_map(static fn (array $section): string => $section['field'], self::LEGAL_SECTIONS));
        foreach (LegalPageSettings::normalizeOrder($record->legal_page_order) as $field) {
            $pane = $panes[$field];
            $locale = $this->legalRowLocale($pane);
            $name = PublicLegalContent::label($field, $locale);
            $body = $locale === PublicLegalContent::DEFAULT_LOCALE
                ? $record->getAttribute($field)
                : ($translations[$locale][$field] ?? null);
            $text = RichTextDocument::plainText($body ?? '');
            $searchable = $name.' '.$text;
            if ($search !== '' && in_array($this->constantType, ['all', 'legal'], true)) {
                foreach (PublicLegalContent::LOCALES as $code => $_) {
                    if ($code !== $locale) {
                        $other = $code === PublicLegalContent::DEFAULT_LOCALE
                            ? $record->getAttribute($field)
                            : ($translations[$code][$field] ?? null);
                        $searchable .= ' '.PublicLegalContent::label($field, $code).' '.RichTextDocument::plainText($other ?? '');
                    }
                }
            }
            // Do not unmount an in-progress editor just because a filter changes.
            if ($matches('legal', $searchable) || ($this->legalEditorOpen && $this->legalTab === $pane)) {
                $fixed[] = ['id' => $pane, 'name' => $name, 'value' => Str::limit($text, 180), 'locale' => $locale,
                    'fixed' => true, 'type' => 'legal'];
            }
        }

        $links = [];
        $external = $record->external_links ?? [];
        $iconThumbnails = in_array($this->constantType, ['all', 'links'], true) ? ExternalLinks::storageIconThumbnails($external) : [];
        foreach ($external as $row) {
            $type = ExternalLinks::type($row);
            if (is_string($type) && isset(ExternalLinks::TYPES[$type])
                && $matches('links', $row['name'].' '.$row['url'].' '.$row['icon'].' '.__(ExternalLinks::TYPES[$type]))) {
                $thumbnail = $iconThumbnails[ExternalLinks::storageIconId($row) ?? 0] ?? null;
                $links[] = array_replace($row, [
                    'type' => $type,
                    'fixed' => false,
                    'icon' => $type === 'social' ? ($row['icon'] ?? null) : null,
                    'icon_url' => $thumbnail === null ? null : route('admin.media.variant', $thumbnail),
                ]);
            }
        }

        $values = $record->getAttribute('text_constants') ?? [];
        $assetIds = in_array($this->constantType, ['all', 'media'], true)
            ? array_values(array_filter(array_map(TextConstants::mediaAssetId(...), $values))) : [];
        $assetNames = $assetIds === [] ? collect() : MediaAsset::query()->whereIn('id', $assetIds)->pluck('original_filename', 'id');
        $custom = ['texts' => [], 'media' => []];
        foreach ($values as $row) {
            $group = TextConstants::group($row);
            $value = match ($row['type']) {
                'rich-text' => RichTextDocument::plainText($row['value']),
                'image', 'video' => (string) $assetNames->get(TextConstants::mediaAssetId($row), __('Media unavailable')),
                default => $row['value'],
            };
            if ($matches($group, $row['name'].' '.$value.' '.__(TextConstants::TYPES[$row['type']]))) {
                $custom[$group][] = array_replace($row, ['value' => $value, 'fixed' => false]);
            }
        }

        return ['fixed' => $fixed, 'links' => $links] + $custom;
    }

    private function selectableConstantIds(string $group): array
    {
        return $this->constantTable['selectableIds'][$group] ?? [];
    }

    public function toggleConstantSelection(string $group, string $id): void
    {
        if (! in_array($id, $this->selectableConstantIds($group), true)) {
            return;
        }
        $selected = $this->selectedConstantRows[$group] ?? [];
        $this->selectedConstantRows[$group] = in_array($id, $selected, true)
            ? array_values(array_diff($selected, [$id]))
            : [...$selected, $id];
    }

    public function toggleVisibleConstantGroup(string $group): void
    {
        $ids = $this->selectableConstantIds($group);
        if ($ids !== []) {
            $this->selectedConstantRows[$group] = array_diff($ids, $this->selectedConstantRows[$group] ?? []) === [] ? [] : $ids;
        }
    }

    public function toggleAllVisibleConstantGroups(): void
    {
        $visible = array_map(fn (string $group): array => $this->selectableConstantIds($group), array_keys(self::SELECTABLE_GROUPS));
        $groups = array_combine(array_keys(self::SELECTABLE_GROUPS), $visible);
        $allSelected = true;
        foreach ($groups as $group => $ids) {
            if (array_diff($ids, $this->selectedConstantRows[$group] ?? []) !== []) {
                $allSelected = false;

                break;
            }
        }

        $this->selectedConstantRows = $allSelected ? [] : array_filter($groups);
    }

    public function deleteSelectedConstantsAction(): Action
    {
        return AdminDialog::confirm(
            Action::make('deleteSelectedConstants')->action(function (Action $action, array $arguments): void {
                $group = $arguments['group'] ?? null;
                if (! is_string($group) || ! isset(self::SELECTABLE_GROUPS[$group])) {
                    $action->halt();

                    return;
                }
                $field = self::SELECTABLE_GROUPS[$group];
                $ids = array_values(array_intersect($this->selectedConstantRows[$group] ?? [], $this->selectableConstantIds($group)));
                if ($ids === []) {
                    $action->halt();

                    return;
                }
                $result = $this->mutateConstants(static function (array $rows) use ($ids, $field): array {
                    if (array_diff($ids, array_column($rows, 'id')) !== []) {
                        throw ValidationException::withMessages([$field => 'The selection changed. Review it before deleting constants.']);
                    }

                    return array_values(array_filter($rows, static fn (array $row): bool => ! in_array($row['id'], $ids, true)));
                }, 'Selected constants deleted', $field);
                if ($result === null) {
                    $action->halt();
                }
            }),
            'Delete selected constants?',
            'Only the selected constants in this group are removed from the working version. The published version remains unchanged.',
            'Delete',
            danger: true,
        );
    }

    public function selectInlineConstant(string $id): void
    {
        if ($id === $this->inlineConstantId) {
            $this->closeInlineConstantEditor();

            return;
        }

        $row = $this->textConstantRow($id);
        $group = $row === [] ? null : TextConstants::group($row);
        if (! in_array($row['type'] ?? null, ['rich-text', 'image', 'video'], true)
            || ! in_array($id, $this->selectableConstantIds($group), true)
            || ! $this->closeConstantEditors()) {
            return;
        }

        $this->inlineConstantId = $id;
        $this->data['inline_constant_value'] = $row['type'] === 'rich-text'
            ? RichTextDocument::forEditor($row['value']) : $row['value'];
        $this->invalidateInlineConstantSchema();
        if ($row['type'] === 'rich-text') {
            $editor = $this->form->getComponentByStatePath('inline_constant_value');
            if ($editor instanceof RichEditor) {
                $editor->state($this->data['inline_constant_value']);
            }
        }
    }

    private function inlineConstantSchema(): array
    {
        $row = $this->textConstantRow($this->inlineConstantId);
        $type = $row['type'] ?? null;
        if ($type === 'rich-text') {
            return AdminRichText::schema(
                'inline_constant_value', __('Value'), allowEmbeddedMedia: false, pageAutosave: true,
                hideLabel: true, fixedHeight: 'var(--general-legal-writing-height)', constantLocale: $this->legalLanguage,
            );
        }
        if (! in_array($type, ['image', 'video'], true)) {
            return [];
        }

        return [MediaAssetSelect::makeId('inline_constant_value', $type === 'image' ? __('Storage image') : __('Storage video'),
            imagesOnly: $type === 'image', allowedMimeTypes: $type === 'video' ? MediaTypePolicy::VIDEO_MIME_TYPES : null,
            includeDimensions: false,
        )->required()->hiddenLabel()->extraAttributes(['class' => 'admin-media-picker-field--inline'])->live()
            ->afterStateUpdated(function (mixed $state) use ($row): void {
                if ($this->inlineConstantId !== $row['id']) {
                    return;
                }
                $this->changeConstant($row['id'], ['value' => (string) $state], ['value' => $row['value']]);
                $this->closeInlineConstantEditor();
            })];
    }

    public function persistInlineConstantRichText(string $id): bool
    {
        if ($id !== $this->inlineConstantId) {
            return true;
        }

        $row = $this->textConstantRow($id);
        if (($row['type'] ?? null) !== 'rich-text') {
            return true;
        }

        $editor = $this->form->getComponentByStatePath('inline_constant_value');
        if (! $editor instanceof RichEditor || ! is_string($candidate = $editor->getState())) {
            return false;
        }
        $original = $row['value'];
        if ($candidate === $original
            || $candidate === $editor->getTipTapEditor()->setContent(RichTextDocument::forEditor($original))->getHTML()) {
            return true;
        }

        return $this->changeConstant($id, ['value' => $candidate], ['value' => $original]) !== null;
    }

    private function closeInlineConstantEditor(): bool
    {
        if ($this->inlineConstantId === '') {
            return true;
        }
        if (! $this->persistInlineConstantRichText($this->inlineConstantId)) {
            return false;
        }

        $this->inlineConstantId = '';
        unset($this->data['inline_constant_value']);
        $this->invalidateInlineConstantSchema();

        return true;
    }

    private function invalidateInlineConstantSchema(): void
    {
        $table = $this->form->getComponent(
            static fn ($component): bool => $component instanceof View && $component->getKey(isAbsolute: false) === 'constants',
        );
        $group = $table instanceof View ? $table->getChildSchema()->getComponent(
            static fn ($component): bool => $component instanceof Group && $component->getKey(isAbsolute: false) === 'inline-constant-editor',
        ) : null;
        if ($group instanceof Group) {
            $group->clearCachedChildSchemas();
        }
    }

    private function faviconPicker(string $field): Select
    {
        return MediaAssetSelect::makeId($field, __('Favicon'), imagesOnly: true, includeDimensions: false)
            ->selectablePlaceholder($field !== 'favicon_media_asset_id')
            ->nullable()
            ->live()
            ->afterStateUpdated(function (Select $component, mixed $state): void {
                $previous = $this->generalSettingsRecord()->favicon_media_asset_id;
                $this->data['favicon_media_asset_id'] = $state;
                if (! $this->persistChangedFields(['favicon_media_asset_id'])) {
                    $this->data['favicon_media_asset_id'] = $previous;
                    $component->state($previous);

                    return;
                }

                unset($this->constantRows, $this->constantTable);
                $this->forceRender();
            });
    }

    public function editFaviconAction(): Action
    {
        $action = Action::make('editFavicon')
            ->modalHeading(__('Favicon'))
            ->fillForm(fn (): array => ['value' => $this->generalSettingsRecord()->favicon_media_asset_id])
            ->schema([$this->faviconPicker('value')]);

        return AdminDialog::edit($action, AdminDialogSize::Small);
    }

    /** @return array{pane:string,field:string,locale:string} */
    private function legalConstantContext(array $arguments): array
    {
        $pane = $arguments['pane'] ?? null;
        abort_unless(is_string($pane) && isset(self::LEGAL_SECTIONS[$pane]), 404);

        return ['pane' => $pane, 'field' => self::LEGAL_SECTIONS[$pane]['field'], 'locale' => $this->legalRowLocale($pane)];
    }

    /** @param array{pane:string,field:string,locale:string} $context */
    private function fillLegalConstantModal(Schema $schema, array $context): void
    {
        ['field' => $field, 'locale' => $locale] = $context;
        $record = $this->generalSettingsRecord();
        $document = $locale === PublicLegalContent::DEFAULT_LOCALE
            ? $record->getAttribute($field)
            : (PublicLegalContent::translations($record)[$locale][$field] ?? null);

        $schema->fill(['language' => $locale, 'value' => RichTextDocument::forEditor((string) $document)]);
    }

    public function editLegalConstantAction(): Action
    {
        $action = Action::make('editLegalConstant')
            ->modalHeading(function (array $arguments): string {
                ['field' => $field, 'locale' => $locale] = $this->legalConstantContext($arguments);

                return PublicLegalContent::label($field, $locale);
            })
            ->schema(function (array $arguments): array {
                ['pane' => $pane, 'locale' => $locale] = $this->legalConstantContext($arguments);
                $documentKey = 'legal-modal-document-'.$pane.'-'.$locale;

                return [
                    AdminControl::select('language', __('Language'))
                        ->options(PublicLegalContent::LOCALES)->native()->required(),
                    Group::make(AdminRichText::schema(
                        'value', __('Legal text'), allowEmbeddedMedia: false, hideLabel: true,
                        constantLocale: $locale,
                    ))->key($documentKey)->extraAttributes(['wire:key' => $documentKey]),
                ];
            })
            ->mountUsing(function (Schema $schema, Action $action, array $arguments): void {
                if (! $this->closeInlineConstantEditor() || ! $this->persistActiveLegalEditor()) {
                    $action->cancel();

                    return;
                }

                $this->legalEditorOpen = false;
                $this->fillLegalConstantModal($schema, $this->legalConstantContext($arguments));
                $this->forceRender();
            })
            ->action(function (Action $action, Schema $schema, array $data, array $arguments): void {
                $context = $this->legalConstantContext($arguments);
                $next = $data['language'];
                $fields = [$context['locale'] === PublicLegalContent::DEFAULT_LOCALE ? $context['field'] : 'legal_translations'];
                if (! $this->persistChangedFields($fields, $context + ['html' => (string) ($data['value'] ?? '')])) {
                    // Leave the unsaved document mounted against its original locale.
                    $schema->getComponent(static fn ($field): bool => $field instanceof Select && $field->getName() === 'language')?->state($context['locale']);
                    $this->forceRender();
                    $action->halt();
                }

                if ($next !== $context['locale'] && $this->selectLegalRowLocale($context['pane'], $next) === $next) {
                    $nestingIndex = $action->getNestingIndex();
                    $this->forgetCachedMountedActionSchemas($nestingIndex);
                    $newSchema = $this->getMountedActionSchema(mountedAction: $action);
                    if ($newSchema instanceof Schema) {
                        $this->fillLegalConstantModal($newSchema, $this->legalConstantContext($arguments));
                    }
                }

                unset($this->constantRows, $this->constantTable);
                $this->forceRender();
            });

        return AdminDialog::edit($action);
    }

    public function editFixedConstantAction(): Action
    {
        $action = Action::make('editFixedConstant')
            ->modalHeading(fn (array $arguments): string => __(self::FIXED_CONSTANTS[$arguments['id'] ?? '']['label'] ?? 'Edit constant'))
            ->fillForm(function (array $arguments): array {
                $id = $arguments['id'] ?? '';

                $iconField = self::fixedConstantIconField($id);

                return ['value' => $this->fixedConstantValue($id)] + ($iconField === null
                    ? []
                    : [$iconField => $this->generalSettingsRecord()->getAttribute($iconField)]);
            })
            ->schema(function (array $arguments): array {
                $id = $arguments['id'] ?? '';
                $label = match ($id) {
                    'header_name_text' => 'Title',
                    'public_email' => self::publicEmailLabel(),
                    'contact_recipient_email' => self::contactRecipientLabel(),
                    'footer_contact_action_text' => 'Contact form button',
                    default => self::helpLabel('Copyright Notice', 'About the copyright notice',
                        'Used by media that inherit the global copyright notice. It does not automatically add a line on Artwork detail pages.'),
                };
                $input = TextInput::make('value')->label($label)->nullable()->lazy()
                    ->extraInputAttributes(self::commitOnEnterAttributes());
                if ($maxLength = self::FIXED_CONSTANTS[$id]['maxLength'] ?? null) {
                    $input->maxLength($maxLength);
                }
                if ($id === 'header_name_text') {
                    $input->required();
                } elseif (in_array($id, ['public_email', 'contact_recipient_email'], true)) {
                    $input->email();
                } elseif ($id === 'footer_contact_action_text') {
                    $input->placeholder(PublicSiteChrome::footerContactActionLabel());
                }

                return match ($id) {
                    'public_email' => [$input, AdminControl::toggle('public_email_show_icon', 'Show envelope icon in footer')],
                    'footer_contact_action_text' => [$input, AdminControl::toggle('footer_contact_action_show_icon', 'Show message icon')],
                    default => [$input],
                };
            })
            ->action(function (Action $action, array $data, array $arguments): void {
                $id = $arguments['id'] ?? '';
                $iconField = self::fixedConstantIconField($id);
                $additional = $iconField !== null && array_key_exists($iconField, $data)
                    ? [$iconField => (bool) $data[$iconField]]
                    : [];
                if ($this->persistFixedConstant($id, (string) ($data['value'] ?? ''), $this->fixedConstantValue($id), $additional) === null) {
                    $action->halt();
                }
            });

        return AdminDialog::edit($action, AdminDialogSize::Small);
    }

    private static function fixedConstantIconField(string $id): ?string
    {
        return match ($id) {
            'public_email' => 'public_email_show_icon',
            'footer_contact_action_text' => 'footer_contact_action_show_icon',
            default => null,
        };
    }

    public function updateFixedConstant(string $id, string $value, string $previous): ?string
    {
        return $this->persistFixedConstant($id, $value, $previous);
    }

    private function persistFixedConstant(string $id, string $value, string $previous, array $additional = []): ?string
    {
        if (! isset(self::FIXED_CONSTANTS[$id])) {
            return null;
        }
        if ($this->fixedConstantValue($id) !== $previous) {
            app(AdminNotifier::class)->notification(__('Constant unchanged'), __('This setting changed. Try again with the current value.'), 'danger');

            return null;
        }

        $before = $this->data;
        $changes = [$id => trim($value)] + $additional;
        $this->data = array_replace($this->data, $changes);
        if (! $this->persistChangedFields(array_keys($changes))) {
            $this->data = $before;

            return null;
        }
        unset($this->constantRows, $this->constantTable);
        $this->forceRender();

        return $this->fixedConstantValue($id);
    }

    private function fixedConstantValue(string $id): string
    {
        if (! isset(self::FIXED_CONSTANTS[$id])) {
            return '';
        }
        $value = $this->generalSettingsRecord()->getAttribute($id);

        return match ($id) {
            'header_name_text' => PublicAppearance::headerText($value),
            'default_media_copyright_notice' => (string) PublicContentSetting::normalizeDefaultCopyrightNotice($value),
            default => (string) $value,
        };
    }

    public function constantsSettingsAction(): Action
    {
        return AdminDialog::edit(
            Action::make('constantsSettings')
                ->modalHeading(__('General settings'))
                ->fillForm(fn (): array => $this->generalSettingsModalState())
                ->schema(fn (): array => $this->generalSettingsModalSchema())
                ->action(function (Action $action, array $data): void {
                    if (! $this->persistGeneralSettingsModal($data)) {
                        $action->halt();
                    }
                }),
            AdminDialogSize::Default,
        );
    }

    public function addConstantAction(): Action
    {
        $action = Action::make('addConstant')
            ->modalHeading(__('Add constant'))
            ->schema($this->constantFields())
            ->action(function (Action $action, array $data): void {
                $field = isset(TextConstants::TYPES[$data['type']]) ? 'text_constants' : 'external_links';
                $data = self::constantActionValue($data);
                $result = $this->mutateConstants(static function (array $links) use ($data): array {
                    $links[] = $data + ['id' => (string) Str::uuid()];

                    return $links;
                }, 'Constant added', $field);
                if ($result === null) {
                    $action->halt();
                }
            });

        return AdminDialog::create($action, 'Add', AdminDialogSize::Small, clearState: static fn ($draft): array => [
            'type' => data_get($draft, 'type') ?? 'external',
        ]);
    }

    public function editConstantAction(): Action
    {
        $action = Action::make('editConstant')
            ->modalHeading(__('Edit constant'))
            ->beforeFormFilled(function (Action $action): void {
                if (! $this->closeInlineConstantEditor()) {
                    $action->cancel();

                    return;
                }

                $this->forceRender();
            })
            ->fillForm(fn (array $arguments): array => $this->constantRow($arguments['id'] ?? ''))
            ->schema(fn (array $arguments): array => $this->constantFields(
                $this->constantRow($arguments['id'] ?? '')['type'] ?? '',
            ))
            ->action(function (Action $action, array $data, array $arguments): void {
                $id = $arguments['id'] ?? '';
                $current = $this->constantRow($id);
                if ($current === [] || $this->changeConstant($id, self::constantActionValue(['type' => $current['type']] + $data)) === null) {
                    $action->halt();
                }
            });

        return AdminDialog::edit($action, AdminDialogSize::Small);
    }

    public function deleteConstantAction(): Action
    {
        return AdminDialog::confirm(
            Action::make('deleteConstant')->action(function (Action $action, array $arguments): void {
                $field = $this->textConstantRow((string) ($arguments['id'] ?? '')) !== [] ? 'text_constants' : 'external_links';
                $result = $this->mutateConstants(function (array $links) use ($arguments): array {
                    array_splice($links, $this->constantIndex($links, $arguments['id'] ?? ''), 1);

                    return $links;
                }, 'Constant deleted', $field);
                if ($result === null) {
                    $action->halt();
                }
            }),
            'Delete constant?',
            'This removes the constant from the working version. The published version does not change until the next publication.',
            'Delete',
            danger: true,
        );
    }

    public function updateConstantCell(string $id, string $field, string $value, string $previous): ?string
    {
        $text = $this->textConstantRow($id);
        if (! in_array($field, ['name', $text === [] ? 'url' : 'value'], true)
            || ($field === 'value' && ($text['type'] ?? null) !== 'text')) {
            return null;
        }
        $links = $this->changeConstant($id, [$field => $value], [$field => $previous]);
        if ($links === null) {
            return null;
        }

        return $links[$this->constantIndex($links, $id)][$field];
    }

    private function constantFields(?string $type = null): array
    {
        $adding = $type === null;
        $typeOf = static fn (Get $get): mixed => $type ?? $get('type');
        $icon = Select::make('icon')
            ->label(__('Icon'))
            ->placeholder(__('None'))
            ->selectablePlaceholder(true)
            ->visible(static fn (Get $get): bool => $typeOf($get) === 'social')
            ->options(ArtistSocialIcon::catalogue())
            ->native()
            ->live();

        if ($adding) {
            $icon->afterStateUpdated(static function (?string $state, ?string $old, Get $get, Set $set): void {
                $names = ArtistSocialIcon::catalogue();
                if (blank($get('name')) || $get('name') === ($names[$old] ?? null)) {
                    $set('name', $names[$state] ?? null);
                }
            });
        }

        return [
            ...($adding ? [Select::make('type')->label(__('Type'))
                ->options([
                    'Texts' => array_map(__(...), TextConstants::TEXT_TYPES),
                    'Media' => array_map(__(...), TextConstants::MEDIA_TYPES),
                    'Links' => array_map(__(...), ExternalLinks::TYPES),
                ])
                ->default('external')->native()->required()->live()] : []),
            MediaAssetSelect::makeId('icon_media_asset_id', __('Icon'), imagesOnly: true, includeDimensions: false)
                ->nullable()->selectablePlaceholder(true)->visible(static fn (Get $get): bool => $typeOf($get) === 'external'),
            $icon,
            AdminControl::checkbox('brand_icon', __('Use brand colors'))
                ->visible(static fn (Get $get): bool => $typeOf($get) === 'social' && filled($get('icon'))),
            TextInput::make('name')->label(__('Name'))->required()->maxLength(120)->lazy()
                ->extraInputAttributes(self::commitOnEnterAttributes()),
            TextInput::make('url')->label(__('Link address'))->required()->maxLength(2048)->lazy()
                ->visible(static fn (Get $get): bool => isset(ExternalLinks::TYPES[$typeOf($get)]))
                ->extraInputAttributes(self::commitOnEnterAttributes()),
            TextInput::make('plain_value')->label(__('Value'))->maxLength(2048)->lazy()
                ->visible(static fn (Get $get): bool => $typeOf($get) === 'text'),
            MediaAssetSelect::makeId('image_value', __('Storage image'), imagesOnly: true)
                ->required()->visible(static fn (Get $get): bool => $typeOf($get) === 'image'),
            MediaAssetSelect::makeId('video_value', __('Storage video'), allowedMimeTypes: MediaTypePolicy::VIDEO_MIME_TYPES)
                ->required()->visible(static fn (Get $get): bool => $typeOf($get) === 'video'),
            Group::make(AdminRichText::schema('rich_value', __('Value'), allowEmbeddedMedia: false))
                ->visible(static fn (Get $get): bool => $typeOf($get) === 'rich-text'),
        ];
    }

    private static function constantActionValue(array $data): array
    {
        if (isset(TextConstants::TYPES[$data['type'] ?? ''])) {
            $field = match ($data['type']) {
                'text' => 'plain_value',
                'rich-text' => 'rich_value',
                'image' => 'image_value',
                'video' => 'video_value',
            };

            return ['type' => $data['type'], 'name' => $data['name'], 'value' => (string) ($data[$field] ?? '')];
        }

        return [
            'type' => $data['type'],
            'name' => $data['name'],
            'url' => $data['url'],
            'icon' => $data['type'] === 'social' ? ($data['icon'] ?? null) : null,
            'icon_color' => $data['type'] === 'social' && filled($data['icon'] ?? null) && ($data['brand_icon'] ?? false) ? ExternalLinks::BRAND_COLOR : null,
            'icon_media_asset_id' => $data['type'] === 'external' ? ($data['icon_media_asset_id'] ?? null) : null,
        ];
    }

    private function textConstantRow(string $id): array
    {
        foreach ($this->generalSettingsRecord()->getAttribute('text_constants') ?? [] as $row) {
            if ($row['id'] === $id) {
                return $row;
            }
        }

        return [];
    }

    private function constantRow(mixed $id): array
    {
        $text = $this->textConstantRow((string) $id);
        if ($text !== []) {
            return $text + ['plain_value' => $text['type'] === 'text' ? $text['value'] : null,
                'rich_value' => $text['type'] === 'rich-text' ? $text['value'] : null,
                'image_value' => $text['type'] === 'image' ? $text['value'] : null,
                'video_value' => $text['type'] === 'video' ? $text['value'] : null];
        }

        $links = $this->generalSettingsRecord()->external_links ?? [];
        // Missing rows must never target another item if the table has changed.
        $index = array_search($id, array_column($links, 'id'), true);

        if ($index === false) {
            return [];
        }

        return array_replace($links[$index], [
            'type' => ExternalLinks::type($links[$index]),
            'brand_icon' => ExternalLinks::usesBrandColor($links[$index]),
            'icon_media_asset_id' => ExternalLinks::storageIconId($links[$index]),
        ]);
    }

    private function constantIndex(array $links, mixed $id): int
    {
        $index = array_search($id, array_column($links, 'id'), true);
        if ($index === false) {
            throw ValidationException::withMessages(['external_links' => 'This link no longer exists.']);
        }

        return $index;
    }

    private function changeConstant(mixed $id, array $data, array $expected = []): ?array
    {
        $field = $this->textConstantRow((string) $id) !== [] ? 'text_constants' : 'external_links';

        return $this->mutateConstants(function (array $links) use ($id, $data, $expected): array {
            $index = $this->constantIndex($links, $id);
            foreach ($expected as $field => $value) {
                if ($links[$index][$field] !== $value) {
                    throw ValidationException::withMessages([$field => 'This link changed. Try again with the current value.']);
                }
            }
            // Type is an identity choice at creation, not an editable value.
            $changes = array_intersect_key($data, array_flip(['name', 'url', 'icon', 'icon_color', 'icon_media_asset_id', 'value']));
            $links[$index] = array_replace($links[$index], $changes);

            return $links;
        }, 'Constant updated', $field);
    }

    private function mutateConstants(callable $change, string $title, string $field = 'external_links'): ?array
    {
        try {
            $record = PublicContentSetting::forScope(PublicContentSetting::SCOPE_GENERAL);
            $links = $record->getAttribute($field);
            $updated = app(AdminSettingsService::class)->updatePublicContent(
                $record,
                [$field => $change($links ?? [])],
                [$field => $links],
            );
        } catch (ValidationException $exception) {
            app(AdminNotifier::class)->notification(
                title: __('Constants unchanged'), body: $exception->getMessage(), status: 'danger',
            );

            return null;
        }

        $this->settingsRecord = $updated;
        unset($this->constantRows, $this->constantTable);
        foreach (self::SELECTABLE_GROUPS as $group => $storageField) {
            if ($storageField === $field && isset($this->selectedConstantRows[$group])) {
                $this->selectedConstantRows[$group] = array_values(array_intersect(
                    $this->selectedConstantRows[$group], $this->selectableConstantIds($group),
                ));
            }
        }
        if ($updated->wasChanged($field)) {
            app(AdminNotifier::class)->notification(title: __($title), status: 'success');
            $this->forceRender();
            $this->dispatch('general-appearance-updated');
        }

        return $updated->getAttribute($field) ?? [];
    }
}
