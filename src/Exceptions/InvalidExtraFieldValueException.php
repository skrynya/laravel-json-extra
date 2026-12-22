<?php

namespace Skrynya\Laravel\JsonExtra\Exceptions;

use Throwable;

final class InvalidExtraFieldValueException extends ExtraFieldException
{
    public function __construct(
        public readonly string $field,
        public readonly string $cast,
        ?Throwable $previous = null,
    ) {
        parent::__construct("Invalid value for extra field {$field} ({$cast}).", 0, $previous);
    }
}
