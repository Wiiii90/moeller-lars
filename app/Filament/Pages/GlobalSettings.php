<?php

namespace App\Filament\Pages;

use App\Domain\Admin\AdminNotifier;
use App\Domain\Admin\AdminSettingsService;
use App\Domain\Content\PublicAppearance;
use App\Domain\Content\PublicLegalContent;
use App\Domain\Content\PublicSiteChrome;
use App\Domain\Content\RegionalFormats;
use App\Domain\Content\RichTextDocument;
use App\Filament\Support\AdminAngleControl;
use App\Filament\Support\AdminColorControl;
use App\Filament\Support\AdminColorStopList;
use App\Filament\Support\AdminHelp;
use App\Filament\Support\AdminIcon;
use App\Filament\Support\AdminRichText;
use App\Filament\Support\Controls\AdminControl;
use App\Filament\Support\Controls\AdminPanelControl;
use App\Models\PublicContentSetting;
use App\Models\User;
use BackedEnum;
use Closure;
use Filament\Facades\Filament;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Pages\Page;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Session;
use Throwable;
use UnitEnum;

/**
 * @property-read Schema $form
 * @property-read array<string, mixed> $constantRows
 * @property-read array<string, mixed> $constantTable
 */
final class GlobalSettings extends Page
{
    use Concerns\InteractsWithGlobalConstants;

    private const PERSISTED_FIELDS = [
        'favicon_media_asset_id',
        'frame_style',
        'scrollbar_enabled',
        'scrollbar_width',
        'scrollbar_color_mode',
        'scrollbar_thumb_color',
        'scrollbar_track_color',
        'scrollbar_show_arrows',
        'menu_type',
        'menu_alignment',
        'navigation_visible',
        'navigation_width',
        'footer_enabled',
        'legal_page_enabled',
        'legal_page_sections',
        'footer_width',
        'footer_contact_mode',
        'footer_show_external_links',
        'footer_show_site_title',
        'footer_show_copyright',
        'footer_show_contact_form',
        'footer_show_legal_links',
        'page_width',
        'footer_divider_mode',
        'background_mode',
        'background_color',
        'background_gradient_start',
        'background_gradient_end',
        'background_gradient_angle',
        'menu_background_mode',
        'menu_background_color',
        'menu_background_gradient_start',
        'menu_background_gradient_end',
        'menu_background_gradient_angle',
        'page_background_mode',
        'page_background_color',
        'page_background_gradient_start',
        'page_background_gradient_end',
        'page_background_gradient_angle',
        'background_gradient_stops',
        'menu_background_gradient_stops',
        'page_background_gradient_stops',
        'background_gradient_repeating',
        'menu_background_gradient_repeating',
        'page_background_gradient_repeating',
        'background_gradient_repeat_span',
        'menu_background_gradient_repeat_span',
        'page_background_gradient_repeat_span',
        'background_gradient_center_x',
        'menu_background_gradient_center_x',
        'page_background_gradient_center_x',
        'background_gradient_center_y',
        'menu_background_gradient_center_y',
        'page_background_gradient_center_y',
        'background_gradient_shape',
        'menu_background_gradient_shape',
        'page_background_gradient_shape',
        'header_name_visible',
        'header_name_text',
        'header_name_alignment',
        'header_name_mobile_alignment',
        'header_name_position',
        'header_name_caps',
        'header_name_color',
        'header_name_mode',
        'header_name_gradient_start',
        'header_name_gradient_end',
        'header_name_gradient_angle',
        'header_name_gradient_stops',
        'header_name_gradient_repeating',
        'header_name_gradient_repeat_span',
        'header_name_gradient_center_x',
        'header_name_gradient_center_y',
        'header_name_gradient_shape',
        'header_name_size',
        'header_name_min_size',
        'header_divider_mode',
        'header_divider_color',
        'header_divider_paint_mode',
        'header_divider_paint_gradient_start',
        'header_divider_paint_gradient_end',
        'header_divider_paint_gradient_angle',
        'header_divider_paint_gradient_stops',
        'header_divider_paint_gradient_repeating',
        'header_divider_paint_gradient_repeat_span',
        'header_divider_paint_gradient_center_x',
        'header_divider_paint_gradient_center_y',
        'header_divider_paint_gradient_shape',
        'header_name_auto_scale',
        'public_page_width',
        'public_content_padding',
        'public_email',
        'public_email_show_icon',
        'footer_contact_action_text',
        'footer_contact_action_show_icon',
        'contact_recipient_email',
        'default_media_copyright_notice',
        'legal_disclaimer',
        'legal_imprint',
        'legal_privacy',
        'legal_usage_rights',
        'regional_format',
        'number_format',
        'time_format',
        'time_zone',
    ];

    protected static string|BackedEnum|null $navigationIcon = AdminIcon::GlobalSettings;

    protected static string|UnitEnum|null $navigationGroup = null;

    /** Stable editor pane and storage-field identities for the Legal group. */
    private const LEGAL_SECTIONS = [
        'imprint' => ['field' => 'legal_imprint'],
        'privacy' => ['field' => 'legal_privacy'],
        'usage' => ['field' => 'legal_usage_rights'],
        'links' => ['field' => 'legal_disclaimer'],
    ];

    protected static ?string $navigationLabel = 'Global';

    protected static ?string $title = 'Global';

    public function getTitle(): string
    {
        return __('Global');
    }

    protected static ?string $slug = 'global';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.pages.global';

    private ?PublicContentSetting $settingsRecord = null;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    /** Server-rendered editor selection, not a second store for legal content. */
    #[Locked]
    public bool $legalEditorOpen = false;

    // Keep existing authoring preferences when the registered page class changes.
    #[Session(key: 'lw2526474594'), Locked]
    public string $legalTab = 'imprint';

    #[Session(key: 'lw881955738'), Locked]
    public string $legalLanguage = PublicLegalContent::DEFAULT_LOCALE;

    /** @var array<string, string> */
    #[Session(key: 'lw3744137733'), Locked]
    public array $legalRowLocales = [];

