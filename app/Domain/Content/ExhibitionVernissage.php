<?php

namespace App\Domain\Content;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use InvalidArgumentException;

/** One opening value: an actual instant, a civil clock time, or null. */
final class ExhibitionVernissage
{
    private const CLOCK_PATTERN = '/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D';

    public static function normalize(mixed $value): ?string
    {
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return null;
        }
        if ($value instanceof DateTimeInterface) {
            $instant = DateTimeImmutable::createFromInterface($value);
        } elseif (is_string($value)) {
            $value = trim($value);
            if (self::isClockTime($value)) {
                return $value;
            }

            // Accept the existing timestamp and date input formats, but
            // never let PHP interpret an arbitrary time as today's date.
            if (! preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}(?:[T ][0-9]{2}:[0-9]{2}(?::[0-9]{2}(?:\.[0-9]{1,6})?)?(?:Z|[+-](?:[01][0-9]|2[0-3])(?::?[0-5][0-9])?)?)?$/D', $value)) {
                throw new InvalidArgumentException('Choose a valid Vernissage date and time or a time only.');
            }
            try {
                $instant = new DateTimeImmutable($value, new DateTimeZone('UTC'));
            } catch (\Exception $exception) {
                throw new InvalidArgumentException('Choose a valid Vernissage date and time.', previous: $exception);
            }
            $errors = DateTimeImmutable::getLastErrors();
            if ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) {
                throw new InvalidArgumentException('Choose a valid Vernissage date and time.');
            }
        } else {
            throw new InvalidArgumentException('Choose a valid Vernissage date and time or a time only.');
        }

        $instant = $instant->setTimezone(new DateTimeZone('UTC'));
        $year = (int) $instant->format('Y');
        if ($year < 1 || $year > 9999) {
            throw new InvalidArgumentException('Choose a Vernissage year from 1 to 9999.');
        }
        $fraction = rtrim($instant->format('u'), '0');

        // Match PostgreSQL's JSON timestamp representation, including an
        // existing fractional second, for publication snapshot compatibility.
        return $instant->format('Y-m-d\TH:i:s')
            .($fraction === '' ? '' : '.'.$fraction).'+00:00';
    }

    public static function isClockTime(string $value): bool
    {
        return preg_match(self::CLOCK_PATTERN, $value) === 1;
    }

    public static function display(mixed $value, bool $admin = false): ?string
    {
        try {
            $normalized = self::normalize($value);
        } catch (InvalidArgumentException) {
            return null;
        }
        if ($normalized === null) {
            return null;
        }
        if (self::isClockTime($normalized)) {
            // A date-free time is a local wall-clock value, not an instant.
            // There is no date from which to infer a daylight-saving offset.
            $format = $admin ? RegionalFormats::adminTimeFormat() : RegionalFormats::publicTimeFormat();
            if ($format !== '12') {
                return $normalized;
            }
            [$hour, $minute] = explode(':', $normalized);
            $hours = (int) $hour;

            return ($hours % 12 ?: 12).':'.$minute.($hours < 12 ? ' AM' : ' PM');
        }
        $instant = new DateTimeImmutable($normalized);

        return $admin ? RegionalFormats::adminDateTime($instant) : RegionalFormats::publicDateTime($instant);
    }
}
