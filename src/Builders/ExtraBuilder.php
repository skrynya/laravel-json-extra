<?php

namespace Skrynya\Laravel\JsonExtra\Builders;

use Illuminate\Database\Eloquent\Builder;

class ExtraBuilder extends Builder
{
    use HandlesVirtualExtraColumns;
}
