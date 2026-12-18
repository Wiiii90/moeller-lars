<?php

namespace App\Filament\Support;

use Filament\Forms\Components\TextInput;

/** One shared page-level metadata field for Home, Gallery, Journal and Custom. */
final class PageMetaDescriptionField
{
    public static function make(): TextInput
    {
        return TextInput::make('meta_description')
            ->label(AdminHelp::label(
                'Meta Description',
                'About Meta Description',
                'This short page summary may appear under your page title in search results. Search engines can choose their own excerpt instead; this is not a direct ranking factor. Around 150–160 characters is a useful guideline.',
            ))
            ->nullable()
            ->columnSpanFull();
    }
}
