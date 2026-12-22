<?php

namespace Skrynya\Laravel\JsonExtra\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use LogicException;
use Skrynya\Laravel\JsonExtra\Support\ExtraData;

trait HasExtraData
{
    use HasDeclaredExtraFields;

    public function initializeHasExtraData(): void
    {
        if (! $this->hasCast('extra')) {
            $this->mergeCasts(['extra' => 'array']);
        }
    }

    public function setExtraAttribute(mixed $value): void
    {
        // Preserve the original shallow merge contract, without silently accepting invalid JSON.
        $this->replaceExtra(array_replace(
            $this->extraForMutation(),
            ExtraData::decode($value),
        ));
    }

    /** @param array<string, mixed> $extra */
    public function replaceExtra(array $extra): static
    {
        foreach ($this->declaredExtraFields() as $name => $field) {
            if (array_key_exists($name, $extra)) {
                $extra[$name] = $field->toStorage($extra[$name]);
            }
        }
        $this->attributes['extra'] = ExtraData::encode($extra);

        return $this;
    }

    /** @return array<string, mixed> */
    public function getExtraArray(): array
    {
        return ExtraData::read($this->attributes['extra'] ?? null);
    }

    public function setExtraKey(string $key, mixed $value): static
    {
        $extra = $this->extraForMutation();
        if ($value === null) {
            Arr::forget($extra, $key);
        } else {
            Arr::set($extra, $key, $value);
        }

        return $this->replaceExtra($extra);
    }

    private function extraForMutation(): array
    {
        if ($this->exists && ! array_key_exists('extra', $this->attributes)) {
            throw new LogicException('Load the extra column before merging metadata.');
        }

        return ExtraData::decode($this->attributes['extra'] ?? null);
    }

    public function getExtraKey(string $key, mixed $default = null): mixed
    {
        return Arr::get($this->getExtraArray(), $key, $default);
    }

    public function hasExtraKey(string $key): bool
    {
        return Arr::has($this->getExtraArray(), $key);
    }

    public function forgetExtraKey(string $key): static
    {
        return $this->setExtraKey($key, null);
    }

    public function scopeWhereExtra(Builder $query, string $key, mixed $operator, mixed $value = null): Builder
    {
        $column = $this->qualifyColumn(ExtraData::selector($key));

        return func_num_args() === 3
            ? $query->where($column, $operator)
            : $query->where($column, $operator, $value);
    }
}
