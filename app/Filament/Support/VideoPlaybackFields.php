<?php

namespace App\Filament\Support;

use App\Domain\Content\VideoPlaybackPolicy;
use App\Filament\Support\Controls\AdminControl;
use App\Filament\Support\Controls\AdminPanelControl;
use Closure;
use Filament\Schemas\Components\Group;

final class VideoPlaybackFields
{
    public static function settings(?Closure $persist = null): Group
    {
        $fields = [];
        foreach (self::labels() as $field => $label) {
            $control = AdminControl::checkbox($field, $label)->default(true);
            if ($persist !== null) {
                $control->live()->afterStateUpdated(fn (mixed $state) => $persist($field, (bool) $state));
            }
            $fields[] = $control;
        }

        return AdminPanelControl::settings('Video', $fields);
    }

    public static function overrides(): Group
    {
        $fields = [];
        foreach (self::labels() as $field => $label) {
            $fields[] = AdminControl::select($field, $label)
                ->options(['inherit' => 'Use page default', 'on' => 'On', 'off' => 'Off'])
                ->default('inherit')
                ->formatStateUsing(static fn (mixed $state): string => match ($state) {
                    true, 1, '1', 'on' => 'on',
                    false, 0, '0', 'off' => 'off',
                    default => 'inherit',
                })
                ->required()
                ->native();
        }

        return AdminPanelControl::settings('Video', $fields);
    }

    /** @return array<string,string> */
    private static function labels(): array
    {
        return array_combine(VideoPlaybackPolicy::FIELDS, ['Autoplay', 'Sound on start']);
    }
}
