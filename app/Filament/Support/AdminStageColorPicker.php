<?php

namespace App\Filament\Support;

use Filament\Forms\Components\ColorPicker;
use LogicException;

final class AdminStageColorPicker extends ColorPicker
{
    public function toEmbeddedHtml(): string
    {
        // Keep Filament's picker, focus, validation and Livewire state. Only
        // replace its floating transport so a Stage cannot clip the panel.
        $html = str_replace(
            'x-float.placement.bottom-start.offset.flip.shift="{ offset: 8 }"',
            'popover="manual" x-init="window.adminStagePopover.installColorPanel($el)"',
            parent::toEmbeddedHtml(),
            $count,
        );

        if ($count !== 1) {
            throw new LogicException('Review the Admin color picker hook against the installed Filament renderer.');
        }

        return $html;
    }
}
