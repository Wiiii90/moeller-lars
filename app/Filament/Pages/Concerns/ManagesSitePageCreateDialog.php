<?php

namespace App\Filament\Pages\Concerns;

use App\Domain\Admin\AdminAutoPublishPreferences;
use App\Domain\Admin\AdminNotifier;
use App\Domain\Artwork\GalleryEditorialService;
use App\Domain\Content\GalleryTemplate;
use App\Domain\Content\JournalTemplate;
use App\Domain\Content\SitePageHeading;
use App\Domain\Content\SiteSectionCreationDefaults;
use App\Domain\Content\SiteSectionEditorialService;
use App\Domain\Content\SiteSectionTemplateContentService;
use App\Domain\Content\SiteSectionType;
use App\Filament\Support\Controls\AdminControl;
use App\Filament\Support\Dialogs\AdminDialog;
use App\Filament\Support\Dialogs\AdminDialogSize;
use App\Filament\Support\HierarchyParentField;
use App\Filament\Support\PageHeadingFields;
use App\Models\SiteSection;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

trait ManagesSitePageCreateDialog
{
    public function addPageAction(): Action
    {
        $action = Action::make('addPage')
            ->label('Add page')
            ->modalHeading(__('Add page'))
            ->schema([
                Grid::make()
                    ->columns(['md' => 2])
                    ->schema([
                        TextInput::make('name')
                            ->label('Name')
                            ->placeholder('')
                            ->maxLength(160),
                        Select::make('type')
                            ->label('Page type')
                            ->options(array_map('__', SiteSectionType::compactOptions()))
                            ->default(SiteSectionType::CustomPage->value)
                            ->native()
                            ->live()
                            ->afterStateUpdated(function (?string $state, Set $set): void {
                                $set('copy_from_page_id', null);
                                $set('template', match ($state) {
                                    SiteSectionType::Gallery->value => GalleryTemplate::Standard->value,
                                    SiteSectionType::Journal->value => JournalTemplate::Blog->value,
                                    default => null,
                                });
                            }),
                        Select::make('template')
                            ->label('Template')
                            ->options(fn (Get $get): array => match ($get('type')) {
                                SiteSectionType::Gallery->value => array_map('__', GalleryTemplate::options()),
                                SiteSectionType::Journal->value => array_map('__', JournalTemplate::options()),
                                default => [],
                            })
                            ->native()->live()
                            ->afterStateUpdated(fn (Set $set) => $set('copy_from_page_id', null))
                            ->visible(fn (Get $get): bool => in_array($get('type'), [SiteSectionType::Gallery->value, SiteSectionType::Journal->value], true)),
                        $this->pageTemplateCopyField(),
                        TextInput::make('slug')
                            ->label('Public slug')
                            ->placeholder('Generated automatically')
                            ->nullable()
                            ->maxLength(80)
                            ->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')
                            ->visible(fn (callable $get): bool => SiteSectionType::tryFrom((string) $get('type'))?->requiresSlug() ?? false),
                        HierarchyParentField::make('parent_id', fn (): array => $this->parentOptions, 'Parent page', 'No parent')
                            ->visible(fn (Get $get): bool => $get('type') !== SiteSectionType::NavigationNode->value),
                        TextInput::make('position')
                            ->label('Position')
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->nullable()
                            ->placeholder(__('Last')),
                    ]),
                PageHeadingFields::schema()
                    ->visible(fn (Get $get): bool => SiteSectionType::tryFrom((string) $get('type'))?->hasPublicPage() ?? false),
            ])
            ->action(function (array $data): void {
                try {
                    $section = DB::transaction(fn (): SiteSection => $this->createPageFromDialog($data));
                } catch (ValidationException $exception) {
                    $this->throwPageDialogValidation($exception);
                }
                $this->pageNumber = 1;
                $this->loadSections(navigationChanged: true);

                app(AdminNotifier::class)->notification(
                    title: $section->nodeType()->label().' added',
                    status: 'success',
                );
            });

        return AdminDialog::create($action, 'Create page', AdminDialogSize::Large);
    }

    /** Shared New Stage and Add Page dialog control. */
    private function pageTemplateCopyField(): Select
    {
        $options = fn (Get $get): array => app(SiteSectionTemplateContentService::class)
            ->sourceOptions($get('type'), $get('template'));

        return AdminControl::select('copy_from_page_id', 'Copy from Existing Page')
            ->options($options)
            ->visible(fn (Get $get): bool => $options($get) !== [])
            ->placeholder('None')->selectablePlaceholder(true)->nullable()->columnSpanFull();
    }

