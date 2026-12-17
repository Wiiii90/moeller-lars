<?php

use App\Filament\Support\AdminIcon;

it('defines unique backed icon values and shares the visibility glyphs', function (): void {
    $values = array_map(fn (AdminIcon $icon): string => $icon->value, AdminIcon::cases());

    expect(array_unique($values))->toBe($values)
        ->and(AdminIcon::RevealPassword->value)->toBe('heroicon-o-eye')
        ->and(AdminIcon::HidePassword->value)->toBe('heroicon-o-eye-slash')
        ->and(AdminIcon::RevealPassword->mini())->toBe('heroicon-m-eye')
        ->and(AdminIcon::HidePassword->mini())->toBe('heroicon-m-eye-slash');
});
