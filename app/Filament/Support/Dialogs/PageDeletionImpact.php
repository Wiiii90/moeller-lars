<?php

namespace App\Filament\Support\Dialogs;

final class PageDeletionImpact
{
    /** @param list<array{parent:string,children:list<array{label:string,type:string}>}> $groups */
    public static function describe(string $description, array $groups): string
    {
        if ($groups === []) {
            return $description;
        }

        $lines = [$description, '', 'The following child pages will also be deleted:'];
        foreach ($groups as $group) {
            $lines[] = $group['parent'].':';
            foreach ($group['children'] as $child) {
                $lines[] = '• '.$child['label'].' ('.$child['type'].')';
            }
        }

        return implode("\n", $lines);
    }
}
