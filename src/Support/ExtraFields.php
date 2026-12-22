<?php

namespace Skrynya\Laravel\JsonExtra\Support;

use LogicException;
use ReflectionClass;
use Skrynya\Laravel\JsonExtra\Attributes\ExtraField;

final class ExtraFields
{
    /** @var array<class-string, array<string, ExtraField>> */
    private static array $cache = [];

    /** @param class-string $model
     * @return array<string, ExtraField>
     */
    public static function for(string $model): array
    {
        if (isset(self::$cache[$model])) {
            return self::$cache[$model];
        }

        $fields = [];
        $class = new ReflectionClass($model);
        do {
            foreach ($class->getAttributes(ExtraField::class) as $attribute) {
                $field = $attribute->newInstance();
                if (isset($fields[$field->name])) {
                    throw new LogicException("Duplicate extra field {$field->name} on {$model}.");
                }
                $fields[$field->name] = $field;
            }
        } while ($class = $class->getParentClass());

        return self::$cache[$model] = $fields;
    }
}
