<?php

namespace Skrynya\Laravel\JsonExtra\Exceptions;

final class UnsupportedExtraFieldCastException extends ExtraFieldException
{
    public function __construct(public readonly string $cast)
    {
        parent::__construct('Unsupported extra field cast: '.$cast);
    }
}
