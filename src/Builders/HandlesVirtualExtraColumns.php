<?php

namespace Skrynya\Laravel\JsonExtra\Builders;

use Illuminate\Database\Query\Expression;
use Skrynya\Laravel\JsonExtra\Support\ExtraData;

trait HandlesVirtualExtraColumns
{
    /** @return list<string> */
    protected function getExtraFields(): array
    {
        $model = $this->getModel();

        return method_exists($model, 'declaredExtraFields')
            ? array_keys($model->declaredExtraFields())
            : [];
    }

    protected function normalizeVirtualColumn(mixed $column): mixed
    {
        if (! is_string($column)) {
            return $column;
        }
        $table = $this->getModel()->getTable();
        $prefix = $table.'.';
        $name = str_starts_with($column, $prefix) ? substr($column, strlen($prefix)) : $column;

        $fields = $this->getExtraFields();
        if (method_exists($this->getModel(), 'declaredExtraFields')) {
            $fields = array_merge($fields, array_keys($this->getModel()->declaredExtraFields()));
        }

        return in_array($name, $fields, true)
            ? $table.'.'.ExtraData::selector($name)
            : $column;
    }

    protected function normalizeWhereColumn(mixed $column): mixed
    {
        $selector = $this->normalizeVirtualColumn($column);
        $model = $this->getModel();
        if ($selector === $column || ! is_string($column) || ! method_exists($model, 'declaredExtraFields')) {
            return $selector;
        }

        $name = str_starts_with($column, $model->getTable().'.')
            ? substr($column, strlen($model->getTable()) + 1)
            : $column;
        $cast = $model->declaredExtraFields()[$name]->cast ?? null;
        $sqlType = match ($cast) {
            'int', 'integer' => 'BIGINT',
            'float' => 'DOUBLE PRECISION',
            'bool', 'boolean' => 'BOOLEAN',
            default => null,
        };

        if ($sqlType === null) {
            return $selector;
        }

        // JSON scalar extraction has different numeric affinity across databases.
        $wrapped = $this->getQuery()->getGrammar()->wrap($selector);

        return new Expression("CAST({$wrapped} AS {$sqlType})");
    }

    /** @param array<mixed> $columns */
    protected function normalizeSelectColumns(array $columns): array
    {
        $result = [];
        $table = $this->getModel()->getTable();
        $virtual = false;
        foreach ($columns as $key => $column) {
            if (! is_string($key) && $this->normalizeVirtualColumn($column) !== $column) {
                $virtual = true;
            } else {
                $result[$key] = $column;
            }
        }

        if ($virtual && ! array_intersect(['*', $table.'.*', 'extra', $table.'.extra'], array_filter($result, 'is_string'))) {
            $result[] = $table.'.extra';
        }

        return $result;
    }

    public function select($columns = ['*'])
    {
        return parent::select($this->normalizeSelectColumns(is_array($columns) ? $columns : func_get_args()));
    }

    public function addSelect($column)
    {
        return parent::addSelect($this->normalizeSelectColumns(is_array($column) ? $column : func_get_args()));
    }

    public function get($columns = ['*'])
    {
        return parent::get($this->normalizeSelectColumns((array) $columns));
    }

    public function where($column, $operator = null, $value = null, $boolean = 'and')
    {
        if (is_array($column)) {
            $normalized = [];
            foreach ($column as $key => $condition) {
                if (is_string($key)) {
                    $normalized[] = [$this->normalizeWhereColumn($key), '=', $condition];
                } elseif (is_array($condition) && isset($condition[0])) {
                    $condition[0] = $this->normalizeWhereColumn($condition[0]);
                    $normalized[] = $condition;
                } else {
                    $normalized[] = $condition;
                }
            }
            $column = $normalized;
        }

        return parent::where($this->normalizeWhereColumn($column), $operator, $value, $boolean);
    }

    public function whereIn($column, $values, $boolean = 'and', $not = false)
    {
        $this->getQuery()->whereIn($this->normalizeWhereColumn($column), $values, $boolean, $not);

        return $this;
    }

    public function whereNotIn($column, $values, $boolean = 'and')
    {
        return $this->whereIn($column, $values, $boolean, true);
    }

    public function whereNull($columns, $boolean = 'and', $not = false)
    {
        $columns = is_array($columns) ? array_map([$this, 'normalizeVirtualColumn'], $columns) : $this->normalizeVirtualColumn($columns);
        $this->getQuery()->whereNull($columns, $boolean, $not);

        return $this;
    }

    public function whereNotNull($columns, $boolean = 'and')
    {
        return $this->whereNull($columns, $boolean, true);
    }
}
