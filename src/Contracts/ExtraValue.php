<?php

namespace Skrynya\Laravel\JsonExtra\Contracts;

/**
 * Explicit JSON representation of an extra-backed value object.
 */
interface ExtraValue
{
    public static function fromExtra(mixed $value): static;

    public function toExtra(): mixed;
}
