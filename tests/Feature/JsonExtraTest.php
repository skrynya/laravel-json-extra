<?php

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Facades\DB;
use Skrynya\Laravel\JsonExtra\Builders\HandlesVirtualExtraColumns;
use Skrynya\Laravel\JsonExtra\Concerns\HasExtraData;
use Skrynya\Laravel\JsonExtra\Concerns\HasPivotExtra;

class ExtraRecord extends Model
{
    use HasExtraData, HasPivotExtra;

    protected $table = 'records';

    protected $guarded = [];

    public $timestamps = false;

    public function newEloquentBuilder($query): ExtraRecordBuilder
    {
        return new ExtraRecordBuilder($query);
    }

    public function getRankAttribute(): mixed
    {
        return $this->getExtraKey('rank');
    }
}

class ExtraRecordBuilder extends Builder
{
    use HandlesVirtualExtraColumns;

    protected function getExtraFields(): array
    {
        return ['rank', 'enabled'];
    }
}

class ExtraGroup extends Model
{
    protected $table = 'groups';

    protected $guarded = [];

    public $timestamps = false;

    public function records(): BelongsToMany
    {
        return $this->belongsToMany(ExtraRecord::class, 'group_record', 'group_id', 'record_id')
            ->using(ExtraPivot::class)->withPivot('extra');
    }
}

class ExtraPivot extends Pivot
{
    use HasExtraData, HasPivotExtra;

    protected $table = 'group_record';

    protected $guarded = [];

    public $timestamps = false;
}

it('provides a nullable JSON column with an empty object default', function () {
    DB::table('records')->insert(['name' => 'Default']);
    expect(DB::table('records')->value('extra'))->toBe('{}')
        ->and(ExtraRecord::first()->getExtraArray())->toBe([]);
    DB::table('records')->insert(['name' => 'Null', 'extra' => null]);
    expect(ExtraRecord::where('name', 'Null')->first()->getExtraArray())->toBe([]);
});

it('merges shallow, replaces explicitly and persists nested changes', function () {
    $record = ExtraRecord::create(['name' => 'A', 'extra' => ['rank' => 0, 'enabled' => false, 'nested' => ['a' => 1]]]);
    $record->extra = '{"nested":{"b":2}}';
    $record->setExtraKey('nested.c', 'тест')->setExtraKey('nullable', 'x')->forgetExtraKey('nullable')->save();
    $fresh = $record->fresh();
    expect($fresh->extra)->toBe(['rank' => 0, 'enabled' => false, 'nested' => ['b' => 2, 'c' => 'тест']])
        ->and($fresh->hasExtraKey('rank'))->toBeTrue()
        ->and($fresh->hasExtraKey('nullable'))->toBeFalse()
        ->and($fresh->getExtraKey('missing', 'fallback'))->toBe('fallback');
    $fresh->replaceExtra(['only' => 1])->save();
    expect($fresh->fresh()->extra)->toBe(['only' => 1]);
    $fresh->replaceExtra([])->save();
    expect(DB::table('records')->value('extra'))->toBe('{}');
});

it('rejects invalid writes without losing the previous extra data', function () {
    $record = ExtraRecord::create(['name' => 'A', 'extra' => ['keep' => true]]);
    expect(fn () => $record->extra = '{')->toThrow(JsonException::class)
        ->and(fn () => $record->extra = '"scalar"')->toThrow(InvalidArgumentException::class)
        ->and(fn () => $record->extra = [1, 2])->toThrow(InvalidArgumentException::class)
        ->and(fn () => $record->setExtraKey('bad', NAN))->toThrow(JsonException::class)
        ->and($record->getExtraArray())->toBe(['keep' => true])
        ->and($record->fresh()->getExtraArray())->toBe(['keep' => true]);
});