    public static function canAccess(): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof User && $user->canAccessPanel(Filament::getCurrentPanel());
    }

    public function mount(): void
    {
        if (! array_key_exists($this->legalTab, self::LEGAL_SECTIONS)) {
            $this->legalTab = 'imprint';
        }

        $record = $this->globalSettingsRecord();
        $data = $record->only(self::PERSISTED_FIELDS);
        $translations = PublicLegalContent::translations($record);
        if ($this->legalRowLocales === [] && $this->legalLanguage !== PublicLegalContent::DEFAULT_LOCALE
            && isset(PublicLegalContent::LOCALES[$this->legalLanguage])) {
            $this->legalRowLocales = array_fill_keys(array_keys(self::LEGAL_SECTIONS), $this->legalLanguage);
        }
        $this->legalLanguage = $this->legalRowLocale($this->legalTab);
        foreach (PublicAppearance::SURFACE_PREFIXES as $surface) {
            $modeField = $surface.'_mode';
            $mode = PublicAppearance::normalizeMode($data[$modeField] ?? null, $modeField);
            $data[$surface.'_enabled'] = PublicAppearance::surfaceEnabled($this->globalSettingsRecord(), $surface);
            $data[$modeField] = PublicAppearance::editableMode($mode);
            if ($mode === null) {
                if (! in_array($surface, ['header_name', 'header_divider_paint'], true)) {
                    $data[$surface.'_color'] = $surface === 'background'
                        ? PublicAppearance::DEFAULT_PAGE_COLOR
                        : PublicAppearance::DEFAULT_SURFACE_COLOR;
                }
            }
        }

        foreach (PublicAppearance::SCROLLBAR_DEFAULTS as $field => $default) {
            $data[$field] = PublicAppearance::normalizeScrollbarField($field, $data[$field] ?? null);
        }

        $track = PublicAppearance::scrollbarTrackEditor($data['scrollbar_track_color']);
        $data['scrollbar_track_hex'] = $track['hex'];
        $data['scrollbar_track_opacity'] = $track['opacity'];

        $data['frame_style'] = PublicAppearance::frameStyle($data['frame_style'] ?? null, fromStorage: true);
        $data['menu_type'] = PublicAppearance::menuType($data['menu_type'] ?? null);
        $data['menu_alignment'] = PublicAppearance::menuAlignment($data['menu_alignment'] ?? null);
        $data['header_name_visible'] = (bool) ($data['header_name_visible'] ?? true);
        // Retired Footer fields remain in historical settings, not the editor state.
        $data = array_intersect_key(PublicSiteChrome::normalize($data), $data);
        $data['legal_page_sections'] ??= array_keys(PublicLegalContent::EDITORIAL_FIELDS);
        $data['header_name_text'] = PublicAppearance::headerText($data['header_name_text'] ?? null);
        $data['header_name_alignment'] = PublicAppearance::presentedHeaderAlignment($data['header_name_alignment'] ?? null, $data['header_name_position'] ?? null);
        $data['header_name_mobile_alignment'] = PublicAppearance::headerAlignment($data['header_name_mobile_alignment'] ?? null, 'header_name_mobile_alignment');
        $data['header_name_position'] = PublicAppearance::headerPosition($data['header_name_position'] ?? null);
        $data['header_name_caps'] = PublicAppearance::headerCaps($data['header_name_caps'] ?? null);
        $data['header_name_color'] = PublicAppearance::normalizeColor($data['header_name_color'] ?? null, 'header_name_color');
        $data['header_name_size'] = PublicAppearance::normalizeTitleSize($data['header_name_size'] ?? null);
        $data['header_name_min_size'] = PublicAppearance::normalizeTitleMinSize($data['header_name_min_size'] ?? null);
        $data['header_divider_mode'] = PublicAppearance::headerDivider($data['header_divider_mode'] ?? null);
        $data['header_divider_color'] = PublicAppearance::normalizeColor($data['header_divider_color'] ?? null, 'header_divider_color');
        $data['header_name_auto_scale'] = ($data['header_name_auto_scale'] ?? true) ? '1' : '0';
        $data['public_page_width'] = PublicAppearance::normalizePageWidth($data['public_page_width'] ?? null);
        $data['public_content_padding'] = PublicAppearance::normalizeContentPadding($data['public_content_padding'] ?? null);

        foreach (PublicAppearance::SURFACE_PREFIXES as $surface) {
            $data[$surface.'_gradient_stops'] = PublicAppearance::stops($this->globalSettingsRecord(), $surface);

            // Apply public presentation defaults to the editor only.
            // Unset gradient parameters remain unset until explicitly changed.
            $angle = $surface.'_gradient_angle';
            $data[$angle] = PublicAppearance::normalizeAngle($data[$angle] ?? null, $angle)
                ?? PublicAppearance::DEFAULT_GRADIENT_ANGLE;

            foreach ([
                '_gradient_center_x' => 'normalizeCenter',
                '_gradient_center_y' => 'normalizeCenter',
                '_gradient_shape' => 'normalizeShape',
                '_gradient_repeat_span' => 'normalizeRepeatSpan',
                '_gradient_repeating' => 'normalizeRepeating',
            ] as $suffix => $method) {
                $field = $surface.$suffix;
                $data[$field] = PublicAppearance::$method($data[$field] ?? null, $field);
            }
        }

        $data['default_media_copyright_notice'] = PublicContentSetting::normalizeDefaultCopyrightNotice($data['default_media_copyright_notice'] ?? null);

        // The active Legal field must enter Filament as visual HTML, even
        // when its persisted value predates the shared rich-text editor.
        $legalField = $this->legalEditorStatePath();
        if ($this->legalLanguage !== PublicLegalContent::DEFAULT_LOCALE) {
            $data[$legalField] = $translations[$this->legalLanguage][self::LEGAL_SECTIONS[$this->legalTab]['field']] ?? null;
        }
        if (is_string($data[$legalField] ?? null)) {
            $data[$legalField] = RichTextDocument::forEditor($data[$legalField]);
        }

        $this->data = $data;
        $this->syncAppearanceControlState();
        $this->form->fill($this->data);
    }

    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Group::make([
                    View::make('filament.schemas.components.global-status-metrics')
                        ->key('global-status-metrics')
                        ->viewData(fn (): array => ['overview' => $this->constantOverview()])
                        ->columnSpanFull(),

                    Group::make([
                        Group::make([
                            View::make('filament.schemas.components.admin-section-heading')
                                ->viewData([
                                    'label' => __('Appearance'),
                                    'class' => 'global-stage-kicker admin-visual-stage__heading',
                                ])
                                ->columnSpanFull(),

                            View::make('filament.schemas.components.global-appearance-switcher')
                                ->viewData(fn ($livewire): array => ['globalPage' => $livewire])
                                ->extraAttributes(['class' => 'global-appearance-stage__toolbar'])
                                ->columnSpanFull(),

                            Group::make([
                                Group::make([
                                    Select::make('frame_style')
                                        ->label('Frame style')
                                        ->options(array_map('__', PublicAppearance::FRAME_STYLES))
                                        ->native()
                                        ->required()
                                        ->live()
                                        ->afterStateUpdated(self::persist('frame_style')),
                                    self::appearanceSurfaceControls('background', 'Background'),
                                ])
                                    ->columns(1)
                                    ->visibleJs("appearanceTab === 'global'")
                                    ->extraAttributes([
                                        'class' => 'global-appearance-stage__panel',
                                        'data-appearance-panel' => 'global',
                                        'x-bind:class' => "{ 'is-active': appearanceTab === 'global' }",
                                    ])
                                    ->columnSpanFull(),

                                Group::make([
                                    AdminPanelControl::make('Title', 'header_name_visible', [
                                        AdminPanelControl::inlineFields([
                                            Select::make('header_name_position')
                                                ->label('Position')
                                                ->options(array_map('__', PublicAppearance::HEADER_POSITIONS))
                                                ->native()
                                                ->required()
                                                ->live()
                                                ->afterStateUpdated(function ($livewire): void {
                                                    if (! $livewire instanceof self) {
                                                        return;
                                                    }

                                                    if (($livewire->data['header_name_position'] ?? null) === 'inside'
                                                        && ($livewire->data['header_name_alignment'] ?? null) === 'center') {
                                                        $livewire->data['header_name_alignment'] = 'left';
                                                        $livewire->persistChangedFields(['header_name_position', 'header_name_alignment']);

                                                        return;
                                                    }

                                                    $livewire->persistChangedField('header_name_position');
                                                }),
                                            Select::make('header_name_caps')
                                                ->label('Lettering')
                                                ->options(array_map('__', PublicAppearance::HEADER_CAPS))
                                                ->native()
                                                ->required()
                                                ->live()
                                                ->afterStateUpdated(self::persist('header_name_caps')),
                                        ]),

                                        AdminPanelControl::inlineFields([
                                            Select::make('header_name_alignment')
                                                ->label('Alignment')
                                                ->options(fn (callable $get): array => array_map('__', PublicAppearance::headerAlignmentOptions((string) $get('header_name_position'))))
                                                ->native()
                                                ->required()
                                                ->live()
                                                ->afterStateUpdated(self::persist('header_name_alignment')),
                                            Select::make('header_name_mobile_alignment')
                                                ->label('Responsive alignment')
                                                ->options(array_map('__', PublicAppearance::HEADER_ALIGNMENT))
                                                ->native()
                                                ->required()
                                                ->live()
                                                ->afterStateUpdated(self::persist('header_name_mobile_alignment')),
                                        ]),

                                        AdminPanelControl::inlineFields([
                                            TextInput::make('header_name_size')
                                                ->label('Size')
                                                ->numeric()
                                                ->integer()
                                                ->minValue(PublicAppearance::MIN_TITLE_SIZE)
                                                ->maxValue(PublicAppearance::MAX_TITLE_SIZE)
                                                ->step(1)
                                                ->suffix('px')
                                                ->required()
                                                ->lazy()
                                                ->extraInputAttributes(self::commitOnEnterAttributes())
                                                ->afterStateUpdated(self::persist('header_name_size')),
                                            Select::make('header_name_auto_scale')
                                                ->label('Responsive size')
                                                ->options(['1' => __('Allow reduction'), '0' => __('Keep selected size')])
                                                ->native()
                                                ->required()
                                                ->live()
                                                ->afterStateUpdated(self::persist('header_name_auto_scale')),
                                            TextInput::make('header_name_min_size')
                                                ->label('Minimum size')
                                                ->numeric()
                                                ->integer()
                                                ->minValue(PublicAppearance::MIN_RESPONSIVE_TITLE_SIZE)
                                                ->maxValue(PublicAppearance::MAX_TITLE_SIZE)
                                                ->suffix('px')
                                                ->required()
                                                ->lazy()
                                                ->visible(fn (callable $get): bool => (bool) $get('header_name_auto_scale'))
                                                ->extraInputAttributes(self::commitOnEnterAttributes())
                                                ->afterStateUpdated(self::persist('header_name_min_size')),
                                        ]),
                                        self::appearanceSurfaceControls('header_name', 'Title color'),
                                    ], onUpdated: self::persist('header_name_visible'), bodyColumns: ['default' => 1]),

                                    AdminPanelControl::make('Navigation', 'navigation_visible', [
                                        AdminPanelControl::inlineFields([
                                            Select::make('menu_type')
                                                ->label('Navigation type')
                                                ->options(array_map('__', PublicAppearance::MENU_TYPES))
                                                ->native()
                                                ->required()
                                                ->live()
                                                ->afterStateUpdated(self::persist('menu_type')),
                                            Select::make('menu_alignment')
                                                ->label('Alignment')
                                                ->options(array_map('__', PublicAppearance::MENU_ALIGNMENTS))
                                                ->native()
                                                ->required()
                                                ->live()
                                                ->afterStateUpdated(self::persist('menu_alignment')),
                                        ]),
                                        AdminPanelControl::inlineFields([
                                            Select::make('header_divider_mode')
                                                ->label('Transition to Page')
                                                ->options(array_map('__', PublicAppearance::HEADER_DIVIDERS))
                                                ->native()
                                                ->required()
                                                ->live()
                                                ->afterStateUpdated(self::persist('header_divider_mode')),
                                            Select::make('navigation_width')
                                                ->label('Surface width')
                                                ->options(array_map('__', PublicSiteChrome::WIDTHS))
                                                ->native()
                                                ->required()
                                                ->live()
                                                ->afterStateUpdated(self::persist('navigation_width')),
                                        ]),
                                        self::appearanceSurfaceControls('menu_background', 'Menu background'),
                                        self::appearanceSurfaceControls('header_divider_paint', 'Divider color'),
                                    ], onUpdated: self::persist('navigation_visible'), bodyColumns: ['default' => 1]),
                                ])
                                    ->columns(1)
                                    ->visibleJs("appearanceTab === 'header'")
                                    ->extraAttributes([
                                        'class' => 'global-appearance-stage__panel',
                                        'data-appearance-panel' => 'header',
                                        'x-bind:class' => "{ 'is-active': appearanceTab === 'header' }",
                                    ])
                                    ->columnSpanFull(),

                                Group::make([
                                    Group::make([
                                        TextInput::make('public_page_width')
                                            ->label('Content width')
                                            ->numeric()
                                            ->integer()
                                            ->minValue(PublicAppearance::MIN_PAGE_WIDTH)
                                            ->maxValue(PublicAppearance::MAX_PAGE_WIDTH)
                                            ->step(1)
                                            ->suffix('px')
                                            ->required()
                                            ->lazy()
                                            ->extraInputAttributes(self::commitOnEnterAttributes())
                                            ->afterStateUpdated(self::persist('public_page_width')),
                                        TextInput::make('public_content_padding')
                                            ->label('Content padding')
                                            ->numeric()
                                            ->integer()
                                            ->minValue(PublicAppearance::MIN_CONTENT_PADDING)
                                            ->maxValue(PublicAppearance::MAX_CONTENT_PADDING)
                                            ->step(1)
                                            ->suffix('px')
                                            ->required()
                                            ->lazy()
                                            ->extraInputAttributes(self::commitOnEnterAttributes())
                                            ->afterStateUpdated(self::persist('public_content_padding')),
                                    ])
                                        ->columns(['default' => 2])
                                        ->columnSpanFull(),

                                    Select::make('page_width')
                                        ->label('Surface width')
                                        ->options(array_map('__', PublicSiteChrome::WIDTHS))
                                        ->native()
                                        ->required()
                                        ->live()
                                        ->afterStateUpdated(self::persist('page_width')),
                                    self::appearanceSurfaceControls('page_background', 'Page background'),
                                    AdminPanelControl::make('Scrollbar', 'scrollbar_enabled', [
                                        AdminPanelControl::inlineFields([
                                            AdminControl::select('scrollbar_width')
                                                ->label(AdminHelp::label(__('Width'), __('Scrollbar width help'),
                                                    __('Extra thin, Medium wide and Wide request 4, 20 and 24 px on supported pointer-based devices. Thin and Normal use system widths with arrows on, or 8 and 16 px without arrows. Touch devices keep system scrollbars.')))
                                                ->options(array_map('__', PublicAppearance::SCROLLBAR_WIDTHS))
                                                ->native()
                                                ->required()
                                                ->live()
                                                ->afterStateUpdated(self::persist('scrollbar_width')),
                                            AdminControl::select('scrollbar_color_mode')
                                                ->label('Colors')
                                                ->options(array_map('__', PublicAppearance::SCROLLBAR_COLOR_MODES))
                                                ->native()
                                                ->required()
                                                ->live()
                                                ->afterStateUpdated(self::persist('scrollbar_color_mode')),
                                        ], compactPair: true)->columnSpanFull(),
                                        AdminControl::toggle('scrollbar_show_arrows')
                                            ->label(AdminHelp::label(__('Arrows'), __('Scrollbar arrows help'),
                                                __('Show or hide end buttons independently of width and colors on supported pointer-based devices. Other browsers and touch devices keep native buttons. Custom desktop widths may turn overlay scrollbars into classic scrollbars.')))
                                            ->inline()
                                            ->live()
                                            ->afterStateUpdated(self::persist('scrollbar_show_arrows'))
                                            ->columnSpanFull(),
                                        AdminColorControl::make('scrollbar_thumb_color', 'Thumb color', inline: true)
                                            ->required()
                                            ->live()
                                            ->afterStateUpdated(self::persist('scrollbar_thumb_color'))
                                            ->visible(fn (callable $get): bool => $get('scrollbar_color_mode') === 'custom')
                                            ->columnSpanFull(),
                                        AdminPanelControl::inlineFields([
                                            AdminColorControl::make('scrollbar_track_hex', 'Track color', inline: true)
                                                ->required()
                                                ->live()
                                                ->afterStateUpdated(self::persist('scrollbar_track_color')),
                                            AdminControl::number('scrollbar_track_opacity', 'Opacity')
                                                ->minValue(0)
                                                ->maxValue(100)
                                                ->suffix('%')
                                                ->required()
                                                ->lazy()
                                                ->extraInputAttributes(self::commitOnEnterAttributes())
                                                ->afterStateUpdated(self::persist('scrollbar_track_color')),
                                        ], compactPair: true)
                                            ->visible(fn (callable $get): bool => $get('scrollbar_color_mode') === 'custom')
                                            ->columnSpanFull(),
                                    ], onUpdated: self::persist('scrollbar_enabled'), bodyColumns: ['default' => 1], defaultEnabled: true),
                                ])
                                    ->columns(1)
                                    ->visibleJs("appearanceTab === 'page'")
                                    ->extraAttributes([
                                        'class' => 'global-appearance-stage__panel',
                                        'data-appearance-panel' => 'page',
                                        'x-bind:class' => "{ 'is-active': appearanceTab === 'page' }",
                                    ])
                                    ->columnSpanFull(),

                                Group::make([
                                    AdminPanelControl::make('Activate Footer', 'footer_enabled', [
                                        AdminControl::toggle('footer_show_external_links', 'Show external links')
                                            ->live()
                                            ->afterStateUpdated(self::persist('footer_show_external_links')),
                                        AdminControl::toggle('footer_show_site_title', 'Show site title')
                                            ->live()
                                            ->afterStateUpdated(self::persist('footer_show_site_title')),
                                        AdminControl::toggle('footer_show_copyright', 'Show copyright')
                                            ->live()
                                            ->afterStateUpdated(self::persist('footer_show_copyright')),
                                        AdminControl::toggle('footer_show_contact_form', 'Show contact form')
                                            ->live()
                                            ->afterStateUpdated(self::persist('footer_show_contact_form')),
                                        AdminControl::select('footer_contact_mode', 'Contact form display')
                                            ->options(array_map('__', PublicSiteChrome::FOOTER_CONTACT_MODES))
                                            ->visible(static fn (callable $get): bool => (bool) $get('footer_show_contact_form'))
                                            ->required()
                                            ->live()
                                            ->afterStateUpdated(self::persist('footer_contact_mode')),
                                        AdminControl::toggle('footer_show_legal_links')
                                            ->label(AdminHelp::label(__('Show legal links'), __('About footer legal links'),
                                                __('Enable the Legal page in Global Settings. Preview links to saved draft sections. Public links require a complete English edition and a Commit.')))
                                            ->disabled(fn (callable $get): bool => ! $get('footer_show_legal_links')
                                                && ! $this->globalSettingsRecord()->legal_page_enabled)
                                            ->live()
                                            ->afterStateUpdated(self::persist('footer_show_legal_links')),
                                        Select::make('footer_width')
                                            ->label('Surface width')
                                            ->options(array_map('__', PublicSiteChrome::WIDTHS))
                                            ->native()
                                            ->required()
                                            ->live()
                                            ->afterStateUpdated(self::persist('footer_width')),
                                        Select::make('footer_divider_mode')
                                            ->label('Transition from Page')
                                            ->options(array_map('__', PublicAppearance::HEADER_DIVIDERS))
                                            ->native()
                                            ->required()
                                            ->live()
                                            ->afterStateUpdated(self::persist('footer_divider_mode')),
                                    ], onUpdated: self::persist('footer_enabled'), bodyColumns: ['default' => 1]),
                                ])
                                    ->columns(1)
                                    ->visibleJs("appearanceTab === 'footer'")
                                    ->extraAttributes([
                                        'class' => 'global-appearance-stage__panel',
                                        'data-appearance-panel' => 'footer',
                                        'x-bind:class' => "{ 'is-active': appearanceTab === 'footer' }",
                                    ])
                                    ->columnSpanFull(),

                                Hidden::make('background_gradient_start'),
                                Hidden::make('background_gradient_end'),
                                Hidden::make('menu_background_gradient_start'),
                                Hidden::make('menu_background_gradient_end'),
                                Hidden::make('page_background_gradient_start'),
                                Hidden::make('page_background_gradient_end'),
                            ])
                                ->columns(1)
                                ->extraAttributes([
                                    // Filament positions searchable dropdowns outside clipped
                                    // field scrollers when this native context is present.
                                    'class' => 'global-appearance-stage__scroll admin-visual-stage__field-scroll fi-fixed-positioning-context',
                                    'x-ref' => 'appearanceScroll',
                                ])
                                ->columnSpanFull(),
                        ])
                            ->columns(1)
                            ->extraAttributes(['class' => 'global-appearance-stage__controls admin-visual-stage__pane admin-visual-stage__editor-pane'])
                            ->columnSpanFull(),

                        View::make('filament.schemas.components.global-live-preview')
                            ->columnSpanFull(),
                    ])
                        ->columns(3)
                        ->extraAttributes(fn ($livewire): array => [
                            'class' => 'global-appearance-stage admin-visual-stage admin-visual-stage--split admin-visual-stage--editor-preview',
                            'x-data' => "{ appearanceTab: 'global' }",
                            'aria-label' => 'Global settings and live public preview',
                        ])
                        ->columnSpanFull(),
                ])
                    ->columns(1)
                    ->extraAttributes(['class' => 'admin-visual-stage-block'])
                    ->columnSpanFull(),

                View::make('filament.pages.partials.global-constants-table')
                    ->key('constants')
                    ->schema([
                        $this->faviconPicker('favicon_media_asset_id')
                            ->hiddenLabel()
                            ->extraAttributes(['class' => 'admin-media-picker-field--inline'])
                            ->key('inline-favicon'),
                        Group::make()
                            ->key('inline-constant-editor')
                            ->schema(fn (): array => $this->inlineConstantSchema())
                            ->columns(1)->columnSpanFull(),
                        Group::make()
                            ->key('legal-editor')
                            ->schema(fn (): array => $this->activeLegalEditorSchema())
                            ->columns(1)
                            ->extraAttributes(fn (): array => [
                                'class' => 'global-legal-editor',
                                'data-legal-pane' => $this->legalTab,
                                'data-legal-language' => $this->legalLanguage,
                                'x-on:artist-rich-editor-commit.stop' => '$wire.persistActiveLegalEditor($el.dataset.legalPane, $el.dataset.legalLanguage)',
                            ])
                            ->columnSpanFull(),
                    ])
                    ->columnSpanFull(),
            ])
            ->record($this->globalSettingsRecord())
            ->statePath('data');
    }

    /** Shared editor for all five global paints, including Title and Divider. */
    private static function appearanceSurfaceControls(string $surface, string $label): Group
    {
        $gradient = static fn (callable $get): bool => PublicAppearance::isGradient($get($surface.'_mode'));
        $center = static fn (callable $get): bool => in_array($get($surface.'_mode'), [PublicAppearance::MODE_RADIAL, PublicAppearance::MODE_CONIC], true);

        return AdminPanelControl::make($label, $surface.'_enabled', [
            Group::make([
                Select::make($surface.'_mode')
                    ->label('Type')
                    ->options([
                        PublicAppearance::MODE_SOLID => 'Solid',
                        PublicAppearance::MODE_GRADIENT => 'Linear gradient',
                        PublicAppearance::MODE_RADIAL => 'Radial gradient',
                        PublicAppearance::MODE_CONIC => 'Conic gradient',
                        ...($surface === 'page_background' ? [PublicAppearance::MODE_TRANSPARENT => 'Transparent'] : []),
                    ])
                    ->native()->required()->live()
                    ->columnSpan(fn (callable $get): int => $get($surface.'_mode') === PublicAppearance::MODE_SOLID ? 1 : 2)
                    ->afterStateUpdated(fn ($livewire) => $livewire instanceof self ? $livewire->persistSurfaceMode($surface) : null),
                AdminColorControl::make(PublicAppearance::solidColorField($surface), 'Color')
                    ->hiddenLabel()
                    ->required()
                    ->formatStateUsing(static fn (mixed $state): string => filled($state) ? (string) $state : match ($surface) {
                        'background' => PublicAppearance::DEFAULT_PAGE_COLOR,
                        'header_name' => PublicAppearance::DEFAULT_TITLE_GRADIENT_COLOR,
                        'header_divider_paint' => PublicAppearance::DEFAULT_DIVIDER_COLOR,
                        default => PublicAppearance::DEFAULT_SURFACE_COLOR,
                    })
                    // Filament's picker only commits onBlur after focus/popup close.
                    // Live mode persists a settled color selection without requiring
                    // the artist to dismiss the picker before leaving this page.
                    ->live()
                    ->afterStateUpdated(static function ($livewire, mixed $state) use ($surface): void {
                        if ($livewire instanceof self) {
                            $livewire->persistSurfaceColor($surface, 'primary', $state);
                        }
                    })
                    ->visible(fn (callable $get): bool => $get($surface.'_mode') === PublicAppearance::MODE_SOLID),
            ])
                ->columns(['default' => 2])
                ->columnSpanFull(),

            Group::make([
                Group::make([
                    AdminAngleControl::make($surface.'_gradient_angle')
                        ->live()
                        ->afterStateUpdated(self::persist($surface.'_gradient_angle'))
                        ->visible(fn (callable $get): bool => in_array($get($surface.'_mode'), [PublicAppearance::MODE_GRADIENT, PublicAppearance::MODE_CONIC], true)),
                    Select::make($surface.'_gradient_shape')
                        ->label('Shape')
                        ->options(['circle' => __('Circle'), 'ellipse' => __('Ellipse')])
                        ->native()
                        ->live()
                        ->afterStateUpdated(self::persist($surface.'_gradient_shape'))
                        ->visible(fn (callable $get): bool => $get($surface.'_mode') === PublicAppearance::MODE_RADIAL),
                    Select::make($surface.'_gradient_repeating')
                        ->label('Repeating')
                        ->options(['0' => __('Off'), '1' => __('On')])
                        ->formatStateUsing(static fn (mixed $state): string => (bool) $state ? '1' : '0')
                        ->native()
                        ->live()
                        ->afterStateUpdated(function ($livewire, mixed $state) use ($surface): void {
                            if ($livewire instanceof self) {
                                $livewire->persistChangedField($surface.'_gradient_repeating');
                                $livewire->data[$surface.'_gradient_repeating'] = (bool) $state ? '1' : '0';
                            }
                        })
                        ->visible($gradient),
                ])
                    ->columns(['default' => 2])
                    ->columnSpanFull(),

                Group::make([
                    TextInput::make($surface.'_gradient_center_x')
                        ->label('Center X')->integer()->minValue(0)->maxValue(100)->suffix('%')->lazy()
                        ->afterStateUpdated(self::persist($surface.'_gradient_center_x'))
                        ->visible($center),
                    TextInput::make($surface.'_gradient_center_y')
                        ->label('Center Y')->integer()->minValue(0)->maxValue(100)->suffix('%')->lazy()
                        ->afterStateUpdated(self::persist($surface.'_gradient_center_y'))
                        ->visible($center),
                ])
                    ->columns(['default' => 2])
                    ->visible($center)
                    ->columnSpanFull(),

                TextInput::make($surface.'_gradient_repeat_span')
                    ->label('Repeat span')->integer()->minValue(16)->maxValue(360)
                    ->suffix(fn (callable $get): string => $get($surface.'_mode') === PublicAppearance::MODE_CONIC ? '°' : 'px')
                    ->lazy()
                    ->afterStateUpdated(self::persist($surface.'_gradient_repeat_span'))
                    ->visible(fn (callable $get): bool => $gradient($get) && (bool) $get($surface.'_gradient_repeating')),
                self::appearanceColorStopEditor($surface),
            ])
                ->columns(1)
                ->visible($gradient)
                ->columnSpanFull(),
        ], onUpdated: static function ($livewire, mixed $state) use ($surface): void {
            if ($livewire instanceof self) {
                $livewire->persistSurfaceEnabled($surface, (bool) $state);
            }
        }, bodyColumns: ['default' => 1]);
    }

    /** Only the selected persisted field is mounted as a Rich Editor. */
    private function activeLegalEditorSchema(): array
    {
        $section = self::LEGAL_SECTIONS[$this->legalTab] ?? self::LEGAL_SECTIONS['imprint'];

        return AdminRichText::schema(
            $this->legalEditorStatePath(),
            PublicLegalContent::label($section['field'], $this->legalLanguage),
            allowEmbeddedMedia: false,
            pageAutosave: true,
            hideLabel: true,
            fixedHeight: 'var(--global-legal-writing-height)',
            constantLocale: $this->legalLanguage,
        );
    }

    private function legalEditorStatePath(): string
    {
        return $this->legalLanguage === PublicLegalContent::DEFAULT_LOCALE
            ? self::LEGAL_SECTIONS[$this->legalTab]['field']
            : 'legal_editor_'.$this->legalLanguage.'_'.$this->legalTab;
    }

    /** @return array<string, mixed> */
    private function globalSettingsModalState(): array
    {
        return $this->globalSettingsRecord()->only([
            'legal_page_enabled', 'legal_page_sections', 'regional_format', 'number_format', 'time_format', 'time_zone',
        ]);
    }

    private function persistGlobalSettingsModal(array $data): bool
    {
        if (! $this->persistActiveLegalEditor()) {
            return false;
        }

        $previous = $this->data ?? [];
        $before = $this->globalSettingsModalState();
        $data = array_intersect_key($data, $before);
        $this->data = array_replace($previous, $data);
        if (! $this->persistChangedFields(array_keys($data))) {
            $this->data = $previous;

            return false;
        }

        $after = $this->globalSettingsModalState();
        if ($after['legal_page_enabled'] && ($before['legal_page_enabled'] !== $after['legal_page_enabled']
            || $before['legal_page_sections'] !== $after['legal_page_sections'])) {
            $this->dispatch('admin-live-preview-updated', url: route('preview.legal', ['lang' => $this->legalLanguage]));
        }

        return true;
    }

    private function globalSettingsModalSchema(): array
    {
        return [
            AdminPanelControl::make('Legal page', 'legal_page_enabled', [
                AdminControl::checkboxList('legal_page_sections', __('Legal sections'))
                    ->hiddenLabel()
                    ->options(array_map('__', PublicLegalContent::EDITORIAL_FIELDS))
                    ->columns(2),
            ], bodyColumns: ['default' => 1],
                toggleControl: AdminControl::toggle('legal_page_enabled')
                    ->label(AdminHelp::label(__('Legal page'), __('Legal page requirements'),
                        __('Complete all four English Legal texts before enabling the Legal page.')))
                    ->disabled(fn (): bool => ! $this->globalSettingsRecord()->legal_page_enabled
                        && ! PublicLegalContent::hasCompleteEnglish($this->globalSettingsRecord())),
            ),
            AdminPanelControl::section('Formats', [
                AdminPanelControl::inlineFields([
                    AdminControl::select('regional_format')
                        ->label(self::regionalDatesLabel())
                        ->options(RegionalFormats::OPTIONS)
                        ->native()
                        ->required(),
                    AdminControl::select('number_format')
                        ->label(self::regionalNumbersLabel())
                        ->options(RegionalFormats::NUMBER_OPTIONS)
                        ->native()
                        ->required(),
                ])->columnSpanFull(),
                AdminPanelControl::inlineFields([
                    AdminControl::select('time_format')
                        ->label(self::regionalTimeLabel())
                        ->options(fn (): array => array_map(static fn (string $value): string => __($value), RegionalFormats::TIME_OPTIONS))
                        ->native()
                        ->required(),
                    AdminControl::timeZone('time_zone')
                        ->label(self::regionalTimeZoneLabel())
                        ->required(),
                ])->columnSpanFull(),
            ]),
        ];
    }

    private function legalRowLocale(string $pane): string
    {
        return PublicLegalContent::resolveLocale(
            PublicLegalContent::LOCALES,
            $this->legalRowLocales[$pane] ?? PublicLegalContent::DEFAULT_LOCALE,
        );
    }

    public function selectLegalRowLocale(string $pane, mixed $locale): string
    {
        $current = $this->legalRowLocale($pane);
        if (! isset(self::LEGAL_SECTIONS[$pane]) || ! is_string($locale)
            || ! isset(PublicLegalContent::LOCALES[$locale]) || $locale === $current) {
            return $current;
        }

        $ownsEditor = $this->legalTab === $pane;
        if ($ownsEditor && ! $this->persistActiveLegalEditor()) {
            return $current;
        }

        $this->legalRowLocales[$pane] = $locale;
        if ($ownsEditor) {
            $this->switchLegalEditor($pane, $locale);
        }
        unset($this->constantRows, $this->constantTable);

        return $locale;
    }

    /** Opening, switching, and collapsing share the same outgoing save. */
    public function selectLegalPane(string $pane): void
    {
        if (! array_key_exists($pane, self::LEGAL_SECTIONS) || ! $this->closeInlineConstantEditor() || ! $this->persistActiveLegalEditor()) {
            return;
        }
        if ($this->legalEditorOpen && $pane === $this->legalTab) {
            $this->legalEditorOpen = false;

            return;
        }

        $this->legalEditorOpen = true;
        $this->switchLegalEditor($pane, $this->legalRowLocale($pane));
    }

    private function switchLegalEditor(string $pane, string $locale): void
    {
        $table = $this->form->getComponent(
            static fn ($component): bool => $component instanceof View && $component->getKey(isAbsolute: false) === 'constants',
        );
        $editorGroup = $table instanceof View ? $table->getChildSchema()->getComponent(
            static fn ($component): bool => $component instanceof Group && $component->getKey(isAbsolute: false) === 'legal-editor',
        ) : null;

        if ($this->legalLanguage !== PublicLegalContent::DEFAULT_LOCALE) {
            unset($this->data[$this->legalEditorStatePath()]);
        }

        $this->legalTab = $pane;
        $this->legalLanguage = $locale;
        if ($editorGroup instanceof Group) {
            $editorGroup->clearCachedChildSchemas();
        }

        $statePath = $this->legalEditorStatePath();
        $value = $locale === PublicLegalContent::DEFAULT_LOCALE
            ? ($this->data[$statePath] ?? null)
            : (PublicLegalContent::translations($this->globalSettingsRecord())[$locale][self::LEGAL_SECTIONS[$pane]['field']] ?? null);
        $editor = $this->form->getComponentByStatePath($statePath);
        if ($editor instanceof RichEditor && ! is_array($value)) {
            $editor->state(is_string($value) ? RichTextDocument::forEditor($value) : $value);
        }
        unset($this->constantRows, $this->constantTable);
    }

    public function persistActiveLegalEditor(?string $pane = null, ?string $locale = null): bool
    {
        // A delayed blur must never save a different document.
        if (! $this->legalEditorOpen || ($pane !== null && $pane !== $this->legalTab)
            || ($locale !== null && $locale !== $this->legalLanguage)) {
            return true;
        }

        $field = $this->legalLanguage === PublicLegalContent::DEFAULT_LOCALE
            ? $this->legalEditorStatePath() : 'legal_translations';
        $saved = $this->persistChangedFields([$field]);
        unset($this->constantRows, $this->constantTable);

        return $saved;
    }

    /**
     * The editor's Livewire state is a TipTap document, not stored HTML.
     * Use Filament's own RichEditor state cast before passing it to the model.
     */
    private function persistedEditorValue(string $field): mixed
    {
        if ($field === 'scrollbar_track_color') {
            return PublicAppearance::scrollbarTrackColorFromEditor(
                $this->data['scrollbar_track_hex'] ?? null,
                $this->data['scrollbar_track_opacity'] ?? null,
            );
        }

        if ($this->legalEditorStatePath() !== $field) {
            return $this->data[$field];
        }

        $editor = $this->form->getComponentByStatePath($field);
        if (! $editor instanceof RichEditor) {
            throw ValidationException::withMessages([
                $field => 'The editor could not be accessed. Your changes remain in the current tab; please try again.',
            ]);
        }

        $value = $editor->getState();

        if (! is_string($value)) {
            throw ValidationException::withMessages([
                $field => 'The editor content could not be converted to text. Your changes remain in the current tab.',
            ]);
        }

        return $value;
    }

    /** A draft entry and the saved stops share the directory row grammar. */
    private static function appearanceColorStopEditor(string $surface): Group
    {
        return Group::make([
            Group::make([
                AdminColorControl::make($surface.'_new_stop_color', 'New color')
                    ->hiddenLabel()
                    ->placeholder('Color')
                    ->dehydrated(false),
                AdminControl::text($surface.'_new_stop_position', 'New color position')
                    ->hiddenLabel()
                    ->placeholder('Position')
                    ->integer()->minValue(0)->maxValue(100)
                    ->suffix('%')
                    ->dehydrated(false),
                View::make('filament.support.admin-color-stop-add')
                    ->viewData(['surface' => $surface]),
            ])->columns(['default' => 3])
                ->extraAttributes(['class' => 'admin-color-stop-entry'])
                ->columnSpanFull(),
            self::appearanceColorStops($surface),
        ])->columns(1)->columnSpanFull();
    }

    private static function appearanceColorStops(string $surface): AdminColorStopList
    {
        return AdminColorStopList::make($surface.'_gradient_stops')
            ->label('Colors')
            ->hiddenLabel()
            ->columns(['default' => 2])
            ->schema([
                AdminColorControl::make('color', 'Color')
                    ->hiddenLabel()
                    ->required()
                    ->live(),
                TextInput::make('position')
                    ->label('Position')
                    ->hiddenLabel()
                    ->integer()
                    ->minValue(0)
                    ->maxValue(100)
                    ->suffix('%')
                    ->required()
                    ->live(onBlur: true),
            ])
            ->minItems(2)
            ->maxItems(PublicAppearance::MAX_STOPS)
            ->defaultItems(2)
            ->reorderable(false)
            ->cloneable(false)
            ->collapsible(false)
            ->addable(false)
            ->deletable()
            ->live()
            ->afterStateUpdated(function ($livewire) use ($surface): void {
                if ($livewire instanceof self) {
                    $livewire->persistAppearanceStops($surface);
                }
            })
            ->columnSpanFull();
    }

    public function addAppearanceStop(string $surface): bool
    {
        if (! is_array($this->data) || ! in_array($surface, PublicAppearance::SURFACE_PREFIXES, true)) {
            return false;
        }

        $record = PublicContentSetting::general();
        $modeField = $surface.'_mode';
        if (! PublicAppearance::surfaceEnabled($record, $surface)
            || ! PublicAppearance::isGradient(PublicAppearance::normalizeMode($record->getAttribute($modeField), $modeField))) {
            return false;
        }

        $field = $surface.'_gradient_stops';
        $colorField = $surface.'_new_stop_color';
        $positionField = $surface.'_new_stop_position';
        $previous = $this->data[$field] ?? null;
        $stops = is_array($previous) ? array_values($previous) : PublicAppearance::stops($record, $surface);
        $stops[] = [
            'color' => $this->data[$colorField] ?? null,
            'position' => $this->data[$positionField] ?? null,
        ];

        if (! $this->saveAppearanceStops($surface, $stops)) {
            $this->data[$field] = $previous;

            return false;
        }

        $this->data[$colorField] = null;
        $this->data[$positionField] = null;

        return true;
    }

    public function persistAppearanceStops(string $surface): void
    {
        if (! is_array($this->data) || ! in_array($surface, PublicAppearance::SURFACE_PREFIXES, true)) {
            return;
        }

        $entries = $this->data[$surface.'_gradient_stops'] ?? null;
        if (! is_array($entries)) {
            return;
        }

        $this->saveAppearanceStops($surface, array_values($entries));
    }

    // Retain the established background editor method contract.
    public function persistAppearanceColor(string $slot, mixed $value): void
    {
        $this->persistSurfaceColor('background', $slot, $value);
    }

    public function persistAppearanceMode(): void
    {
        $this->persistSurfaceMode('background');
    }

    public function persistSurfaceColor(string $surface, string $slot, mixed $value): void
    {
        if (! is_array($this->data) || ! in_array($surface, PublicAppearance::SURFACE_PREFIXES, true)) {
            return;
        }

        $mode = $this->data[$surface.'_mode'] ?? PublicAppearance::MODE_SOLID;
        $isGradient = PublicAppearance::isGradient($mode);
        if (! in_array($slot, ['primary', 'secondary'], true) || (! $isGradient && $slot !== 'primary')) {
            return;
        }
        if ($isGradient && is_array($this->globalSettingsRecord()->getAttribute($surface.'_gradient_stops'))) {
            $stops = PublicAppearance::stops($this->globalSettingsRecord(), $surface);
            $index = $slot === 'primary' ? 0 : count($stops) - 1;
            $stops[$index]['color'] = $value;
            $this->data[$surface.'_gradient_stops'] = $stops;
            $field = $surface.'_gradient_stops';
            $this->persistChangedField($field);
        } else {
            $field = $isGradient
                ? $surface.($slot === 'primary' ? '_gradient_start' : '_gradient_end')
                : PublicAppearance::solidColorField($surface);
            $this->data[$field] = $value;
            $this->persistChangedFields($isGradient ? [$field] : [$surface.'_mode', $field]);
        }

        $this->data[$surface.'_enabled'] = PublicAppearance::surfaceEnabled($this->globalSettingsRecord(), $surface);
        $this->syncAppearanceControlState();
    }

    public function persistSurfaceEnabled(string $surface, bool $enabled): void
    {
        if (! is_array($this->data) || ! in_array($surface, PublicAppearance::SURFACE_PREFIXES, true)) {
            return;
        }

        if ($enabled) {
            $this->persistSurfaceMode($surface);

            return;
        }

        $modeField = $surface.'_mode';
        $mode = $this->data[$modeField] ?? PublicAppearance::MODE_SOLID;
        $this->data[$modeField] = PublicAppearance::disabledMode($mode, $modeField);
        $this->persistChangedFields([$modeField]);
        // The form always presents the configured paint type, even while the
        // persisted mode is inactive and the panel body is disabled.
        $this->data[$modeField] = PublicAppearance::editableMode(
            PublicAppearance::normalizeMode($this->globalSettingsRecord()->getAttribute($modeField), $modeField),
        );
        $this->data[$surface.'_enabled'] = PublicAppearance::surfaceEnabled($this->globalSettingsRecord(), $surface);
        $this->syncAppearanceControlState();
    }

    public function persistSurfaceMode(string $surface): void
    {
        if (! is_array($this->data) || ! in_array($surface, PublicAppearance::SURFACE_PREFIXES, true)) {
            return;
        }

        $fields = [$surface.'_mode'];
        if (($this->data[$surface.'_mode'] ?? null) === PublicAppearance::MODE_SOLID) {
            $solidField = PublicAppearance::solidColorField($surface);
            // Legacy dividers may have inherited a CSS default rather than a
            // stored color. Only an explicit switch to Solid materializes the
            // visible fallback; simply opening Global must not change it.
            if ($surface === 'header_divider_paint' && blank($this->data[$solidField] ?? null)) {
                $this->data[$solidField] = PublicAppearance::DEFAULT_DIVIDER_COLOR;
            }
            $fields[] = $solidField;
        }
        $this->persistChangedFields($fields);
        $this->data[$surface.'_enabled'] = PublicAppearance::surfaceEnabled($this->globalSettingsRecord(), $surface);
        $this->syncAppearanceControlState();
    }

    public function syncAppearanceControlState(): void
    {
        if (! is_array($this->data)) {
            return;
        }

        foreach (PublicAppearance::SURFACE_PREFIXES as $surface) {
            $default = match ($surface) {
                'background' => PublicAppearance::DEFAULT_PAGE_COLOR,
                'header_name' => $this->data['header_name_color'] ?? PublicAppearance::DEFAULT_TITLE_GRADIENT_COLOR,
                'header_divider_paint' => $this->data['header_divider_color'] ?? PublicAppearance::DEFAULT_DIVIDER_COLOR,
                default => PublicAppearance::DEFAULT_SURFACE_COLOR,
            };
            $mode = $this->data[$surface.'_mode'] ?? PublicAppearance::MODE_SOLID;
            if (PublicAppearance::isGradient($mode)) {
                $stops = PublicAppearance::stops($this->globalSettingsRecord(), $surface);
                $this->data[$surface.'_primary_color'] = $stops[0]['color'];
                $this->data[$surface.'_secondary_color'] = $stops[count($stops) - 1]['color'];
            } else {
                $this->data[$surface.'_primary_color'] = $this->data[PublicAppearance::solidColorField($surface)] ?? $default;
                $this->data[$surface.'_secondary_color'] = null;
            }
        }
    }

    /** @return list<array{color:string,position:int}> */
    public function appearanceStops(string $surface): array
    {
        abort_unless(in_array($surface, PublicAppearance::SURFACE_PREFIXES, true), 404);

        return PublicAppearance::stops(PublicContentSetting::general(), $surface);
    }

    /** @param list<array{color:mixed,position:mixed}> $stops */
    private function saveAppearanceStops(string $surface, array $stops): bool
    {
        $field = $surface.'_gradient_stops';
        $this->data[$field] = $stops;
        if (! $this->persistChangedFields([$field])) {
            return false;
        }

        $this->syncAppearanceControlState();

        return true;
    }

    public function persistChangedField(string $field): void
    {
        $this->persistChangedFields([$field]);
    }

    /**
     * @param  list<string>  $fields
     * @param  array{field:string,locale:string,html:string}|null  $legalDocument
     */
    private function persistChangedFields(array $fields, ?array $legalDocument = null): bool
    {
        if (! is_array($this->data)) {
            return false;
        }

        $changes = [];
        $expected = [];

        try {
            $record = PublicContentSetting::general();

            foreach ($fields as $field) {
                if ($field === 'legal_translations') {
                    $translations = PublicLegalContent::translations($record);
                    $updatedTranslations = $translations;
                    $locale = $legalDocument['locale'] ?? $this->legalLanguage;
                    if ($locale !== PublicLegalContent::DEFAULT_LOCALE) {
                        $sectionField = $legalDocument['field'] ?? self::LEGAL_SECTIONS[$this->legalTab]['field'];
                        $content = trim($legalDocument['html'] ?? $this->persistedEditorValue($this->legalEditorStatePath()));
                        if ($content !== '' && $content !== '<p></p>') {
                            $updatedTranslations[$locale][$sectionField] = $content;
                        } else {
                            unset($updatedTranslations[$locale][$sectionField]);
                        }
                    }
                    if ($updatedTranslations !== $translations) {
                        $changes[$field] = $updatedTranslations;
                        $expected[$field] = $record->getAttribute($field);
                    }

                    continue;
                }

                if (! in_array($field, self::PERSISTED_FIELDS, true) || ! array_key_exists($field, $this->data)) {
                    continue;
                }

                $candidate = $this->normalizePersistenceValue($field, $legalDocument['html'] ?? $this->persistedEditorValue($field));
                $previous = $this->normalizePersistenceValue($field, $record->getAttribute($field));
                // Opening legacy text does not silently rewrite the stored copy.
                if (in_array($field, [
                    'legal_imprint', 'legal_privacy',
                    'legal_usage_rights', 'legal_disclaimer',
                ], true) && is_string($previous)) {
                    $initial = RichTextDocument::forEditor($previous);
                    if ($candidate === trim($initial)) {
                        continue;
                    }
                    // Legacy Markdown emits structural newlines and may
                    // normalize into a slightly different HTML serialization.
                    // Opening and leaving it is still not an authored edit.
                    if (! RichTextDocument::isVisual($previous)
                        && (self::LEGAL_SECTIONS[$this->legalTab]['field'] ?? null) === $field) {
                        $editor = $this->form->getComponentByStatePath($field);
                        if ($editor instanceof RichEditor
                            && $candidate === $editor->getTipTapEditor()->setContent($initial)->getHTML()) {
                            continue;
                        }
                    }
                }
                if ($candidate !== $previous) {
                    $changes[$field] = $candidate;
                }
            }

            if ($changes === []) {
                return true;
            }

            $updated = app(AdminSettingsService::class)->updatePublicContent($record, $changes, $expected);
            $this->settingsRecord = null;
            if (! $updated->wasChanged()) {
                return true;
            }
            foreach (array_keys($changes) as $field) {
                // Do not replace a still-mounted RichEditor's TipTap document
                // with stored HTML. Filament owns that client-side state.
                if ($field === 'legal_translations' || ($this->legalEditorOpen && $this->legalEditorStatePath() === $field)) {
                    continue;
                }

                $value = $updated->getAttribute($field);
                // The native title-size Select uses string-valued boolean options.
                $this->data[$field] = $field === 'header_name_auto_scale'
                    ? ((bool) $value ? '1' : '0')
                    : $value;
            }
            if (array_intersect(array_keys($changes), [
                'legal_translations',
                'legal_imprint',
                'legal_privacy',
                'legal_usage_rights',
                'legal_disclaimer',
                'favicon_media_asset_id',
                'frame_style',
                'scrollbar_enabled',
                'scrollbar_width',
                'scrollbar_color_mode',
                'scrollbar_thumb_color',
                'scrollbar_track_color',
                'scrollbar_show_arrows',
                'menu_type',
                'menu_alignment',
                'navigation_visible',
                'navigation_width',
                'footer_enabled',
                'legal_page_enabled',
                'legal_page_sections',
                'public_email',
                'public_email_show_icon',
                'footer_contact_action_text',
                'footer_contact_action_show_icon',
                'footer_width',
                'footer_contact_mode',
                'footer_show_external_links',
                'footer_show_site_title',
                'footer_show_copyright',
                'footer_show_contact_form',
                'footer_show_legal_links',
                'page_width',
                'regional_format',
                'number_format',
                'time_format',
                'time_zone',
                'footer_divider_mode',
                'background_mode',
                'background_color',
                'background_gradient_start',
                'background_gradient_end',
                'background_gradient_angle',
                'menu_background_mode',
                'menu_background_color',
                'menu_background_gradient_start',
                'menu_background_gradient_end',
                'menu_background_gradient_angle',
                'page_background_mode',
                'page_background_color',
                'page_background_gradient_start',
                'page_background_gradient_end',
                'page_background_gradient_angle',
                'background_gradient_stops',
                'background_gradient_repeating',
                'background_gradient_repeat_span',
                'background_gradient_center_x',
                'background_gradient_center_y',
                'background_gradient_shape',
                'menu_background_gradient_stops',
                'menu_background_gradient_repeating',
                'menu_background_gradient_repeat_span',
                'menu_background_gradient_center_x',
                'menu_background_gradient_center_y',
                'menu_background_gradient_shape',
                'page_background_gradient_stops',
                'page_background_gradient_repeating',
                'page_background_gradient_repeat_span',
                'page_background_gradient_center_x',
                'page_background_gradient_center_y',
                'page_background_gradient_shape',
                'header_name_mode',
                'header_name_gradient_start',
                'header_name_gradient_end',
                'header_name_gradient_angle',
                'header_name_gradient_stops',
                'header_name_gradient_repeating',
                'header_name_gradient_repeat_span',
                'header_name_gradient_center_x',
                'header_name_gradient_center_y',
                'header_name_gradient_shape',
                'header_name_visible',
                'header_name_text',
                'header_name_alignment',
                'header_name_mobile_alignment',
                'header_name_position',
                'header_name_caps',
                'header_name_color',
                'header_name_size',
                'header_name_min_size',
                'header_divider_mode',
                'header_divider_color',
                'header_divider_paint_mode',
                'header_divider_paint_gradient_start',
                'header_divider_paint_gradient_end',
                'header_divider_paint_gradient_angle',
                'header_divider_paint_gradient_stops',
                'header_divider_paint_gradient_repeating',
                'header_divider_paint_gradient_repeat_span',
                'header_divider_paint_gradient_center_x',
                'header_divider_paint_gradient_center_y',
                'header_divider_paint_gradient_shape',
                'header_name_auto_scale',
                'public_page_width',
                'public_content_padding',
            ]) !== []) {
                $this->dispatch('global-appearance-updated');
            }

            app(AdminNotifier::class)->notification(
                'Changes saved',
                implode(', ', array_map($this->persistenceFeedbackLabel(...), array_keys($changes))).' updated.',
                'success',
            );

            return true;
        } catch (ValidationException $exception) {
            // Inline Filament error rows are not the Admin error surface.
            // Retain the editor document, including on an attempted tab switch.
            $message = collect($exception->errors())->flatten()
                ->filter(static fn (mixed $message): bool => is_string($message))
                ->unique()->implode(' ');
            app(AdminNotifier::class)->notification(
                count($fields) === 1 ? $this->persistenceFeedbackLabel($fields[0]).' not saved' : 'Changes not saved',
                $message !== '' ? $message : 'This setting could not be saved. Your changes remain in the editor.',
                'danger',
            );

            return false;
        } catch (Throwable $exception) {
            report($exception);
            app(AdminNotifier::class)->notification(
                count($fields) === 1 ? $this->persistenceFeedbackLabel($fields[0]).' not saved' : 'Changes not saved',
                'An unexpected error occurred. Your changes remain in the editor; please try again.',
                'danger',
            );

            return false;
        }
    }

    private static function persist(string $field): Closure
    {
        return static function ($livewire) use ($field): void {
            if ($livewire instanceof self) {
                $livewire->persistChangedField($field);
            }
        };
    }

    private static function publicEmailLabel(): HtmlString
    {
        return self::helpLabel(
            'Public email',
            'About public email',
            'Used by published Public email contact components. Leave this empty if no public email address should be shown.',
        );
    }

    private static function contactRecipientLabel(): HtmlString
    {
        return self::helpLabel(
            'Contact form recipient',
            'About contact form delivery',
            'Contact-form messages are delivered privately to this address. It can be different from the public email.',
        );
    }

    private static function regionalDatesLabel(): HtmlString
    {
        return self::helpLabel(
            'Dates',
            'About public date formats',
            'Controls how structured dates are displayed on the public website, including Exhibition dates. Artist-entered free-text dates and administrator date preferences are unchanged.',
        );
    }

    private static function regionalNumbersLabel(): HtmlString
    {
        return self::helpLabel(
            'Numbers',
            'About public number formats',
            'Controls decimal and thousands separators for numerical values formatted on the public website. Stored values and administrator number preferences are unchanged.',
        );
    }

    private static function regionalTimeLabel(): HtmlString
    {
        return self::helpLabel(
            'Time',
            'About public time formats',
            'Controls 12-hour or 24-hour time display on the public website. It does not change event timestamps or administrator preferences.',
        );
    }

    private static function regionalTimeZoneLabel(): HtmlString
    {
        return self::helpLabel(
            'Time zone',
            'About public time zones',
            'Displays public timestamps in the selected named time zone, including automatic daylight-saving changes. Date-only artwork and exhibition values are not shifted.',
        );
    }

    private static function helpLabel(string $label, string $title, string $body): HtmlString
    {
        return AdminHelp::label(__($label), __($title), __($body));
    }

    private function persistenceFeedbackLabel(string $field): string
    {
        return match ($field) {
            'favicon_media_asset_id' => 'Favicon',
            'frame_style' => 'Frame style',
            'menu_type' => 'Menu type',
            'menu_alignment' => 'Menu alignment',
            'contact_recipient_email' => 'Contact form recipient',
            'public_email' => 'Public email',
            'public_email_show_icon' => 'Public email icon',
            'footer_contact_action_text' => 'Contact form button',
            'footer_contact_action_show_icon' => 'Contact form button icon',
            'legal_translations' => 'Legal translations',
            'legal_disclaimer' => 'External Links Notice',
            'legal_imprint' => 'Imprint',
            'legal_privacy' => 'Privacy Policy',
            'legal_usage_rights' => 'Copyright & AI Use',
            'regional_format' => 'Public date format',
            'number_format' => 'Public number format',
            'time_format' => 'Public time format',
            'time_zone' => 'Public time zone',
            'default_media_copyright_notice' => 'Copyright Notice',
            'background_mode' => 'Background',
            'background_color' => 'Background color',
            'background_gradient_start' => 'Background gradient start color',
            'background_gradient_end' => 'Background gradient end color',
            'background_gradient_angle' => 'Background gradient angle',
            'menu_background_mode' => 'Menu',
            'page_background_mode' => 'Page',
            'header_name_visible' => 'Artist title visibility',
            'header_name_text' => 'Title',
            'header_name_alignment' => 'Title alignment',
            'header_name_mobile_alignment' => 'Narrow-screen title alignment',
            'header_name_position' => 'Artist name position',
            'header_name_caps' => 'Artist name lettering',
            'header_name_color' => 'Artist name color',
            'header_name_mode' => 'Artist title paint',
            'header_name_size' => 'Artist name size',
            'header_name_min_size' => 'Minimum responsive name size',
            'header_divider_mode' => 'Menu and page divider',
            'header_divider_color' => 'Divider color',
            'header_divider_paint_mode' => 'Divider color mode',
            'header_name_auto_scale' => 'Responsive name size',
            'public_page_width' => 'Public page width',
            'public_content_padding' => 'Public content padding',
            'navigation_nesting_enabled' => 'Navigation nesting',
            default => str($field)->replace('_', ' ')->headline()->toString(),
        };
    }

    private function normalizePersistenceValue(string $field, mixed $value): mixed
    {
        if (array_key_exists($field, PublicAppearance::SCROLLBAR_DEFAULTS)) {
            return PublicAppearance::normalizeScrollbarField($field, $value);
        }

        return match ($field) {
            'favicon_media_asset_id' => is_numeric($value) ? (int) $value : null,
            // Filament represents numeric option keys as integers even for
            // untouched values when saving another field in the same dialog.
            'time_format' => is_int($value) ? (string) $value : $value,
            'background_mode', 'menu_background_mode', 'page_background_mode', 'header_name_mode', 'header_divider_paint_mode' => $value === PublicAppearance::MODE_DEFAULT || $value === '' ? null : $value,
            'background_color', 'background_gradient_start', 'background_gradient_end',
            'menu_background_color', 'menu_background_gradient_start', 'menu_background_gradient_end',
            'page_background_color', 'page_background_gradient_start', 'page_background_gradient_end',
            'header_name_color', 'header_name_gradient_start', 'header_name_gradient_end', 'header_divider_color',
            'header_divider_paint_gradient_start', 'header_divider_paint_gradient_end' => $this->normalizeColorCandidate($value),
            'background_gradient_angle', 'menu_background_gradient_angle', 'page_background_gradient_angle', 'header_name_gradient_angle', 'header_divider_paint_gradient_angle' => is_numeric($value) && (string) (int) $value === trim((string) $value) ? (int) $value : ($value === '' ? null : $value),
            'background_gradient_stops', 'menu_background_gradient_stops', 'page_background_gradient_stops', 'header_name_gradient_stops', 'header_divider_paint_gradient_stops' => is_array($value) ? PublicAppearance::normalizeStops($value, $field) : $value,
            'background_gradient_repeating', 'menu_background_gradient_repeating', 'page_background_gradient_repeating', 'header_name_gradient_repeating', 'header_divider_paint_gradient_repeating' => (bool) $value,
            'background_gradient_repeat_span', 'menu_background_gradient_repeat_span', 'page_background_gradient_repeat_span', 'header_name_gradient_repeat_span', 'header_divider_paint_gradient_repeat_span',
            'background_gradient_center_x', 'menu_background_gradient_center_x', 'page_background_gradient_center_y', 'header_name_gradient_center_x', 'header_name_gradient_center_y', 'header_divider_paint_gradient_center_x', 'header_divider_paint_gradient_center_y',
            'background_gradient_center_y', 'menu_background_gradient_center_y', 'page_background_gradient_center_x' => is_numeric($value) ? (int) $value : $value,
            'header_name_visible', 'header_name_auto_scale', 'navigation_visible', 'footer_enabled', 'legal_page_enabled',
            'footer_show_external_links', 'footer_show_site_title', 'footer_show_copyright', 'footer_show_contact_form', 'footer_show_legal_links', 'public_email_show_icon', 'footer_contact_action_show_icon' => (bool) $value,
            'header_name_size', 'header_name_min_size', 'public_page_width', 'public_content_padding' => is_numeric($value) && (string) (int) $value === trim((string) $value) ? (int) $value : $value,
            'public_email', 'contact_recipient_email', 'footer_contact_action_text' => $value === '' ? null : $value,
            'default_media_copyright_notice' => is_string($value) || $value === null
                ? PublicContentSetting::normalizeDefaultCopyrightNotice($value)
                : $value,
            'legal_disclaimer', 'legal_imprint', 'legal_privacy', 'legal_usage_rights' => is_string($value)
                ? (RichTextDocument::plainText($value) === '' ? null : trim($value))
                : $value,
            default => $value,
        };
    }

    private function normalizeColorCandidate(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        $value = trim($value);
        if ($value === '') {
            return null;
        }

        $candidate = strtoupper(str_starts_with($value, '#') ? $value : '#'.$value);

        return preg_match('/^#[0-9A-F]{6}$/', $candidate) === 1 ? $candidate : $value;
    }

    private function globalSettingsRecord(): PublicContentSetting
    {
        return $this->settingsRecord ??= PublicContentSetting::general();
    }

    /** @return array<string, string> */
    private static function commitOnEnterAttributes(): array
    {
        return ['x-on:keydown.enter.prevent' => '$event.target.blur()'];
    }
}
