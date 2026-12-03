<?php

namespace App\Filament\Support;

use Filament\Forms\Components\Repeater;

/**
 * Directory presentation for positioned gradient colors. Native item schemas,
 * ColorPicker and registered delete actions retain their Filament lifecycle.
 * The caller supplies the separate, unpersisted add-entry fields.
 */
final class AdminColorStopList extends Repeater
{
    public function toEmbeddedHtml(): string
    {
        return $this->wrapEmbeddedHtml(
            view('filament.forms.components.admin-color-stop-list', [
                'repeater' => $this,
            ])->render(),
            labelTag: 'div',
        );
    }
}
