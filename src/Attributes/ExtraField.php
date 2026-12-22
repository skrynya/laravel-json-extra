<?php

namespace Skrynya\Laravel\JsonExtra\Attributes;

use Attribute;
use BackedEnum;
use InvalidArgumentException;
use JsonException;
use Skrynya\Laravel\JsonExtra\Contracts\ExtraValue;
use Skrynya\Laravel\JsonExtra\Exceptions\InvalidExtraFieldNameException;
use Skrynya\Laravel\JsonExtra\Exceptions\InvalidExtraFieldValueException;
use Skrynya\Laravel\JsonExtra\Exceptions\UnsupportedExtraFieldCastException;
use Skrynya\Laravel\JsonExtra\Support\ExtraData;
use stdClass;
use TypeError;
use ValueError;

#[Attribute(Attribute::TARGET_CLASS | Attribute::IS_REPEATABLE)]
final readonly class ExtraField
{
    public mixed $default;

    public function __construct(
        public string $name,
        public string $cast = 'mixed',
        mixed $default = null,
    ) {
        if ($name === 'extra' || ! preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/D', $name)) {
            throw new InvalidExtraFieldNameException($name);
        }

        if (! in_array($cast, ['mixed', 'string', 'int', 'integer', 'float', 'bool', 'boolean', 'array', 'object', stdClass::class], true)
            && ! is_subclass_of($cast, ExtraValue::class)
            && ! is_subclass_of($cast, BackedEnum::class)) {
            throw new UnsupportedExtraFieldCastException($cast);
        }

        // Cache the JSON representation only, never a mutable DTO instance.
        try {
            $this->default = ExtraData::decode(ExtraData::encode([$name => $this->toStorage($default)]))[$name];
        } catch (InvalidExtraFieldValueException $exception) {
            throw $exception;
        } catch (InvalidArgumentException|JsonException $exception) {
            throw new InvalidExtraFieldValueException($name, $cast, $exception);
        }
    }

    public function normalize(mixed $value): mixed
    {
        try {
            return $this->castValue($value);
        } catch (InvalidExtraFieldValueException $exception) {
            throw $exception;
        } catch (InvalidArgumentException|JsonException|TypeError|ValueError $exception) {
            throw new InvalidExtraFieldValueException($this->name, $this->cast, $exception);
        }
    }

    private function castValue(mixed $value): mixed
    {
        if ($value === null) {
            return null;
        }

        if (is_subclass_of($this->cast, ExtraValue::class)) {
            return $value instanceof $this->cast
                ? $value
                : $this->cast::fromExtra($value);
        }

        if (is_subclass_of($this->cast, BackedEnum::class)) {
            return $value instanceof $this->cast
                ? $value
                : ((is_int($value) || is_string($value)) ? $this->cast::from($value) : $this->invalid());
        }

        return match ($this->cast) {
            'mixed' => $value,
            'string' => is_scalar($value) ? (string) $value : $this->invalid(),
            'int', 'integer' => filter_var($value, FILTER_VALIDATE_INT) !== false && ! is_bool($value)
                ? (int) $value : $this->invalid(),
            'float' => (is_int($value) || is_float($value) || (is_string($value) && is_numeric($value))) && is_finite((float) $value)
                ? (float) $value : $this->invalid(),
            'bool', 'boolean' => match ($value) {
                true, 1, '1', 'true' => true,
                false, 0, '0', 'false' => false,
                default => $this->invalid(),
            },
            'array' => is_array($value) ? $value : $this->invalid(),
            'object', stdClass::class => $this->asObject($value),
        };
    }

    public function toStorage(mixed $value): mixed
    {
        $normalized = $this->normalize($value);

        try {
            return match (true) {
                $normalized instanceof ExtraValue => $normalized->toExtra(),
                $normalized instanceof BackedEnum => $normalized->value,
                default => $normalized,
            };
        } catch (InvalidExtraFieldValueException $exception) {
            throw $exception;
        } catch (InvalidArgumentException|JsonException|TypeError|ValueError $exception) {
            throw new InvalidExtraFieldValueException($this->name, $this->cast, $exception);
        }
    }

    /**
     * @throws JsonException
     */
    private function asObject(mixed $value): stdClass
    {
        if (! $value instanceof stdClass && (! is_array($value) || ($value !== [] && array_is_list($value)))) {
            $this->invalid();
        }

        return json_decode(json_encode((object) $value, JSON_THROW_ON_ERROR), false, 512, JSON_THROW_ON_ERROR);
    }

    private function invalid(): never
    {
        throw new InvalidExtraFieldValueException($this->name, $this->cast);
    }
}