    /** @param array<string, mixed> $data */
    private function createPageFromDialog(array $data): SiteSection
    {
        $type = SiteSectionType::tryFrom((string) ($data['type'] ?? ''));
        if ($type === null || ! $type->isCreatable()) {
            throw ValidationException::withMessages(['type' => 'Choose a supported page type.']);
        }

        $identity = app(SiteSectionCreationDefaults::class)->resolve(
            $type, (string) ($data['name'] ?? ''), (string) ($data['slug'] ?? ''),
        );
        $name = $identity['name'];
        $slug = $identity['slug'];
        $parentId = $this->dialogParentId($data['parent_id'] ?? null);
        $position = $this->dialogPosition($data['position'] ?? null);
        $editorial = app(SiteSectionEditorialService::class);

        $section = match ($type) {
            SiteSectionType::NavigationNode => $editorial->createNavigationGroup($name),
            SiteSectionType::CustomPage => $editorial->createCustomPage($name, $slug),
            SiteSectionType::Journal => $editorial->createJournal(
                $name,
                $slug,
                (string) ($data['template'] ?? JournalTemplate::Blog->value),
            ),
            SiteSectionType::Gallery => $this->createGallerySection($name, $slug, (string) ($data['template'] ?? '')),
        };

        if ($parentId !== null || $position !== null) {
            $displayPosition = $position;
            if ($displayPosition !== null && $parentId === null) {
                $displayPosition = max(2, $displayPosition);
            }

            $this->orderService()->moveTo(
                $section,
                $parentId,
                $displayPosition === null ? PHP_INT_MAX : $displayPosition - 1,
            );
        }

        /** @var SiteSection $fresh */
        $fresh = SiteSection::query()->findOrFail($section->getKey());

        // Add Page writes heading settings through the same editorial owner
        // as Edit and Home, but only once the newly created page exists.
        if ($fresh->hasPublicPage()) {
            $fresh = $editorial->updatePageHeading($fresh, SitePageHeading::validated([
                'content_heading_enabled' => (bool) ($data['content_heading_enabled'] ?? false),
                'content_heading_mode' => $data['content_heading_mode'] ?? 'inherit',
                'content_heading_override' => $data['content_heading_override'] ?? null,
                'content_heading_alignment' => $data['content_heading_alignment'] ?? 'left',
                'content_heading_divider' => $data['content_heading_divider'] ?? 'none',
            ]));
        }

        app(SiteSectionTemplateContentService::class)->copyFromSelection($fresh, $data['copy_from_page_id'] ?? null);

        return $this->publishNewPageIfConfigured($fresh);
    }

    /**
     * Apply the Pages creation preference only after the record, its type
     * configuration and final hierarchy placement exist. Publication remains
     * subject to the canonical editorial validation and audit trail.
     */
    private function publishNewPageIfConfigured(SiteSection $section): SiteSection
    {
        if (! app(AdminAutoPublishPreferences::class)->enabled(AdminAutoPublishPreferences::PAGES)) {
            return $section;
        }

        $parentId = $section->getAttribute('parent_id');

        return app(SiteSectionEditorialService::class)->updatePlacement(
            $section,
            'published',
            $parentId === null ? null : (int) $parentId,
        );
    }

    private function createGallerySection(string $name, string $slug, string $template): SiteSection
    {
        $selectedTemplate = GalleryTemplate::tryFrom($template);
        if ($selectedTemplate === null) {
            throw ValidationException::withMessages(['template' => 'Choose a supported Gallery template.']);
        }
        if ($selectedTemplate === GalleryTemplate::HeroArtworks) {
            return app(SiteSectionEditorialService::class)->createHeroGallery($name, $slug);
        }

        $gallery = app(GalleryEditorialService::class)->create([
            'name' => $name,
            'slug' => $slug,
            'parent_section_id' => null,
        ]);

        /** @var SiteSection $section */
        $section = SiteSection::query()
            ->where('type', SiteSectionType::Gallery->value)
            ->where('artwork_category_id', $gallery->getKey())
            ->firstOrFail();

        return $section;
    }
}
