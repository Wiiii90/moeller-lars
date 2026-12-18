<?php

namespace App\Filament\Support\Controls;

use App\Domain\Content\RegionalFormats;
use App\Domain\Content\SafeLinkPolicy;
use App\Filament\Support\AdminHelp;
use App\Filament\Support\AdminIcon;
use App\Support\AccountEmail;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\MarkdownEditor;
use Filament\Forms\Components\OneTimeCodeInput;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TextInput\Actions\HidePasswordAction;
use Filament\Forms\Components\TextInput\Actions\ShowPasswordAction;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ViewField;
use Filament\Schemas\Components\Component;
use Filament\Support\Enums\IconSize;
use Illuminate\Support\HtmlString;

final class AdminControl
{
    public const SEARCH_DEBOUNCE_MS = 300;

    private const WRAPPER_CLASS = 'admin-control-field admin-form-controls';

    public static function register(): void
    {
        TextInput::configureUsing(fn (TextInput $field) => self::decorate($field));
        ShowPasswordAction::configureUsing(static fn (ShowPasswordAction $action): ShowPasswordAction => $action
            ->icon(AdminIcon::RevealPassword->value)
            ->extraAttributes(['class' => 'admin-icon-action'], merge: true));
        HidePasswordAction::configureUsing(static fn (HidePasswordAction $action): HidePasswordAction => $action
            ->icon(AdminIcon::HidePassword->value)
            ->extraAttributes(['class' => 'admin-icon-action'], merge: true));
        Textarea::configureUsing(fn (Textarea $field) => self::decorate($field));
        Select::configureUsing(fn (Select $field) => self::decorate($field));
        Checkbox::configureUsing(fn (Checkbox $field) => self::decorate($field));
        CheckboxList::configureUsing(fn (CheckboxList $field) => self::decorate($field));
        Toggle::configureUsing(fn (Toggle $field) => self::decorateToggle($field));
        DatePicker::configureUsing(fn (DatePicker $field) => self::decorate($field)
            ->displayFormat(fn (): string => RegionalFormats::pickerDateFormat()));
        DateTimePicker::configureUsing(fn (DateTimePicker $field) => self::decorate($field)
            ->displayFormat(fn (): string => RegionalFormats::pickerDateTimeFormat())
            ->timezone(fn (): string => RegionalFormats::adminTimeZone())
            // One canonical calendar affordance for native and custom date/time
            // controls; the picker remains Filament-owned, including click-away.
            ->suffixIcon(static fn (DateTimePicker $component): ?string => $component->hasDate()
                ? 'heroicon-o-calendar-days'
                : null, isInline: true));
        FileUpload::configureUsing(fn (FileUpload $field) => self::decorate($field));
        MarkdownEditor::configureUsing(fn (MarkdownEditor $field) => self::decorate($field));
        RichEditor::configureUsing(fn (RichEditor $field) => self::decorate($field));
        OneTimeCodeInput::configureUsing(fn (OneTimeCodeInput $field) => self::decorate($field)
            ->extraInputAttributes([
                'data-1p-ignore' => 'true',
                'data-bwignore' => 'true',
                'data-lpignore' => 'true',
            ], merge: true));
        ColorPicker::configureUsing(fn (ColorPicker $field) => self::decorate($field));
    }

    /**
     * Native Filament action on the shared padded icon-and-label surface.
     * Rendering changes only; preserve the caller's action and validation.
     */
    public static function labeledAction(Action $action, AdminIcon $icon, string $label, bool $responsive = false): Action
    {
        return $action
            ->icon($icon->value)
            ->iconSize(IconSize::Small)
            ->button()
            ->color('gray')
            ->label(new HtmlString('<span class="admin-action__label">'.e($label).'</span>'))
            ->tooltip($label)
            ->extraAttributes([
                'class' => 'admin-action admin-action--with-icon'.($responsive ? ' admin-action--responsive' : ''),
                'aria-label' => e($label),
            ], merge: true);
    }

    public static function text(string $name, ?string $label = null): TextInput
    {
        return self::label(self::decorate(TextInput::make($name)), $label);
    }

    /**
     * One editable text field, one real listbox and one caret.
     * Values are chosen without a native datalist or a creation dialog;
     * the editorial domain creates unknown names at the existing save boundary.
     *
     * @param  list<string>|\Closure():list<string>  $values
     */
    public static function catalogCombo(string $name, string $label, array|\Closure $values, string $help): ViewField
    {
        return self::decorate(ViewField::make($name))
            ->label(AdminHelp::label($label, $label.' directory help', $help))
            ->view('filament.forms.components.admin-catalog-combo')
            ->viewData(static function () use ($values, $label): array {
                // Schema construction also occurs during non-rendering actions.
                // Read the directory when the field is rendered, after any save.
                $items = $values instanceof \Closure ? $values() : $values;

                return [
                    'options' => array_values(array_unique(array_filter($items, 'is_string'))),
                    'accessibleLabel' => $label,
                    'placeholder' => 'Enter or choose '.strtolower($label),
                ];
            });
    }

    /**
     * Normalize account identity before validation (including uniqueness) and
     * submission. Ordinary contact addresses retain their own field contract.
     *
     * @template T of Component
     *
     * @param  T  $field
     * @return T
     */
    public static function accountEmail(Component $field): Component
    {
        return $field
            ->mutateStateForValidationUsing(AccountEmail::normalizeInput(...))
            ->mutateDehydratedStateUsing(AccountEmail::normalizeInput(...));
    }

    public static function email(string $name, ?string $label = null): TextInput
    {
        return self::text($name, $label)->email();
    }

