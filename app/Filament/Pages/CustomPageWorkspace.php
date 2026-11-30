<?php

namespace App\Filament\Pages;

use App\Domain\Content\SiteSectionType;
use App\Filament\Pages\Concerns\CustomPageWorkspaceComponentActions;
use App\Filament\Pages\Concerns\CustomPageWorkspaceForms;
use App\Filament\Pages\Concerns\CustomPageWorkspaceLifecycle;
use App\Filament\Pages\Concerns\CustomPageWorkspaceModuleActions;
use App\Filament\Pages\Concerns\CustomPageWorkspaceProjectionState;
use App\Filament\Pages\Concerns\CustomPageWorkspaceSelectedStage;
use App\Models\CustomPageSetting;
use App\Models\SiteSection;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Livewire\Attributes\Session;

final class CustomPageWorkspace extends Page
{
    public static function canAccess(): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof User && $user->canAccessPanel(Filament::getCurrentPanel());
    }

    use CustomPageWorkspaceComponentActions;
    use CustomPageWorkspaceForms;
    use CustomPageWorkspaceLifecycle;
    use CustomPageWorkspaceModuleActions;
    use CustomPageWorkspaceProjectionState;
    use CustomPageWorkspaceSelectedStage;

    private const PAGE_SIZES = [25, 50, 100];

    private const DEFAULT_PAGE_SIZE = 25;

    /** @var array<string, string> */
    private const COMPONENT_LABELS = \App\Filament\Support\ComponentEditorTypes::LABELS;

    /** @var array<string, string> */
    private const CONTACT_CHILD_LABELS = [
        'public_email' => 'Public Email',
        'social_links' => 'Social Media Links',
        'contact_form' => 'Contact Form',
    ];

    /** @var array<string, string> */
    private const DIVIDER_LABELS = \App\Filament\Support\ComponentEditorTypes::DIVIDER_LABELS;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'pages/custom/{section}';

    protected static ?string $title = 'Custom Page';

    protected string $view = 'filament.pages.custom-page-workspace';

    public int $sectionId;

    public int $settingsId;

    public string $pageTitle = '';

    public ?string $publicUrl = null;

    public ?string $previewUrl = null;

    public bool $customPreviewAutoFocus = true;

    /** Unsaved New Stage form, built from the canonical component editor schema. */
    public array $customStageNewData = [];

    /** Immediate Custom Page preferences shared with the Settings dialog. */
    public array $customStageSettingsData = [];

    /** Keep the three editorial modes visible without duplicating table ordering. */
    public string $customStagePanel = 'create';

    /** Stage focus stays independent from table bulk selection. */
    public ?string $stageLayoutFocusedTarget = null;

    public ?string $stageSelectedLayoutId = null;

    /** Compact visual Layout inspector state for the selected canonical Layout. */
    public array $customStageLayoutData = [];

    public ?string $customPreviewFocusedTarget = null;

    /** @var array<string, mixed> */
    public array $analytics = [];

    /** @var array<string, string> */
    public array $componentTypeOptions = self::COMPONENT_LABELS;

    /** @var array<string, string> */
    public array $availableSocialPlatforms = [];

    /** @var list<array{label:string,value:string,description:string}> */
    public array $metrics = [];

    /** @var list<array<string, mixed>> */
    public array $components = [];

    public int $unfilteredComponentCount = 0;

    public string $componentSearch = '';

    #[Session]
    public string $componentType = 'any';

    /** @var list<string> */
    public array $selectedComponentTargets = [];

    public int $page = 1;

    #[Session]
    public int $pageSize = self::DEFAULT_PAGE_SIZE;

    public int $total = 0;

    public int $pages = 1;

    public function getTitle(): string
    {
        $title = trim($this->pageTitle);

        return $title !== '' ? $title : __('Custom Page');
    }

    private function section(): SiteSection
    {
        /** @var SiteSection $section */
        $section = SiteSection::query()->whereKey($this->sectionId)->where('type', SiteSectionType::CustomPage->value)->firstOrFail();

        return $section;
    }

    private function settings(): CustomPageSetting
    {
        /** @var CustomPageSetting $settings */
        $settings = CustomPageSetting::query()->findOrFail($this->settingsId);

        return $settings;
    }
}
