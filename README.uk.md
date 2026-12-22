# Laravel JSON Extra

[English](README.md)

Універсальні JSON-метадані для Eloquent-моделей та pivot-зв'язків. PHP 8.3+, Laravel 13. Не потребує власних таблиць чи залежностей від конкретного додатку.

## Встановлення

```bash
composer require skrynya/laravel-json-extra
```

Service Provider підключається автоматично.

## Міграції

```php
Schema::create('records', function (Blueprint $table) {
    $table->id();
    $table->extra();
});
```

Макрос створює nullable JSON-колонку `extra` з порожнім об'єктом за замовчуванням. Наявні колонки не потребують міграції. Повертає визначення колонки для інших модифікаторів.

## Моделі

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

Присвоєння об'єднує ключі першого рівня; вкладені значення замінюються. `replaceExtra([])` очищає весь об'єкт. `setExtraKey($key, null)` видаляє ключ; явний null можна зберегти присвоєнням або заміною. Нуль і false зберігаються. Трейт додає array cast, якщо його ще немає. Використовуй стандартний array/JSON cast, не шифровані чи власні формати. Некоректний запис викликає виняток; читання через хелпери толерантне до старих некоректних даних. Хелпери не зберігають модель автоматично. Для злиття наявного запису колонка extra має бути завантажена. Для навмисної перезапису використовуй явну заміну. Валідуй ключі й перевіряй доступ перед записом користувацьких даних.

## Pivot-метадані

```php
use Skrynya\Laravel\JsonExtra\Concerns\HasPivotExtra;

class Record extends Model
{
    use HasExtraData, HasPivotExtra;
}

// Зв'язок повинен вибирати ->withPivot('extra').
$record = $group->records()->firstOrFail();
$record->setPivotExtra('notes', 'Archived');
$record->forgetPivotExtra('obsolete');
$record->savePivotExtra();
```

Трейт також працює з власними Pivot-моделями. Підтримує вкладені ключі, масиви змін, отримання метаданих із моделей/масивів/об'єктів та старі псевдоніми (`getExtra`, `setExtra`, `hasExtra`, `forgetExtra`). Псевдоніми працюють із завантаженим pivot або наявною extra-колонкою моделі. Запис у частково завантажений pivot без extra заборонений. Запис замінює весь JSON, `setPivotExtra` зберігає явний null. `wherePivotExtra` фільтрує таблицю моделі запиту, зокрема Pivot; для belongs-to-many використовуй кваліфікований JSON-селектор Laravel.

## Декларативні extra-поля (PHP-атрибути)

Використовуй повторювані атрибути класу для визначення віртуальних властивостей моделі:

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

Значення зберігаються в JSON `extra`, не в окремих SQL-колонках. Трейт автоматично підключає потрібний Eloquent Builder, якщо є декларації. Типи: `mixed`, `string`, `int`/`integer`, `float`, `bool`/`boolean`, `array`, `object`/`stdClass::class`, backed enum та класи, що реалізують `ExtraValue`. Ненульові значення за замовчуванням зберігаються для нових моделей; відсутні ключі існуючих записів читаються зі значенням за замовчуванням. Явний null залишається null. Фільтри працюють зі збереженими значеннями, а не fallback для старих записів. Некоректні значення викликають виняток; звичайне присвоєння та JSON-хелпери валідують задекларовані поля.

Обирай виключно віртуальні імена, не наявні колонки, зв'язки, властивості моделі чи casts/accessors. Атрибути успадковуються; дублікати та відомі конфлікти викликають виняток. Для mass assignment налаштовуй `$fillable` як зазвичай. Серіалізація враховує hidden/visible (приховані поля також прибираються із серіалізованого extra); приховування extra приховує віртуальні поля, крім явно visible. Для відстеження змін використовуй `isDirty('extra')` та `getOriginal('extra')`. Перед редагуванням існуючого запису завантаж extra. Масові оновлення через запит, pluck, агрегати й псевдоніми таблиць потребують явного синтаксису JSON-колонок. Задекларовані числові поля використовують числовий SQL cast для базових фільтрів SQLite/PostgreSQL; вкладені й незадекларовані шляхи мають нативну семантику порівняння JSON.

### Винятки полів

Простір імен `Skrynya\Laravel\JsonExtra\Exceptions` містить `InvalidExtraFieldNameException`, `UnsupportedExtraFieldCastException` та `InvalidExtraFieldValueException`. Усі успадковують `ExtraFieldException`, який успадковує стандартний `InvalidArgumentException`. Помилки кастингу та валідації зберігають початковий виняток, якщо він є.

### Касти для DTO та value objects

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

Контракт задає представлення для збереження та відновлення; валідуй вхідні дані у `fromExtra()`. Backed enum зберігається лише як backing value. Читання об'єкта повертає копію, а не відстежуваний mutable Eloquent cast: перед збереженням присвой змінений об'єкт повторно. Краще використовувати незмінні DTO. Для довільного JSON-об'єкта використовуй `cast: 'object'` (повертає `stdClass`). PHP-серіалізація/десеріалізація об'єктів та довільне викликання конструкторів через Reflection не використовуються. Метадані атрибутів кешуються окремо для кожного класу моделі, не для записів.

## Опційні віртуальні колонки (старий builder)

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

// У Record: визнач accessor priority та перевизнач newEloquentBuilder().
$records = Record::where('priority', 2)->get(['id', 'priority']);
```

Перетворюються тільки явно перелічені поля без префікса або з префіксом таблиці моделі. Інші таблиці не змінюються. Підтримуються базові where, масиви умов, whereIn/whereNotIn, whereNull/whereNotNull, select/addSelect/get. Вибір полів завантажує JSON-документ, а не SQL-псевдонім. Для інших операцій (сортування, агрегати, оновлення, pluck, псевдоніми таблиць) використовуй явні JSON-селектори. Назви полів і шляхи запиту мають походити з довіреного коду. Семантика порівнянь JSON залежить від БД (PostgreSQL повертає текст для звичайних порівнянь); для числового сортування чи діапазонів використовуй явне приведення типу.

## Конкурентні зміни

Зміни працюють із JSON-копією в пам'яті. Це не атомарне оновлення JSON-шляху. Для конкурентних записів перечитуй дані в транзакції з блокуванням рядка або використовуй явне атомарне оновлення БД. Авторизація, mass assignment і предметні метадані залишаються відповідальністю додатка.

## Тести

```bash
composer install
vendor/bin/pest
```

Ліцензія MIT.
