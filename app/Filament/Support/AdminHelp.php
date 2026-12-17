<?php

namespace App\Filament\Support;

use Illuminate\Support\HtmlString;

final class AdminHelp
{
    public static function make(string $label, string $text): HtmlString
    {
        return new HtmlString(view('components.admin.help', [
            'label' => $label,
            'text' => $text,
        ])->render());
    }

    public static function label(string $text, string $helpLabel, string $description): HtmlString
    {
        // Keep only the final word and Help together. The preceding text
        // wraps normally instead of reserving an icon slot at the far edge.
        $parts = preg_split('/\s+(?=\S+$)/u', trim($text), 2) ?: [$text];
        $lastWord = array_pop($parts);
        $prefix = $parts === [] ? '' : '<span class="admin-form-label-with-help__prefix">'.e($parts[0]).'</span> ';

        return new HtmlString(
            '<span class="admin-form-label-with-help" data-admin-full-label="'.e(trim($text)).'">'.$prefix
            .'<span class="admin-form-label-with-help__tail"><span class="admin-form-label-with-help__text">'.e($lastWord).'</span>'
            .self::make($helpLabel, $description)->toHtml()
            .'</span></span>',
        );
    }
}
