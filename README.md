# Laravel JSON Extra

[Українська](README.uk.md)

Reusable JSON metadata for Eloquent models and relationship pivots. PHP 8.3+, Laravel 13. No database tables or application-specific dependencies are required.

[![Latest Version on Packagist](https://img.shields.io/packagist/v/skrynya/laravel-json-extra.svg?style=flat-square)](https://packagist.org/packages/skrynya/laravel-json-extra)
[![GitHub Tests Action Status](https://github.com/skrynya/laravel-json-extra/actions/workflows/tests.yml/badge.svg)](https://github.com/skrynya/laravel-json-extra/actions?query=workflow%3ATests+branch%3Amain)
[![Total Downloads](https://img.shields.io/packagist/dt/skrynya/laravel-json-extra.svg?style=flat-square)](https://packagist.org/packages/skrynya/laravel-json-extra)

## Installation

```bash
composer require skrynya/laravel-json-extra
```

The service provider is automatically discovered.

## Migrations

```php
Schema::create('records', function (Blueprint $table) {
    $table->id();
    $table->extra();
});
```

The macro creates a nullable JSON column named `extra` with an empty-object default. Existing columns of that name need no migration. It returns a column definition for further schema modifiers.

## Models

```php
use Skrynya\Laravel\JsonExtra\Concerns\HasExtraData;

class Record extends Model
{
    use HasExtraData;
}

$record->extra = ['priority' => 2, 'color' => 'blue'];
$record->setExtraKey('dimensions.width', 30);
$record->getExtraKey('dimensions.width', 0); // 30
$record->hasExtraKey('color');
$record->forgetExtraKey('color');
$record->save();

Record::whereExtra('dimensions.width', 30)->get();
```

Assignment shallowly merges top-level keys; nested values are replaced, not recursively merged. `replaceExtra([])` clears the whole object. `setExtraKey($key, null)` removes a key; explicit nulls can be stored by assignment or replacement. Zero and false are preserved. The trait supplies an array cast unless already defined. Use the standard JSON/array cast, not encrypted or custom formats. Invalid writes throw rather than silently discarding data; helper reads tolerate invalid legacy data. Helpers do not save automatically. Merging requires the extra column to be loaded on existing records. Use explicit replacement to intentionally overwrite it. Validate and authorize accepted keys before assigning user input.

## Pivot metadata

```php
use Skrynya\Laravel\JsonExtra\Concerns\HasPivotExtra;

class Record extends Model
{
    use HasExtraData, HasPivotExtra;
}

// The relationship must select ->withPivot('extra').
$record = $group->records()->firstOrFail();
$record->setPivotExtra('notes', 'Archived');
$record->forgetPivotExtra('obsolete');
$record->savePivotExtra();
```

The trait also works on custom Pivot models. Its helpers support nested keys, arrays of updates, extraction from model/array/object, and legacy aliases (`getExtra`, `setExtra`, `hasExtra`, `forgetExtra`). These aliases target pivot metadata whenever a pivot is loaded, otherwise existing model metadata. It refuses partial pivots without the extra column. Pivot writes replace the complete JSON document, and explicit nulls are preserved by `setPivotExtra`. `wherePivotExtra` targets the queried model's own table, including a queried Pivot model; for belongs-to-many queries use Laravel's qualified JSON column syntax.

## Declarative extra fields (PHP attributes)

Use repeatable class-level attributes to declare virtual model properties:

```php
use Illuminate\Database\Eloquent\Model;
use Skrynya\Laravel\JsonExtra\Attributes\ExtraField;
use Skrynya\Laravel\JsonExtra\Concerns\HasExtraData;

#[ExtraField('color', cast: 'string')]
#[ExtraField('width', cast: 'float')]
#[ExtraField('is_active', cast: 'boolean', default: true)]
class Item extends Model
{
    use HasExtraData;

    protected $fillable = ['color', 'width', 'is_active'];
}

$item = new Item;
$item->color = 'blue';
$item->width = 30.5;
$item->save();

Item::where('color', 'blue')->where('width', '>', 20)->get();
```

The declared values live inside `extra`, not standalone SQL columns. The trait automatically installs the extra-aware Eloquent builder when declarations exist. Types: `mixed`, `string`, `int`/`integer`, `float`, `bool`/`boolean`, `array`, `object`/`stdClass::class`, backed enums and classes implementing `ExtraValue`. Non-null defaults are stored on new models; missing keys in existing JSON read as their declared default. Explicit null remains null. Filters query stored values, not fallback defaults on legacy records. Invalid values throw; direct assignment and existing JSON write helpers validate declared fields.

Declare only virtual names, never real columns, relations, model properties or existing casts/accessors. Inherited declarations are supported; duplicates and known conflicts throw. Set `$fillable` as usual for mass assignment. Serialization respects hidden/visible settings (hidden fields are also removed from the serialized extra array); hiding the JSON bag hides virtual fields unless they are explicitly visible. Use `isDirty('extra')` and `getOriginal('extra')` for change tracking. Select the extra column before editing an existing record. Bulk query updates, pluck, aggregates and aliased tables still require explicit column/JSON syntax. Declared numeric fields use SQL numeric casts for basic filters on SQLite/PostgreSQL; nested and undeclared paths use native JSON comparison semantics.

### Field exceptions

The namespace `Skrynya\Laravel\JsonExtra\Exceptions` exposes `InvalidExtraFieldNameException`, `UnsupportedExtraFieldCastException` and `InvalidExtraFieldValueException`. All extend `ExtraFieldException`, which extends PHP's `InvalidArgumentException`. Cast and validation errors preserve the original exception when applicable.

### DTO and value object casts

```php
use Skrynya\Laravel\JsonExtra\Contracts\ExtraValue;

final readonly class Dimension implements ExtraValue
{
    public function __construct(public float $width, public float $height) {}

    public static function fromExtra(mixed $value): static
    {
        return new self($value['width'], $value['height']);
    }

    public function toExtra(): array
    {
        return ['width' => $this->width, 'height' => $this->height];
    }
}

#[ExtraField('dimension', cast: Dimension::class)]
class Product extends Model
{
    use HasExtraData;
}

$product->dimension = new Dimension(30, 15);
$product->save();
$product->fresh()->dimension->width; // 30.0

$product->dimension = ['width' => 40, 'height' => 15];
$product->save();
```

The contract defines the stored representation and reconstruction; validate its input in `fromExtra()`. Backed enum casts store only the backing value. Object reads are snapshots, not mutable tracked Eloquent casts: reassign a changed object before saving. Prefer immutable DTOs. For arbitrary JSON objects use `cast: 'object'` (returns `stdClass`). No object serialization/deserialization or arbitrary constructor reflection is used. The attribute metadata is cached per model class, not per record.

## Optional virtual columns (legacy builder)

```php
use Illuminate\Database\Eloquent\Builder;
use Skrynya\Laravel\JsonExtra\Builders\HandlesVirtualExtraColumns;

class RecordBuilder extends Builder
{
    use HandlesVirtualExtraColumns;

    protected function getExtraFields(): array
    {
        return ['priority'];
    }
}

// In Record: define the priority accessor and override newEloquentBuilder().
$records = Record::where('priority', 2)->get(['id', 'priority']);
```

Only explicitly listed fields are mapped. Use plain or model-table-qualified names; other tables are left alone. Supports basic where clauses, array conditions, whereIn/whereNotIn, whereNull/whereNotNull, select/addSelect/get. Virtual selections load the JSON document, not a SQL alias. Define model accessors and use explicit JSON selectors for other operations (ordering, aggregates, updates, pluck, aliased tables). Field names and query paths must come from trusted application code. JSON comparison semantics depend on the database (PostgreSQL extracts scalar text for ordinary comparisons); use explicit numeric casts when numeric ordering or range filtering is required.

## Concurrency

Updates operate on an in-memory JSON snapshot. They are not atomic JSON-path writes. For concurrent editing, reload under a transaction and row lock or use an explicit atomic database update. The host application owns authorization, mass-assignment policies and domain-specific metadata.

## Tests

```bash
composer install
vendor/bin/pest
```

MIT license.