it('queries extra keys and explicit virtual attributes without reading other columns', function () {
    ExtraRecord::create(['name' => 'A', 'extra' => ['rank' => 2, 'enabled' => true, 'nested' => ['code' => 'x']]]);
    ExtraRecord::create(['name' => 'B', 'extra' => ['rank' => 3, 'enabled' => false]]);
    ExtraRecord::create(['name' => 'C', 'extra' => []]);
    expect(ExtraRecord::whereExtra('nested.code', 'x')->value('name'))->toBe('A')
        ->and(ExtraRecord::whereExtra('rank', '>=', 3)->value('name'))->toBe('B')
        ->and(ExtraRecord::where('rank', 2)->first()->name)->toBe('A')
        ->and(ExtraRecord::where(['rank' => 3])->first()->name)->toBe('B')
        ->and(ExtraRecord::whereIn('rank', [2, 3])->count())->toBe(2)
        ->and(ExtraRecord::whereNotIn('rank', [3])->count())->toBe(1)
        ->and(ExtraRecord::whereNull('rank')->value('name'))->toBe('C')
        ->and(ExtraRecord::whereNotNull('rank')->count())->toBe(2)
        ->and(ExtraRecord::select('id', 'rank')->first()->rank)->toBe(2)
        ->and(ExtraRecord::select('id')->addSelect('rank')->first()->rank)->toBe(2)
        ->and(ExtraRecord::get(['id', 'rank'])->first()->rank)->toBe(2)
        ->and(ExtraRecord::where('groups.rank', 2)->toSql())->toContain('"groups"."rank"')
        ->and(fn () => ExtraRecord::whereExtra('bad->name', true))->toThrow(InvalidArgumentException::class);
});

it('updates and removes pivot metadata without touching the related model', function () {
    $record = ExtraRecord::create(['name' => 'A', 'extra' => ['own' => 1]]);
    $group = ExtraGroup::create(['name' => 'G']);
    $group->records()->attach($record->id, ['extra' => ['note' => 'old', 'nested' => ['x' => 1]]]);
    $related = $group->records()->first();
    expect($related->getPivotExtra('note'))->toBe('old');
    $related->setPivotExtra(['nested.y' => 2, 'nullable' => null])->forgetPivotExtra('note');
    expect($related->hasPivotExtra('nullable'))->toBeTrue()
        ->and($related->savePivotExtra())->toBeTrue();
    $reloaded = $group->records()->first();
    expect($reloaded->getPivotExtra())->toBe(['nested' => ['x' => 1, 'y' => 2], 'nullable' => null])
        ->and($reloaded->getExtraArray())->toBe(['own' => 1]);
    $reloaded->pivot->forgetExtra('nested.x')->savePivotExtra();
    expect($group->records()->first()->getPivotExtra('nested'))->toBe(['y' => 2])
        ->and(ExtraPivot::wherePivotExtra('nested.y', 2)->count())->toBe(1);
});

it('requires loaded pivot extra before editing and supports extracted metadata', function () {
    $record = ExtraRecord::create(['name' => 'A', 'extra' => ['own' => true]]);
    $group = ExtraGroup::create(['name' => 'G']);
    $group->records()->attach($record->id);
    $record->setRelation('pivot', new ExtraPivot(['group_id' => $group->id, 'record_id' => $record->id]));
    expect(fn () => $record->setPivotExtra('x', 1))->toThrow(LogicException::class)
        ->and($record->getExtraArray())->toBe(['own' => true])
        ->and(ExtraRecord::extractPivotExtra(['pivot' => ['extra' => '{"a":{"b":0}}']], 'a.b'))->toBe(0)
        ->and(ExtraRecord::extractPivotExtra((object) ['extra' => null]))->toBe([])
        ->and(ExtraRecord::extractPivotExtra(['extra' => '{']))->toBe([]);
});

it('refuses merging partially loaded model metadata and permits intentional replacement', function () {
    $record = ExtraRecord::create(['name' => 'A', 'extra' => ['keep' => true]]);
    $partial = ExtraRecord::select('id')->first();
    expect(fn () => $partial->setExtraKey('new', 1))->toThrow(LogicException::class)
        ->and(fn () => $partial->extra = ['new' => 1])->toThrow(LogicException::class)
        ->and($record->fresh()->getExtraArray())->toBe(['keep' => true]);
    $partial->replaceExtra(['new' => 1])->save();
    expect($record->fresh()->getExtraArray())->toBe(['new' => 1]);
});
