<?php

namespace Skrynya\Laravel\JsonExtra\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MissingAttributeException;
use LogicException;
use Skrynya\Laravel\JsonExtra\Attributes\ExtraField;
use Skrynya\Laravel\JsonExtra\Builders\ExtraBuilder;
use Skrynya\Laravel\JsonExtra\Builders\HandlesVirtualExtraColumns;
use Skrynya\Laravel\JsonExtra\Support\ExtraFields;

trait HasDeclaredExtraFields
{
    /** @return array<string, ExtraField> */
    public function declaredExtraFields(): array
    {
        return ExtraFields::for(static::class);
    }

    private function assertExtraFieldAvailable(string $name): void
    {
        if (array_key_exists($name, $this->attributes)
            || array_key_exists($name, $this->getCasts())
            || $this->hasGetMutator($name)
            || $this->hasSetMutator($name)
            || $this->hasAttributeMutator($name)
            || method_exists($this, $name)
            || property_exists($this, $name)
            || $this->relationLoaded($name)
            || in_array($name, [$this->getKeyName(), $this->getCreatedAtColumn(), $this->getUpdatedAtColumn()], true)) {
            throw new LogicException("Extra field {$name} conflicts with an Eloquent attribute or relation.");
        }
    }

    public function initializeHasDeclaredExtraFields(): void
    {
        $fields = $this->declaredExtraFields();
        foreach ($fields as $name => $field) {
            $this->assertExtraFieldAvailable($name);
        }
        if ($fields !== [] && ! array_key_exists('extra', $this->attributes)) {
            $defaults = [];
            foreach ($fields as $name => $field) {
                if ($field->default !== null) {
                    $defaults[$name] = $field->default;
                }
            }
            $this->replaceExtra($defaults);
        }
    }

    public function hasAttribute($key)
    {
        return (is_string($key) && isset($this->declaredExtraFields()[$key])) || parent::hasAttribute($key);
    }

    public function getAttributeValue($key)
    {
        $field = is_string($key) ? ($this->declaredExtraFields()[$key] ?? null) : null;
        if ($field === null) {
            return parent::getAttributeValue($key);
        }

        $this->assertExtraFieldAvailable($key);
        if ($this->exists && ! array_key_exists('extra', $this->attributes)) {
            throw new MissingAttributeException($this, 'extra');
        }

        $extra = $this->getExtraArray();

        return $field->normalize(array_key_exists($key, $extra) ? $extra[$key] : $field->default);
    }

    public function setAttribute($key, $value)
    {
        $field = is_string($key) ? ($this->declaredExtraFields()[$key] ?? null) : null;
        if ($field === null) {
            return parent::setAttribute($key, $value);
        }

        $this->assertExtraFieldAvailable($key);
        $extra = $this->extraForMutation();
        $extra[$key] = $value;

        return $this->replaceExtra($extra);
    }

    public function attributesToArray()
    {
        $attributes = parent::attributesToArray();
        $fields = $this->declaredExtraFields();
        if ($fields === [] || ($this->exists && ! array_key_exists('extra', $this->attributes))) {
            return $attributes;
        }

        $hidden = $this->getHidden();
        if (isset($attributes['extra']) && is_array($attributes['extra'])) {
            foreach (array_intersect(array_keys($fields), $hidden) as $name) {
                unset($attributes['extra'][$name]);
            }
        }

        foreach ($this->getArrayableItems($fields) as $name => $field) {
            // Hiding the entire JSON bag must not unexpectedly expose its contents.
            if (in_array('extra', $hidden, true) && ! in_array($name, $this->getVisible(), true)) {
                continue;
            }

            $attributes[$name] = $field->toStorage($this->getAttributeValue($name));
        }

        return $attributes;
    }

    public function newEloquentBuilder($query)
    {
        $builder = parent::newEloquentBuilder($query);
        if ($this->declaredExtraFields() === []) {
            return $builder;
        }

        if ($builder::class === Builder::class) {
            return new ExtraBuilder($query);
        }

        if (! in_array(HandlesVirtualExtraColumns::class, class_uses_recursive($builder), true)) {
            throw new LogicException('A custom builder for declared extra fields must use HandlesVirtualExtraColumns.');
        }

        return $builder;
    }
}