    /**
     * Website entry accepts a bare domain such as www.example.de and stores
     * an absolute, validated HTTP URL. Explicit HTTPS input remains HTTPS.
     * Native type=url validation is not used because it blocks host-first
     * input before server normalization.
     */
    public static function url(string $name, ?string $label = null): TextInput
    {
        return self::webUrl(self::text($name, $label));
    }

    public static function webUrl(TextInput $field): TextInput
    {
        return $field
            ->rule(static fn (): \Closure => static function (string $attribute, mixed $value, \Closure $fail): void {
                if ($value === null || $value === '') {
                    return;
                }
                if (! is_string($value) || app(SafeLinkPolicy::class)->normalizeHttpUrl($value) === null) {
                    $fail('Enter a website address such as www.example.de, http://example.de or https://example.de.');
                }
            })
            ->dehydrateStateUsing(static fn (mixed $state): mixed => is_string($state)
                    ? (app(SafeLinkPolicy::class)->normalizeHttpUrl($state) ?? $state)
                    : $state
            );
    }

    public static function number(string $name, ?string $label = null): TextInput
    {
        return self::text($name, $label)->numeric();
    }

    public static function textarea(string $name, ?string $label = null): Textarea
    {
        return self::label(self::decorate(Textarea::make($name)), $label);
    }

    public static function select(string $name, ?string $label = null): Select
    {
        return self::label(self::decorate(Select::make($name)), $label);
    }

    public static function timeZone(string $name): Select
    {
        return self::select($name)
            ->options(static fn (Select $component): array => RegionalFormats::suggestedTimeZoneOptions($component->getState()))
            ->searchable()
            ->searchDebounce(self::SEARCH_DEBOUNCE_MS)
            ->getSearchResultsUsing(static fn (string $search): array => RegionalFormats::searchTimeZoneOptions($search))
            ->getOptionLabelUsing(static fn (mixed $value): ?string => is_string($value)
                ? (RegionalFormats::timeZoneOptions()[$value] ?? null)
                : null)
            ->optionsLimit(count(RegionalFormats::timeZoneOptions()))
            ->in(array_keys(RegionalFormats::timeZoneOptions()));
    }

    public static function checkbox(string $name, ?string $label = null): Checkbox
    {
        return self::label(self::decorate(Checkbox::make($name)), $label);
    }

    public static function checkboxList(string $name, ?string $label = null): CheckboxList
    {
        return self::label(self::decorate(CheckboxList::make($name)), $label)
            ->gridDirection('row');
    }

    public static function toggle(string $name, ?string $label = null): Toggle
    {
        return self::label(self::decorate(Toggle::make($name)), $label);
    }

    public static function date(string $name, ?string $label = null): DatePicker
    {
        return self::label(self::decorate(DatePicker::make($name)), $label);
    }

    public static function dateTime(string $name, ?string $label = null): DateTimePicker
    {
        return self::label(self::decorate(DateTimePicker::make($name)), $label);
    }

    public static function file(string $name, ?string $label = null): FileUpload
    {
        return self::label(self::decorate(FileUpload::make($name)), $label);
    }

    /**
     * Filament 5 renders Toggle as an Alpine switch button, not an input.
     * Its click updates the entangled state but does not generate a native
     * change event. Edit dialogs and explicitly opted-in Stage controls
     * already have a native change owner; bridge the completed switch click
     * into that existing event path instead of sending a second request.
     * The capture listener runs before Filament's own click, and nextTick
     * fires only after Alpine has applied the new state.
     */
    private static function decorateToggle(Toggle $field): Toggle
    {
        return self::decorate($field)
            ->extraAttributes(['class' => 'admin-split-toggle'], merge: true)
            ->extraAlpineAttributes([
                'x-on:click.capture' => <<<'JS'
                if ($el.closest('.admin-dialog--edit') || $el.hasAttribute('data-admin-native-change')) {
                    $nextTick(() => $el.dispatchEvent(new Event('change', { bubbles: true })))
                }
                JS,
            ]);
    }

    /** @template T of \Filament\Forms\Components\Field
     * @param  T  $field
     * @return T
     */
    public static function decorate($field)
    {
        if ($field instanceof Select) {
            // Admin selects never invent a "Select an option" entry. A real
            // selected value (or a blank optional state) is authoritative.
            // An explicit semantic null choice must opt in with both a label
            // and selectablePlaceholder(true) (see HierarchyParentField).
            $field->placeholder('')->selectablePlaceholder(false);
            self::bridgeEditStateChange($field);
        } elseif ($field instanceof DateTimePicker && ! $field->isNative()) {
            self::bridgeEditStateChange($field);
        }

        return $field->extraFieldWrapperAttributes([
            'class' => self::WRAPPER_CLASS
                .(($field instanceof TextInput || $field instanceof Select) ? ' admin-panel-inline-field' : ''),
            'data-admin-control' => $field->getName(),
        ], merge: true);
    }

    private static function bridgeEditStateChange(Select|DateTimePicker $field): void
    {
        $field->extraAlpineAttributes([
            'x-init' => <<<'JS'
                if (typeof state !== 'undefined' && $el.dataset.adminEditChangeOwner !== 'livewire') {
                    $watch('state', (value, previous) => {
                        if (value === previous || ! $el.closest('.admin-dialog--edit')) return
                        $nextTick(() => $el.dispatchEvent(new Event('change', { bubbles: true })))
                    })
                }
                JS,
        ], merge: true);
    }

    /** @template T of \Filament\Forms\Components\Field
     * @param  T  $field
     * @return T
     */
    private static function label($field, ?string $label)
    {
        return $label === null ? $field : $field->label($label);
    }
}
