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
            ->extraFieldWrapperAttributes(['class' => 'admin-panel-inline-field'], merge: true)
            ->view('filament.forms.components.admin-angle-control');
    }
}
