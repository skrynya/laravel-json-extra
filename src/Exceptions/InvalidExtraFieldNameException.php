<?php

namespace Skrynya\Laravel\JsonExtra\Exceptions;

final class InvalidExtraFieldNameException extends ExtraFieldException
{
    public function __construct(public readonly string $field)
    {
        parent::__construct('Invalid virtual extra field name: '.$field);
    }
}
