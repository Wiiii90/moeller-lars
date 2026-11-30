<?php

namespace App\Filament\Support;

use App\Filament\Support\Controls\AdminControl;
use Filament\Forms\Components\ViewField;

final class AdminAngleControl
{
    public static function make(string $name, string $label = 'Angle'): ViewField
    {
        return AdminControl::decorate(ViewField::make($name))
            ->label($label)
            ->view('filament.forms.components.admin-angle-control');
    }
}
