<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\API\DTO;

/**
 * Lenient, typed reads of a request body. A value that cannot be read as the
 * type asked for becomes null or '' and the domain then refuses it with a
 * message, so no caller ever sees an unchecked raw value.
 */
final class Input
{
    public static function text(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }

    public static function int(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value) && preg_match('/^-?\d+$/', trim($value)) === 1) {
            return (int) trim($value);
        }
        return null;
    }

    /** Accepts a French decimal comma: "20,5" reads as 20.5. */
    public static function float(mixed $value): ?float
    {
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }
        if (is_string($value)) {
            $v = str_replace(',', '.', trim($value));
            return is_numeric($v) ? (float) $v : null;
        }
        return null;
    }

    /** @return array<mixed> */
    public static function list(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }
}
