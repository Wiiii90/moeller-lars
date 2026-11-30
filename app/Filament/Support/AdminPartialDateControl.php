<?php

namespace App\Filament\Support;

use App\Domain\Content\RegionalFormats;
use App\Filament\Support\Controls\AdminControl;
use Filament\Forms\Components\ViewField;
use Illuminate\Support\HtmlString;

/** One reusable Year / Month / Exact Day control; no second date editor. */
final class AdminPartialDateControl
{
    public static function make(
        string $name = 'artwork_date',
        ?string $label = null,
        ?string $help = null,
        ?string $region = null,
        bool $liveUpdates = false,
        bool $withTime = false,
    ): ViewField {
        $accessibleLabel = $label ?? 'Artwork date';
        $shownLabel = $help === null ? $accessibleLabel : new HtmlString(
            '<span class="admin-form-label-with-help">'.e($accessibleLabel)
            .AdminHelp::make($accessibleLabel.' help', $help)->toHtml().'</span>',
        );

        // ViewField does not participate in the global Form Field registrations.
        // Apply the exact same shared label, spacing and wrapper as TextInput.
        return AdminControl::decorate(ViewField::make($name))
            ->label($shownLabel)
            ->view('filament.forms.components.admin-partial-date-control')
            ->viewData([
                'region' => $region ?? RegionalFormats::adminRegion(),
                'accessibleLabel' => $accessibleLabel,
                'liveUpdates' => $liveUpdates,
                'timeOptions' => $withTime ? [
                    'timeFormat' => RegionalFormats::adminTimeFormat(),
                    'timeZone' => RegionalFormats::adminTimeZone(),
                ] : null,
            ]);
    }

    /** Exact-date and time picker using the shared calendar and popover. */
    public static function makeDateTime(
        string $name,
        string $label,
        string $help,
        bool $liveUpdates = false,
    ): ViewField {
        return self::make($name, $label, $help, RegionalFormats::adminRegion(), $liveUpdates, withTime: true);
    }
}
