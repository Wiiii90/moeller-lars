<?php

namespace App\Filament\Support\Controls;

use Closure;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Illuminate\Support\Js;

/**
 * One reusable enable-and-configure panel for Filament schemas, shared by
 * Stage autosave and Edit modal forms. It does not own domain persistence.
 */
final class AdminPanelControl
{
    /** @param list<mixed> $fields
     * @param  array<string, int>  $bodyColumns
     *                                           The optional unlined surface and compact field-row layout are panel
     *                                           presentation variants. The original Filament fields keep their own
     *                                           state, labels, validation, and event handling.
     */
    public static function make(string $title, string $enabledField, array $fields, ?Closure $onUpdated = null, bool $collapsible = true, array $bodyColumns = ['default' => 2], bool $unlinedFields = false, bool $compactRows = true, bool $hideWhenDisabled = false, ?bool $defaultEnabled = null, ?Toggle $toggleControl = null, bool $saveDisabledValues = false): Group
    {
        $toggle = ($toggleControl ?? AdminControl::toggle($enabledField, $title))
            ->inline()
            ->extraFieldWrapperAttributes(['class' => 'admin-option-panel__switch'], merge: true);
        // Caller-owned toggles may use a single native Edit change event.
        // Do not impose a second eager Livewire request on their autosave.
        if ($toggleControl === null) {
            $toggle->live();
        }
        if ($defaultEnabled !== null) {
            $toggle->default($defaultEnabled);
        }
        if ($onUpdated instanceof Closure) {
            $toggle->afterStateUpdated($onUpdated);
        }

        // A disclosure controls presentation only. Enabling/disabling the
        // option remains exclusively owned by its switch and save callback.
        $header = $collapsible
            ? Group::make([
                $toggle,
                View::make('filament.support.admin-panel-disclosure'),
            ])->columns(['default' => 2])->extraAttributes(['class' => 'admin-option-panel__header'])
            : $toggle->columnSpanFull();

        // A collapsible configuration panel can always be inspected, even
        // while its master option is off. Only non-disclosure display-only
        // surfaces (such as a map preview) may disappear when disabled.
        if ($collapsible && $hideWhenDisabled) {
            throw new \InvalidArgumentException('A collapsible configuration panel must remain inspectable when disabled.');
        }
        $bodyVisibility = $collapsible
            ? 'expanded'
            : ($hideWhenDisabled ? '$get('.Js::from($enabledField).')' : null);

        $isBodyDisabled = static fn (Get $get): bool => ! (bool) $get($enabledField);
        $body = Group::make($fields)
            ->disabled($isBodyDisabled)
            ->visibleJs($bodyVisibility)
            ->extraAttributes(fn (Get $get): array => [
                'class' => 'admin-option-panel__body',
                'data-admin-panel-disabled' => $isBodyDisabled($get) ? 'true' : 'false',
            ])
            ->columns($bodyColumns)
            ->columnSpanFull();
        if ($saveDisabledValues) {
            $body->saved();
        }

        $classes = 'admin-option-panel'
            .($collapsible ? ' admin-option-panel--collapsible' : '')
            .($unlinedFields ? ' admin-option-panel--unlined-fields' : '')
            .($compactRows ? ' admin-option-panel--compact-rows' : '');

        return Group::make([$header, $body])
            ->columns(1)
            ->extraAttributes(fn (Group $component, Get $get): array => $collapsible
                ? [
                    'class' => $classes,
                    // Seed ordinary Alpine properties from the hydrated form.
                    // Keep the absolute field path in data, not executable JS.
                    // Access the Livewire magic in an Alpine expression rather
                    // than through a getter/setter on a merged Alpine scope.
                    'data-admin-panel-enabled-path' => $component->resolveRelativeStatePath($enabledField),
                    'x-data' => '{ expanded: '.((bool) $get($enabledField) ? 'true' : 'false').', disclosureOverride: null }',
                    'x-effect' => 'expanded = disclosureOverride ?? Boolean($wire.$get($el.dataset.adminPanelEnabledPath))',
                ]
                : ['class' => $classes])
            ->columnSpanFull();
    }

