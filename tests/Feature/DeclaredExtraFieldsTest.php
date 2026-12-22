<?php

use Illuminate\Database\Eloquent\MissingAttributeException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Skrynya\Laravel\JsonExtra\Attributes\ExtraField;
use Skrynya\Laravel\JsonExtra\Builders\ExtraBuilder;
use Skrynya\Laravel\JsonExtra\Concerns\HasExtraData;
use Skrynya\Laravel\JsonExtra\Contracts\ExtraValue;
use Skrynya\Laravel\JsonExtra\Exceptions\ExtraFieldException;
use Skrynya\Laravel\JsonExtra\Exceptions\InvalidExtraFieldNameException;
use Skrynya\Laravel\JsonExtra\Exceptions\InvalidExtraFieldValueException;
use Skrynya\Laravel\JsonExtra\Exceptions\UnsupportedExtraFieldCastException;

final readonly class ExampleDimension implements ExtraValue
{
    public function __construct(public float $width, public float $height) {}

    public static function fromExtra(mixed $value): static
    {
        if (! is_array($value) || ! isset($value['width'], $value['height'])
            || ! is_numeric($value['width']) || ! is_numeric($value['height'])) {
            throw new InvalidArgumentException('Invalid dimensions.');
        }

        return new self((float) $value['width'], (float) $value['height']);
    }

    public function toExtra(): array
    {
        return ['width' => $this->width, 'height' => $this->height];
    }
}

enum ExampleStatus: string
{
    case Available = 'available';
    case Reserved = 'reserved';
}

#[ExtraField('color', cast: 'string')]
#[ExtraField('width', cast: 'float')]
#[ExtraField('is_active', cast: 'boolean', default: true)]
#[ExtraField('count', cast: 'int', default: 0)]
#[ExtraField('dimension', cast: ExampleDimension::class, default: ['width' => 1, 'height' => 2])]
#[ExtraField('status', cast: ExampleStatus::class, default: 'available')]
#[ExtraField('options', cast: 'object', default: ['nested' => ['value' => 1]])]
class DeclaredRecord extends Model
{
    use HasExtraData;

    protected $table = 'records';

    protected $fillable = ['name', 'color', 'width', 'is_active', 'count', 'dimension', 'status', 'options'];

    public $timestamps = false;
}

#[ExtraField('note', cast: 'string')]
class ChildDeclaredRecord extends DeclaredRecord {}

#[ExtraField('id')]
class ConflictingDeclaredRecord extends DeclaredRecord {}

#[ExtraField('color')]
class DuplicateDeclaredRecord extends DeclaredRecord {}

#[ExtraField('custom', cast: DateTimeImmutable::class)]
class InvalidCastRecord extends DeclaredRecord {}

#[ExtraField('name')]
class ColumnConflictRecord extends DeclaredRecord {}

it('stores declared fields in extra, casts values, and preserves ordinary columns', function () {
    $record = DeclaredRecord::create(['name' => 'Test', 'color' => 'blue', 'width' => '3.5', 'is_active' => 'false']);
    expect($record->name)->toBe('Test')
        ->and($record->color)->toBe('blue')
        ->and($record->width)->toBe(3.5)
        ->and($record->is_active)->toBeFalse()
        ->and($record->count)->toBe(0)
        ->and($record->getAttributes())->not->toHaveKeys(['color', 'width', 'is_active', 'count'])
        ->and($record->fresh()->getExtraArray()['width'])->toBe(3.5);
    $record->color = null;
    expect($record->isDirty('extra'))->toBeTrue();
    $record->save();
    expect($record->fresh()->color)->toBeNull();
    expect(fn () => $record->is_active = 'unexpected')->toThrow(InvalidExtraFieldValueException::class)
        ->and(fn () => $record->extra = ['width' => 'not numeric'])->toThrow(InvalidExtraFieldValueException::class)
        ->and($record->width)->toBe(3.5);
});

it('casts value objects and backed enums to JSON and reconstructs them on read', function () {
    $record = DeclaredRecord::create([
        'name' => 'With DTO',
        'dimension' => new ExampleDimension(30, 12.5),
        'status' => ExampleStatus::Reserved,
        'options' => (object) ['nested' => ['value' => 5]],
    ]);
    $fresh = $record->fresh();
    expect($fresh->dimension)->toEqual(new ExampleDimension(30, 12.5))
        ->and($fresh->getExtraKey('dimension'))->toBe(['width' => 30.0, 'height' => 12.5])
        ->and($fresh->status)->toBe(ExampleStatus::Reserved)
        ->and($fresh->options->nested->value)->toBe(5)
        ->and($fresh->toArray()['dimension'])->toBe(['width' => 30.0, 'height' => 12.5])
        ->and($fresh->toArray()['status'])->toBe('reserved');
    $fresh->dimension = ['width' => 4, 'height' => 5];
    $fresh->status = 'available';
    $fresh->save();
    expect($fresh->fresh()->dimension)->toEqual(new ExampleDimension(4, 5))
        ->and($fresh->fresh()->status)->toBe(ExampleStatus::Available)
        ->and(fn () => $fresh->dimension = ['width' => 4])->toThrow(InvalidExtraFieldValueException::class);
});

