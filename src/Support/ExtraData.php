<?php

namespace Skrynya\Laravel\JsonExtra\Support;

use InvalidArgumentException;
use JsonException;
use stdClass;

final class ExtraData
{
    /** @return array<string, mixed> */
    public static function decode(mixed $value): array
    {
        if ($value === null) {
            return [];
        }

        if (is_string($value)) {
            $value = json_decode($value, true, 512, JSON_THROW_ON_ERROR);
        } elseif ($value instanceof stdClass) {
            $value = (array) $value;
        }

        if (! is_array($value) || ($value !== [] && array_is_list($value))) {
            throw new InvalidArgumentException('Extra must contain a JSON object.');
        }

        return $value;
    }

    /** @return array<string, mixed> */
    public static function read(mixed $value): array
    {
        try {
            return self::decode($value);
        } catch (InvalidArgumentException|JsonException) {
            return [];
        }
    }

    /** @param array<string, mixed> $value */
    public static function encode(array $value): string
    {
        self::decode($value);

        return json_encode((object) $value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
    }

    public static function selector(string $key): string
    {
        if (! preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*(?:\.[a-zA-Z_][a-zA-Z0-9_]*)*$/D', $key)) {
            throw new InvalidArgumentException('Invalid extra JSON path.');
        }

        return 'extra->'.str_replace('.', '->', $key);
    }
}
