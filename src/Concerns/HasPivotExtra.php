<?php

namespace Skrynya\Laravel\JsonExtra\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Arr;
use LogicException;
use Skrynya\Laravel\JsonExtra\Support\ExtraData;

trait HasPivotExtra
{
    public function getPivotExtra(?string $key = null, mixed $default = null): mixed
    {
        $extra = static::decodePivotExtraData($this->resolvePivotTarget());

        return $key === null ? $extra : data_get($extra, $key, $default);
    }

    public function hasPivotExtra(string $key): bool
    {
        return Arr::has($this->getPivotExtra(), $key);
    }

    /** @param string|array<string, mixed> $key */
    public function setPivotExtra(string|array $key, mixed $value = null): static
    {
        $target = $this->requirePivotExtraTarget();
        $extra = ExtraData::decode($target->getAttributes()['extra'] ?? null);
        foreach (is_array($key) ? $key : [$key => $value] as $path => $entry) {
            Arr::set($extra, $path, $entry);
        }
        $this->storePivotExtra($target, $extra);

        return $this;
    }

    /** @param string|list<string> $keys */
    public function forgetPivotExtra(string|array $keys): static
    {
        $target = $this->requirePivotExtraTarget();
        $extra = ExtraData::decode($target->getAttributes()['extra'] ?? null);
        Arr::forget($extra, $keys);
        $this->storePivotExtra($target, $extra);

        return $this;
    }

    /** @param array<string, mixed>|null $values */
    public function savePivotExtra(?array $values = null): bool
    {
        if ($values !== null) {
            $this->setPivotExtra($values);
        }

        return $this->resolvePivotTarget()?->save() ?? false;
    }

    public function getExtra(?string $key = null, mixed $default = null): mixed
    {
        return $this->getPivotExtra($key, $default);
    }

    public function hasExtra(string $key): bool
    {
        return $this->hasPivotExtra($key);
    }

    public function setExtra(string|array $key, mixed $value = null): static
    {
        return $this->setPivotExtra($key, $value);
    }

    public function forgetExtra(string|array $keys): static
    {
        return $this->forgetPivotExtra($keys);
    }

    // This scope targets the queried model's own table (including a queried Pivot model).
    public function scopeWherePivotExtra(Builder $query, string $key, mixed $operator, mixed $value = null): Builder
    {
        $column = $this->qualifyColumn(ExtraData::selector($key));

        return func_num_args() === 3
            ? $query->where($column, $operator)
            : $query->where($column, $operator, $value);
    }

    public static function extractPivotExtra(mixed $source, ?string $key = null, mixed $default = null): mixed
    {
        $extra = static::decodePivotExtraData($source);

        return $key === null ? $extra : data_get($extra, $key, $default);
    }

    /** @return array<string, mixed> */
    public static function decodePivotExtraData(mixed $source): array
    {
        if ($source instanceof Model) {
            if (! $source instanceof Pivot && $source->relationLoaded('pivot')) {
                return static::decodePivotExtraData($source->getRelation('pivot'));
            }

            return ExtraData::read($source->getAttributes()['extra'] ?? null);
        }

        if (is_object($source)) {
            $source = get_object_vars($source);
        }

        if (! is_array($source)) {
            return [];
        }

        if (array_key_exists('pivot', $source)) {
            return static::decodePivotExtraData($source['pivot']);
        }

        return ExtraData::read(array_key_exists('extra', $source) ? $source['extra'] : $source);
    }

    protected function resolvePivotTarget(): ?Model
    {
        if ($this instanceof Pivot) {
            return $this;
        }
        if ($this->relationLoaded('pivot')) {
            $pivot = $this->getRelation('pivot');

            return $pivot instanceof Model ? $pivot : null;
        }

        // Preserve legacy use on a regular model with its own extra field.
        return array_key_exists('extra', $this->getAttributes()) ? $this : null;
    }

    private function requirePivotExtraTarget(): Model
    {
        $target = $this->resolvePivotTarget();
        if ($target === null || ($target->exists && ! array_key_exists('extra', $target->getAttributes())) || ($target !== $this && ! array_key_exists('extra', $target->getAttributes()))) {
            throw new LogicException('Load the pivot extra column with withPivot("extra") before editing it.');
        }

        return $target;
    }

    /** @param array<string, mixed> $extra */
    private function storePivotExtra(Model $target, array $extra): void
    {
        if (method_exists($target, 'replaceExtra')) {
            $target->replaceExtra($extra);

            return;
        }

        $encoded = ExtraData::encode($extra);
        // Replace the raw JSON as a whole; a merging mutator could resurrect removed keys.
        $target->setRawAttributes(array_replace($target->getAttributes(), ['extra' => $encoded]));
    }
}