it('uses an automatic builder for declared fields and persists defaults on new records', function () {
    DeclaredRecord::create(['name' => 'A', 'color' => 'blue', 'width' => 3.5, 'count' => 2]);
    DeclaredRecord::create(['name' => 'B', 'color' => 'red', 'is_active' => false, 'width' => 12.0]);
    expect(DeclaredRecord::query())->toBeInstanceOf(ExtraBuilder::class)
        ->and(DeclaredRecord::where('color', 'blue')->first()->name)->toBe('A')
        ->and(DeclaredRecord::where('is_active', true)->count())->toBe(1)
        ->and(DeclaredRecord::whereIn('is_active', [true])->count())->toBe(1)
        ->and(DeclaredRecord::whereNotIn('is_active', [false])->count())->toBe(1)
        ->and(DeclaredRecord::whereIn('color', ['red', 'blue'])->count())->toBe(2)
        ->and(DeclaredRecord::select('id', 'color')->where('color', 'red')->first()->color)->toBe('red')
        ->and(DeclaredRecord::where('width', 3.5)->count())->toBe(1)
        ->and(DeclaredRecord::where('width', '>', 9)->value('name'))->toBe('B')
        ->and(DeclaredRecord::where(['width' => 3.5])->count())->toBe(1)
        ->and(DeclaredRecord::whereIn('width', [3.5, 12.0])->count())->toBe(2)
        ->and(DeclaredRecord::where('count', 0)->count())->toBe(1)
        ->and(DeclaredRecord::whereExtra('status', 'available')->count())->toBe(2)
        ->and(DeclaredRecord::find(1)->getExtraArray()['count'])->toBe(2);
});

it('isolates object defaults and distinguishes absent from explicit null', function () {
    $record = new DeclaredRecord;
    $another = new DeclaredRecord;
    $value = $record->options;
    $value->nested->value = 9;
    expect($another->options->nested->value)->toBe(1)
        ->and($record->options->nested->value)->toBe(1)
        ->and($record->dimension)->toEqual(new ExampleDimension(1, 2));
    $record->dimension = null;
    expect($record->dimension)->toBeNull();
    $record->forgetExtraKey('dimension');
    expect($record->dimension)->toEqual(new ExampleDimension(1, 2));
});

it('honors hidden and visible declarations and refuses partial metadata writes', function () {
    $record = DeclaredRecord::create(['name' => 'A', 'color' => 'blue']);
    $record->makeHidden('color');
    expect($record->toArray())->not->toHaveKey('color')
        ->and($record->toArray()['extra'])->not->toHaveKey('color');
    $record->makeHidden('extra');
    expect($record->toArray())->not->toHaveKeys(['extra', 'dimension', 'status']);
    $record->setVisible(['dimension']);
    expect($record->toArray())->toBe(['dimension' => ['width' => 1.0, 'height' => 2.0]]);
    $partial = DeclaredRecord::select('id')->first();
    expect($partial->toArray())->toBe(['id' => $record->id])
        ->and(fn () => $partial->color)->toThrow(MissingAttributeException::class)
        ->and(fn () => $partial->color = 'red')->toThrow(LogicException::class)
        ->and($record->fresh()->color)->toBe('blue');
});

it('inherits metadata and rejects duplicates, reserved names, collisions and unsupported casts', function () {
    $record = new ChildDeclaredRecord;
    $record->note = 'child';
    expect($record->note)->toBe('child')
        ->and($record->is_active)->toBeTrue()
        ->and(fn () => new ConflictingDeclaredRecord)->toThrow(LogicException::class)
        ->and(fn () => new DuplicateDeclaredRecord)->toThrow(LogicException::class)
        ->and(fn () => new InvalidCastRecord)->toThrow(UnsupportedExtraFieldCastException::class)
        ->and(fn () => new ExtraField('extra'))->toThrow(InvalidExtraFieldNameException::class);
    DB::table('records')->insert(['name' => 'Real column']);
    $conflict = ColumnConflictRecord::first();
    expect(fn () => $conflict->name)->toThrow(LogicException::class);
});

it('exposes specific extra field exceptions and preserves the original cast error', function () {
    expect(fn () => new ExtraField('bad name'))->toThrow(InvalidExtraFieldNameException::class)
        ->and(fn () => new ExtraField('valid', 'unknown'))->toThrow(UnsupportedExtraFieldCastException::class)
        ->and(fn () => new ExtraField('count', 'int', 'invalid'))->toThrow(InvalidExtraFieldValueException::class)
        ->and(fn () => new ExtraField('mixed', default: NAN))->toThrow(InvalidExtraFieldValueException::class);

    $field = new ExtraField('status', ExampleStatus::class);
    try {
        $field->normalize('invalid_status');
        test()->fail('Expected an invalid enum value exception.');
    } catch (InvalidExtraFieldValueException $exception) {
        expect($exception)->toBeInstanceOf(ExtraFieldException::class)
            ->and($exception->field)->toBe('status')
            ->and($exception->cast)->toBe(ExampleStatus::class)
            ->and($exception->getPrevious())->toBeInstanceOf(ValueError::class);
    }

    $dimension = new ExtraField('dimension', ExampleDimension::class);
    try {
        $dimension->normalize(['width' => 4]);
        test()->fail('Expected an invalid DTO value exception.');
    } catch (InvalidExtraFieldValueException $exception) {
        expect($exception->getPrevious())->toBeInstanceOf(InvalidArgumentException::class);
    }
});
