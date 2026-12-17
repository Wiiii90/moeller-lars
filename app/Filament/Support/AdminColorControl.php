<?php

namespace App\Filament\Support;

use Filament\Forms\Components\ColorPicker;

final class AdminColorControl
{
    public static function make(string $name, string $label, bool $inline = false): ColorPicker
    {
        $picker = AdminStageColorPicker::make($name)
            ->label($label)
            ->nullable()
            ->skipRenderAfterStateUpdated()
            ->extraAttributes(['class' => 'admin-color-control']);

        if ($inline) {
            $picker->extraFieldWrapperAttributes(['class' => 'admin-panel-inline-field'], merge: true);
        }

        return $picker;
    }
}
