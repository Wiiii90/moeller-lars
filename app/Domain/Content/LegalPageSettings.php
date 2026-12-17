<?php

namespace App\Domain\Content;

use Illuminate\Validation\ValidationException;

final class LegalPageSettings
{
    /** @return list<string> */
    public static function defaultSections(): array
    {
        return array_keys(PublicLegalContent::EDITORIAL_FIELDS);
    }

    /** @return list<string> */
    public static function normalizeSections(mixed $value): array
    {
        $allowed = self::defaultSections();
        if ($value === null) {
            return $allowed;
        }
        if (! is_array($value) || ! array_is_list($value)) {
            throw self::invalidSections();
        }

        foreach ($value as $field) {
            if (! is_string($field) || ! in_array($field, $allowed, true)) {
                throw self::invalidSections();
            }
        }

        return array_values(array_intersect($allowed, $value));
    }

    /** @return list<string> */
    public static function normalizeOrder(mixed $value): array
    {
        $allowed = self::defaultSections();
        if ($value === null) {
            return $allowed;
        }

        if (! is_array($value) || ! array_is_list($value) || count($value) !== count($allowed)
            || array_any($value, static fn (mixed $field): bool => ! is_string($field))
            || array_diff($allowed, $value) !== []) {
            throw ValidationException::withMessages([
                'legal_page_order' => 'The order must include each legal section exactly once.',
            ]);
        }

        return $value;
    }

    /** @return list<string> Match the original edition shown before the standalone-page controls. */
    public static function authoredEnglishSections(array $values): array
    {
        return array_values(array_filter(self::defaultSections(), static function (string $field) use ($values): bool {
            $value = $values[$field] ?? null;

            return is_string($value) && RichTextDocument::plainText($value) !== '';
        }));
    }

    private static function invalidSections(): ValidationException
    {
        return ValidationException::withMessages([
            'legal_page_sections' => 'Choose supported sections for the legal page.',
        ]);
    }
}
