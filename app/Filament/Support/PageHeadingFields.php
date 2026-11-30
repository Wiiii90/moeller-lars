<?php

namespace App\Filament\Support;

use App\Domain\Admin\AdminNotifier;
use App\Domain\Content\SitePageHeading;
use App\Filament\Support\Controls\AdminControl;
use App\Filament\Support\Controls\AdminPanelControl;
use App\Models\PublicContentSetting;
use Closure;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Hidden;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

/** Shared inherited heading override panel for Pages creation and editing. */
final class PageHeadingFields
{
    /**
     * The shared panel owns page-local overrides only; Pages Settings owns
     * the global defaults. Editing autosaves; Create persists with the page.
     */
    public static function schema(?Closure $persist = null, string $successTitle = 'Page updated'): Group
    {
        [$heading, $alignment, $divider] = self::detailFields($persist, $successTitle);
        // The single visible switch controls heading visibility. Turning it
        // on uses the page's name unless Heading text supplies an override.
        // Untouched inherited pages retain their Pages-level default.
        // Keep the persisted mode outside the disabled optional body: on
        // Create and Stage Selected, switching off must still submit "hide".
        return Group::make([
            Hidden::make('content_heading_mode')->default('inherit'),
            AdminPanelControl::make('Show heading on this page', 'content_heading_enabled', [
                $heading,
                Grid::make(['default' => 1, 'md' => 2])->schema([$alignment, $divider]),
            ], function (Component $livewire, mixed $state, \Filament\Schemas\Components\Utilities\Set $set) use ($persist, $successTitle): void {
                $mode = (bool) $state ? 'show' : 'hide';
                $set('content_heading_mode', $mode);
                self::persist($livewire, $persist, 'content_heading_mode', $mode, $successTitle);
            },
                collapsible: true,
                bodyColumns: ['default' => 1],
                dense: true,
                defaultEnabled: $persist === null
                    ? (bool) PublicContentSetting::general()->getAttribute('page_heading_enabled')
                    : null,
            ),
        ])->columns(1)->columnSpanFull();
    }

    /** @return list<mixed> */
    public static function detailFields(?Closure $persist = null, string $successTitle = 'Page updated'): array
    {
        return [
            AdminControl::text('content_heading_override')
                ->label('Heading text')
                ->placeholder(fn (\Filament\Schemas\Components\Utilities\Get $get): string =>
                    trim((string) ($get('name') ?? '')) ?: 'Use page name')
                ->maxLength(160)
                ->live(onBlur: true)
                ->afterStateUpdated(fn ($livewire, mixed $state) => self::persist($livewire, $persist, 'content_heading_override', $state, $successTitle)),
            AdminControl::select('content_heading_alignment')
                ->label('Alignment')
                ->options(SitePageHeading::ALIGNMENTS)
                ->default('left')
                ->native()
                ->live()
                ->afterStateUpdated(fn ($livewire, mixed $state) => self::persist($livewire, $persist, 'content_heading_alignment', $state, $successTitle)),
            AdminControl::select('content_heading_divider')
                ->label('Divider')
                ->options(SitePageHeading::DIVIDERS)
                ->default('none')
                ->native()
                ->live()
                ->afterStateUpdated(fn ($livewire, mixed $state) => self::persist($livewire, $persist, 'content_heading_divider', $state, $successTitle)),
        ];
    }

    /**
     * Heading fields have one autosave owner. A no-op never produces a second
     * Notification, even when the containing Edit modal also receives change.
     */
    private static function persist(Component $livewire, ?Closure $persist, string $field, mixed $value, string $title): void
    {
        if ($persist === null) {
            return; // Add Page persists heading fields only after creation.
        }
        if (! $livewire instanceof HasActions || ($schemaName = $livewire->getMountedActionSchemaName()) === null) {
            throw new \LogicException('Heading autosave requires a mounted action schema.');
        }

        $path = $livewire->{$schemaName}->getStatePath();
        $livewire->resetErrorBag($path.'.'.$field);
        try {
            if ($persist($field, $value) !== true) {
                return;
            }
        } catch (ValidationException $exception) {
            $errors = [];
            foreach ($exception->errors() as $key => $messages) {
                $errors[$path.'.'.$key] = $messages;
            }
            throw ValidationException::withMessages($errors);
        }

        app(AdminNotifier::class)->notification(title: $title, status: 'success');
    }
}