    /**
     * Independent personal preferences in one collapsible Settings-only
     * panel. A disclosure is not a master enable switch: each existing
     * toggle keeps its own persistence, state and effect.
     *
     * @param  list<mixed>  $fields
     */
    public static function settings(string $title, array $fields, int $columns = 2): Group
    {
        return Group::make([
            View::make('filament.support.admin-panel-heading')
                ->viewData(['title' => $title])
                ->columnSpanFull(),
            Group::make($fields)
                ->columns(['default' => 1, 'md' => max(1, $columns)])
                ->visibleJs('expanded')
                ->extraAttributes(['class' => 'admin-option-panel__body'])
                ->columnSpanFull(),
        ])
            ->columns(1)
            ->extraAttributes([
                'class' => 'admin-option-panel admin-option-panel--compact-rows admin-option-panel--collapsible',
                'x-data' => '{ expanded: true, disclosureOverride: null }',
            ])
            ->columnSpanFull();
    }

    /** Heading and inline fields with neither a switch nor a disclosure.
     *
     * @param  list<mixed>  $fields
     */
    public static function section(string $title, array $fields): Group
    {
        return Group::make([
            View::make('filament.support.admin-panel-heading')
                ->viewData(['title' => $title, 'disclosure' => false])
                ->columnSpanFull(),
            Group::make($fields)
                ->columns(1)
                ->extraAttributes(['class' => 'admin-option-panel__body'])
                ->columnSpanFull(),
        ])
            ->columns(1)
            ->extraAttributes(['class' => 'admin-option-panel admin-option-panel--compact-rows admin-option-panel--section'])
            ->columnSpanFull();
    }

    /**
     * One full-width labeled input followed by a compact right-aligned
     * independent Checkbox. The row never collapses into stacked label/Hide
     * controls because the panel uses its own responsive two-track grammar.
     */
    public static function trailingCheckboxRow(mixed $field, Checkbox $checkbox): Grid
    {
        return Grid::make()->columns(['default' => 2])
            ->schema([$field, $checkbox])
            ->extraAttributes(['class' => 'admin-option-panel__trailing-checkbox-row'])
            ->columnSpanFull();
    }

    /**
     * One shared, panel-width responsive row for a two-field pair or
     * Heading Text (half) + Alignment and Divider (quarters).
     * A compact pair is reserved for short related values (such as color and
     * opacity); it keeps two tracks in a narrow Stage until the shared compact
     * panel-width breakpoint. State stays with the original Filament fields.
     *
     * @param  list<mixed>  $fields
     */
    public static function inlineFields(array $fields, bool $leadingHalf = false, bool $compactPair = false): Group
    {
        $count = count($fields);
        if (! in_array($count, [2, 3], true) || ($leadingHalf && $count !== 3) || ($compactPair && $count !== 2)) {
            throw new \InvalidArgumentException('Panel inline rows require two fields, or three with a leading half-width field.');
        }

        return Group::make($fields)
            ->columns(['default' => $count])
            ->extraAttributes([
                'class' => 'admin-option-panel__inline-fields'
                    .($leadingHalf ? ' admin-option-panel__inline-fields--leading-half' : '')
                    .($compactPair ? ' admin-option-panel__inline-fields--compact-pair' : ''),
            ]);
    }

    /**
     * Keep a prerequisite and optional independent fields in the left column.
     * Dependent checkboxes stay to the right, beginning on the same row.
     * Each original field owns its disabled state and persistence behavior.
     *
     * @param  list<Checkbox|Group>  $dependents
     * @param  list<mixed>  $independent
     */
    public static function dependencyColumns(Checkbox $required, array $dependents, array $independent = []): Group
    {
        foreach ($dependents as $dependent) {
            if ($dependent instanceof Checkbox) {
                $dependent->extraFieldWrapperAttributes(
                    ['class' => 'admin-option-panel__dependency-leaf'],
                    merge: true,
                );
            } else {
                $dependent->extraAttributes(
                    ['class' => 'admin-option-panel__dependency-leaf'],
                    merge: true,
                );
            }
        }

        $left = Group::make([$required, ...$independent])
            ->columns(1)
            ->extraAttributes(['class' => 'admin-option-panel__dependency-independent']);

        $right = Group::make($dependents)
            ->columns(1)
            ->extraAttributes(['class' => 'admin-option-panel__dependency-dependents']);

        return Group::make([$left, $right])
            ->columns(['default' => 2])
            ->extraAttributes(['class' => 'admin-option-panel__dependency-columns'])
            ->columnSpanFull();
    }
}
