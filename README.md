# PHP EnumEx

[![Latest Stable Version](https://img.shields.io/packagist/v/notonza/php-enumex)](https://packagist.org/packages/notonza/php-enumex)
<br><sup>v3.0.0 released on December 3, 2026 (123).</sup>

**Same enum, different behavior.**

EnumEx stands for **Enum Extension**, bringing extra flexibility and expressiveness to PHP enums.
<br><sup>pronounced: [ "enum-E-X" | "enum-ex" | "enumex" | whatever ]</sup>
<br>

Native enum extensions, collections, composites, reusable enum traits, and [class-based enums](README-ClassBased.md) for PHP >= 8.4.
<br><br>

**Playing with bits**

```php
use Notonza\PhpEnumEx\Extension\Case\EnumCase;
use Notonza\PhpEnumEx\Extension\Collection\EnumCollection;

enum ByteUnit: int {
    case BYTE     = 1;
    case KIBIBYTE = 1 << 10;
    case MEBIBYTE = 1 << 20;
    case GIBIBYTE = 1 << 30;
}

/** @extends EnumCase<ByteUnit> */
final readonly class ByteUnitDecimal extends EnumCase {

    public static function from(ByteUnit $unit): self {
        return new self($unit);
    }

    public function format(): string {
        return number_format($this->unwrap()->value);
    }
}

/** @extends EnumCase<ByteUnit> */
final readonly class ByteUnitHex extends EnumCase {

    public static function from(ByteUnit $unit): self {
        return new self($unit);
    }

    public function format(): string {
        return '0x' . strtoupper(dechex($this->unwrap()->value));
    }
}

$units = EnumCollection::of(ByteUnit::class);

$decimal = $units->wrapCasesAs(ByteUnitDecimal::from(...));
$hex     = $units->wrapCasesAs(ByteUnitHex::from(...));

$name = ByteUnit::MEBIBYTE->name;
// Same case, different behavior
$decimal->fromName($name)->format(); // '1,048,576'
$hex->fromName($name)->format();     // '0x100000'
$units->fromName($name)->value();    // 1048576
```

<a id="playing-with-combinations"></a>

**Playing with combinations**

Imagine a combat game where players can compose their own attack combos from a finite set of actions.

```php
use Notonza\PhpEnumEx\Extension\Composite\EnumComposite;
use Notonza\PhpEnumEx\Extension\Composite\InheritedCompositeFactories;
use Notonza\PhpEnumEx\Extension\Composite\CompositeOrder;
use Notonza\PhpEnumEx\Extension\Composite\CompositeDuplicates;

enum Attack {
    case Punch;
    case Kick;
    case Slash;
}

enum Skill {
    case Dash;
    case Jump;
    case Guard;
}

final readonly class CombatCombo extends EnumComposite {
    use InheritedCompositeFactories;

    // ...

    private function sequenceBonus(): int {
        return match ($this->unwrap()) {
            [Attack::Punch, Attack::Kick]                             =>   350,
            [Attack::Kick, Attack::Punch]                             =>   720,
            [Skill::Dash, Attack::Punch, Attack::Punch]               => 1_850,
            [Attack::Punch, Attack::Punch, Attack::Kick]              => 4_200,
            [Attack::Punch, Skill::Dash, Attack::Kick, Attack::Punch] => 8_650,
            default                                                   =>     0,
        };
    }

    private function combinationBonus(): int {
        return match (true) {
            $this->equalsIgnoringOrder(EnumComposite::of(
                Attack::Punch, Skill::Dash, Attack::Kick, Attack::Punch,
            )) => 2_750,

            $this->equalsIgnoringOrder(EnumComposite::of(
                Attack::Punch, Skill::Dash, Attack::Kick,
            )) => 950,

            default => 0,
        };
    }

    public function bonus(): int {
        return match ($this->orderPolicy()) {
            CompositeOrder::Sensitive   => $this->sequenceBonus(),
            CompositeOrder::Insensitive => $this->combinationBonus(),
        };
    }

    // ...
}
```

```php
$actions = [
    Attack::Punch,
    Skill::Dash,
    Attack::Kick,
    Attack::Punch,
];

$dashFinisher = CombatCombo::of(...$actions);

// Freestyle: perform the chosen actions in any order, including every repeated action.
$freestyleCombo = CombatCombo::as(
    CompositeOrder::Insensitive,
    CompositeDuplicates::Preserve,
)->of(...$actions);

// Variety: reward distinct action types rather than repetitions; each is required once.
$varietyCombo = CombatCombo::as(
    CompositeOrder::Insensitive,
    CompositeDuplicates::Remove,
)->of(...$actions);


$dashFinisher->bonus();    // 8_650
$freestyleCombo->bonus();  // 2_750
$varietyCombo->bonus();    //   950
```

Same actions, different compositions, different behavior.

```php
$dashFinisher->equals($freestyleCombo);               // false
$dashFinisher->equalsExactly($freestyleCombo);        // true
$freestyleCombo->equalsIgnoringOrder($varietyCombo);  // false

$reordered = [
    Attack::Punch,
    Attack::Punch,
    Attack::Kick,
    Skill::Dash,
];

$dashFinisher->evaluate(...$reordered);    // WrongSequence
$freestyleCombo->evaluate(...$reordered);  // Activated
$varietyCombo->evaluate(...$reordered);    // WrongActions
```

Ordered combos earn sequence bonuses; unordered combos earn combination bonuses under different fictional scoring rules. The order policy governs structural comparison. Duplicate removal keeps only the first occurrence of each action in the definition; actual actions are not deduplicated during evaluation.

See [CombatGameCombo](https://github.com/gachakra/php-enumex/blob/9cb1e3920004f910a6afb4524716b0771287bf2e/examples/NativeExtension/Composite/CombatGameCombo.php) for the complete runnable example, including construction, validation, base power and evaluation.

## Core native enum abstractions

EnumEx currently provides three complementary abstractions for working with native enums without changing their definitions. All three abstractions support inheritance in addition to composition. This combination enables powerful and expressive domain modeling.

<br>

**Case** — [`EnumCase`](#native-enum-extensions)

Extend a single native enum case with context-specific behavior or additional state while preserving its identity.

```mermaid
---
config:
  flowchart:
    rankSpacing: 110
    nodeSpacing: 20
    padding: 7
    diagramPadding: 5
  themeVariables:
    fontSize: 12px
---
flowchart LR
    subgraph CaseBox[" "]
        direction LR
        A("A")
    end

    subgraph Relationship[" "]
        direction TB
        EC["EnumCase"] -->|wraps| Paid("OrderStatus::Paid")
    end

    CaseBox ~~~~~~~~~~~ Relationship

    style CaseBox fill:transparent,stroke:#64748b,stroke-width:2px,rx:12,ry:12
    style Relationship fill:transparent,stroke:transparent
    classDef native fill:#0d948820,stroke:#0d9488,stroke-width:1.5px
    class A,Paid native
    classDef compact font-size:12px
    class A,Paid,EC compact
```

*Wraps one native case.*

```php
$case = EnumCase::of(OrderStatus::Paid);
$case->is(OrderStatus::Paid); // true
```

<br>

**Collection** — [`EnumCollection`](#native-enum-collections)

Work with all declared cases of one native enum, optionally applying a shared wrapper factory for context-specific behavior.

```mermaid
flowchart LR
    subgraph CollectionBox[" "]
        direction LR
        A("A") ~~~ B("B") ~~~ C("C")
    end

    subgraph Relationship[" "]
        direction TB
        subgraph Cases[" "]
            direction LR
            Paid("OrderStatus::Paid") ~~~ Pending("OrderStatus::Pending") ~~~ Cancelled("OrderStatus::Cancelled")
        end
        COL["EnumCollection"] -->|represents all declared cases of one enum| Cases
    end

    CollectionBox ~~~ Relationship

    style CollectionBox fill:transparent,stroke:#64748b,stroke-width:2px,stroke-dasharray:5 4,rx:12,ry:12
    style Relationship fill:transparent,stroke:transparent
    style Cases fill:transparent,stroke:#64748b,stroke-dasharray:5 4
    classDef native fill:#0d948820,stroke:#0d9488,stroke-width:1.5px
    class A,B,C,Paid,Pending,Cancelled native
```

*Represents all declared cases of one enum.*

```php
$collection = EnumCollection::of(OrderStatus::class);
array_keys($collection->except([OrderStatus::Cancelled])); // ['Paid', 'Pending']
```

<br>

**Composite** — [`EnumComposite`](#native-enum-composites)

Compose multiple native enum cases, potentially from different enum types, into one structured value with explicit order and duplicate policies.

```mermaid
flowchart LR
    subgraph CompositeBox[" "]
        direction LR
        A1("A") ~~~ X("X") ~~~ A2("A")
    end

    subgraph Relationship[" "]
        direction TB
        subgraph Cases[" "]
            direction LR
            Paid1("OrderStatus::Paid") ~~~ Admin("UserRole::Admin") ~~~ Paid2("OrderStatus::Paid")
        end
        COMP["EnumComposite"] -->|retains| Cases
    end

    CompositeBox ~~~ Relationship

    style CompositeBox fill:transparent,stroke:#64748b,stroke-width:2px,rx:12,ry:12
    style Relationship fill:transparent,stroke:transparent
    style Cases fill:transparent,stroke:#64748b
    classDef native fill:#0d948820,stroke:#0d9488,stroke-width:1.5px
    classDef other fill:#6366f120,stroke:#6366f1,stroke-width:1.5px
    class A1,A2,Paid1,Paid2 native
    class X,Admin other
```

*Retains a sequence of native cases.*

```php
$composite = EnumComposite::as(
    CompositeOrder::Insensitive,
    CompositeDuplicates::Preserve,
)->of(
    OrderStatus::Paid,
    UserRole::Admin,
    OrderStatus::Paid,
);
$composite->hasAll(OrderStatus::Paid, OrderStatus::Paid); // true
```

The left diagrams show abstract structure; the right diagrams give concrete examples. The diagrams and short snippets assume an OrderStatus enum declaring Paid, Pending and Cancelled in that order, and a UserRole enum with Admin. A, B and C represent those three OrderStatus cases; X represents UserRole::Admin. These illustrative definitions are independent of the examples below. The repeated A represents two occurrences of the same native case, not two different cases.

## Table of contents

- [Requirements and installation](#requirements-and-installation)
  - [Local development from a Git checkout](#local-development-from-a-git-checkout)
- [Choosing an approach](#choosing-an-approach)
- [Working with enums regardless of their type](#working-with-enums-regardless-of-their-type)
- [Useful patterns](#useful-patterns)
  - [1. Presentation and context-specific behavior](#1-presentation-and-context-specific-behavior)
    - [Byte units: same enum, different formatting](#byte-units-same-enum-different-formatting)
    - [Formatting monetary amounts](#formatting-monetary-amounts)
  - [2. Extend an enum from a third-party library](#2-extend-an-enum-from-a-third-party-library)
  - [3. Share and specialize behavior through inheritance](#3-share-and-specialize-behavior-through-inheritance)
  - [4. Strategy: vary behavior without changing the enum](#4-strategy-vary-behavior-without-changing-the-enum)
  - [5. Reuse and combine existing behaviors](#5-reuse-and-combine-existing-behaviors)
  - [6. Decisions based on combinations of enum cases](#6-decisions-based-on-combinations-of-enum-cases)
  - [7. File permissions: same enum, different context](#7-file-permissions-same-enum-different-context)
- [Native Enum Extensions](#native-enum-extensions)
  - [Extension contract](#extension-contract)
- [Composing Enum Extensions](#composing-enum-extensions)
- [Native Enum Collections](#native-enum-collections)
  - [Mapping Operations](#mapping-operations)
  - [Qualified names and information](#qualified-names-and-information)
  - [Selection Operations](#selection-operations)
- [Native Enum Composites](#native-enum-composites)
  - [Representing sequences of enum cases](#representing-sequences-of-enum-cases)
  - [Order and duplicate policies](#order-and-duplicate-policies)
  - [Structural equality](#structural-equality)
  - [Membership and access](#membership-and-access)
  - [Domain-specific composites](#domain-specific-composites)
  - [Specializing composites through inheritance](#specializing-composites-through-inheritance)
- [Native Enum Traits](#native-enum-traits)
  - [Working with bit flags](#working-with-bit-flags)
  - [Combine library traits with your own traits](#combine-library-traits-with-your-own-traits)
- [Detailed documentation](#detailed-documentation)
- [Running the native enum examples](#running-the-native-enum-examples)
  - [Running examples in Docker](#running-examples-in-docker)
- [Class-based Enums](#class-based-enums)
- [Background](#background)

## Requirements and installation

The Composer package is `notonza/php-enumex` (formerly `gachakra/php-enum`). Its PSR-4 root namespace is `Notonza\PhpEnumEx`.

The library requires PHP `^8.4`. Development and testing require PHP 8.4.1 or later within that range because of the PHPUnit version in `composer.lock`.

This README documents the v4 API. To install the v4 release:

```bash
composer require notonza/php-enumex:^4.0
```

**Upgrading from v3?** Rename any subclass methods that conflict with the new final policy accessors. PHP's native object comparison (`==`) now also observes the retained duplicate policy. See [order and duplicate policies](https://github.com/gachakra/php-enumex/blob/9cb1e3920004f910a6afb4524716b0771287bf2e/docs/api/enum-composite.md#order-and-duplicate-policies) and [structural equality](https://github.com/gachakra/php-enumex/blob/9cb1e3920004f910a6afb4524716b0771287bf2e/docs/api/enum-composite.md#structural-equality) for migration guidance.

**Upgrading from v2?** The native extension namespaces and mapping and qualified-formatting APIs changed in v3. [v2.0.0 README](https://github.com/gachakra/php-enumex/blob/v2.0.0/README.md) · [Migration from v2 to v3](https://github.com/gachakra/php-enumex/blob/5c5a1c99e403fd59c5fd692e798ac005dfaa7de2/docs/api/migration-v3.md)

### Local development from a Git checkout

**Using local PHP**

```bash
composer install
vendor/bin/phpunit
```

**Using Docker**

```bash
docker compose up -d --build --remove-orphans
docker compose exec php bash
```

See [Running examples in Docker](#running-examples-in-docker) for requirements and further instructions.

## Choosing an approach

Extend your own enums with reusable traits, or compose new behavior around existing enums without modifying their definitions. Start with lightweight enum operations and use composition and inheritance for richer domain modeling when needed.

| Approach | When to use it |
| --- | --- |
| Native enum | The default for a fixed set of domain values and intrinsic domain behavior. |
| `EnumCase` | Add behavior outside an enum, reuse behavior through inheritance, or carry additional state. |
| `EnumCollection` | Work with every case of an enum, optionally with a context-specific wrapper factory. |
| `EnumComposite` | Represent several native cases as a single structured value with explicit comparison and duplicate policies. |
| Native enum traits | Add common collection, comparison, and debugging operations to enums you own. |
| Class-based `Enum` | Maintain existing integrations or model enum-like constant sets that can be extended or overridden through inheritance. |

## Working with enums regardless of their type

EnumEx provides a common API for pure and backed enums. A pure case's logical value is its name; a backed case's logical value is its original int or string backing value.

```php
use Notonza\PhpEnumEx\Extension\Case\EnumCase;

EnumCase::of(Direction::North)->value(); // 'North' (UnitEnum only)
EnumCase::of(Currency::JPY)->value();    // 'JPY' (BackedEnum)
```

See [common native enum contracts](https://github.com/gachakra/php-enumex/blob/5c5a1c99e403fd59c5fd692e798ac005dfaa7de2/docs/api/common.md).

## Useful patterns

These examples are organized around application needs rather than library types. The following API sections explain how the underlying abstractions work.

### 1. Presentation and context-specific behavior

Keep presentation concerns out of the domain layer. An order status is a domain concept, but its display label, color, icon, and localization are presentation concerns. Adding them directly to the domain enum would couple it to the needs of the UI. An extension keeps those responsibilities separate without changing the original enum.

The wrapper can also carry context such as a locale, which native enum cases cannot store as instance properties. The same enum can have separate wrappers for UI labels, colors, or other contexts without accumulating unrelated methods in its definition.

```mermaid
flowchart LR
    JA["OrderStatusPresentation<br/>locale: ja"] -->|wraps| P["OrderStatus::Paid"]
    EN["OrderStatusPresentation<br/>locale: en"] -->|wraps| P
    JA -->|label| J["支払い済み"]
    EN -->|label| E["Paid"]
```

```php
use Notonza\PhpEnumEx\Extension\Case\EnumCase;
use Notonza\PhpEnumEx\Extension\Collection\EnumCollection;

enum OrderStatus {
    case Pending;
    case Paid;
}

/** @extends EnumCase<OrderStatus> */
final readonly class OrderStatusPresentation extends EnumCase {

    public function __construct(OrderStatus $status, private string $locale) {
        parent::__construct($status);
    }

    public function label(): string {
        return match ($this->unwrap()) {
            OrderStatus::Pending => $this->locale === 'ja' ? '支払い待ち' : 'Pending',
            OrderStatus::Paid    => $this->locale === 'ja' ? '支払い済み' : 'Paid',
        };
    }
}
```

Use the same native case with different presentation contexts:

```php
$status = OrderStatus::Paid;

$ja = new OrderStatusPresentation($status, 'ja');
$en = new OrderStatusPresentation($status, 'en');

$ja->label(); // 支払い済み
$en->label(); // Paid

$ja->unwrap() === $status; // true
$ja->is($en); // true: both wrap the same native case
```

The same context-specific behavior can be applied to a collection:

```php
$statuses = EnumCollection::of(OrderStatus::class);

$japanese = $statuses->wrapCasesAs(
    fn (OrderStatus $case)
        => new OrderStatusPresentation($case, 'ja'),
);
$english = $statuses->wrapCasesAs(
    fn (OrderStatus $case)
        => new OrderStatusPresentation($case, 'en'),
);

$japanese->fromName('Paid')->label(); // '支払い済み'
$english->fromName('Paid')->label();  // 'Paid'

$japanese->fromName('Paid')->is(
    $english->fromName('Paid'),
); // true

$statuses->fromValue('Paid')->value(); // 'Paid'
```

See [Presentation / OrderStatus](https://github.com/gachakra/php-enumex/blob/21843ce4cc3856c09260422236763ce2a54c3fc8/examples/NativeExtension/Presentation/OrderStatus.php).

#### Byte units: same enum, different formatting

Keep the original native enum unchanged. Bit shifts define exact powers of two; independent wrappers provide decimal and hexadecimal behavior. The decimal wrapper also exposes the byte count, decimal digit count, and conversion to kilobytes.

```php
use Notonza\PhpEnumEx\Extension\Case\EnumCase;
use Notonza\PhpEnumEx\Extension\Collection\EnumCollection;

enum ByteUnit: int {
    case BYTE     = 1;
    case KIBIBYTE = 1 << 10;
    case MEBIBYTE = 1 << 20;
    case GIBIBYTE = 1 << 30;
}

/** @extends EnumCase<ByteUnit> */
final readonly class ByteUnitDecimal extends EnumCase {

    public static function from(ByteUnit $unit): self {
        return new self($unit);
    }

    public function bytes(): int {
        return $this->unwrap()->value;
    }

    public function format(): string {
        return number_format($this->bytes());
    }

    public function digits(): int {
        return strlen((string) $this->bytes());
    }

    public function toKilobytes(): float {
        return $this->bytes() / 1000;
    }
}

/** @extends EnumCase<ByteUnit> */
final readonly class ByteUnitHex extends EnumCase {

    public static function from(ByteUnit $unit): self {
        return new self($unit);
    }

    public function format(): string {
        return '0x' . strtoupper(dechex($this->unwrap()->value));
    }
}
```

`EnumCollection::of()` selects the native enum. `wrapCasesAs()` selects how its cases are wrapped, returning a new collection without changing the original.

```php
$units = EnumCollection::of(ByteUnit::class);

$decimal = $units->wrapCasesAs(ByteUnitDecimal::from(...));
$hex     = $units->wrapCasesAs(ByteUnitHex::from(...));

$decimal->fromName('MEBIBYTE')->format(); // '1,048,576'
$hex->fromName('MEBIBYTE')->format();     // '0x100000'
$units->fromName('MEBIBYTE')->value();   // 1048576

$unit = $decimal->fromName('MEBIBYTE');
$unit->bytes();       // 1048576
$unit->digits();      // 7
$unit->toKilobytes(); // 1048.576

$decimal->fromName('MEBIBYTE')->is($hex->fromName('MEBIBYTE')); // true
```

See [ByteUnit](https://github.com/gachakra/php-enumex/blob/21843ce4cc3856c09260422236763ce2a54c3fc8/examples/NativeExtension/Backed/ByteUnit.php). The decimal grouping and hexadecimal formatting are illustrative. `toKilobytes()` uses decimal kilobytes (1 kB = 1000 bytes), not kibibytes (1 KiB = 1024 bytes).

#### Formatting monetary amounts

Currency formatting is another presentation concern. A string-backed currency enum can retain its logical value while a wrapper supplies a display convention.

```php
use Notonza\PhpEnumEx\Extension\Case\EnumCase;

enum Currency: string {
    case JPY = 'JPY';
    case USD = 'USD';
    case EUR = 'EUR';
}

/** @extends EnumCase<Currency> */
final readonly class CurrencyFormatter extends EnumCase {

    public static function from(Currency $currency): self {
        return new self($currency);
    }

    public function symbol(): string {
        return match ($this->unwrap()) {
            Currency::JPY => '¥',
            Currency::USD => '$',
            Currency::EUR => '€',
        };
    }

    public function format(int|float $amount, bool $grouping = true): string {
        $decimals = match ($this->unwrap()) {
            Currency::JPY                => 0,
            Currency::USD, Currency::EUR => 2,
        };

        return $this->symbol() . number_format($amount, $decimals, '.', $grouping ? ',' : '');
    }
}

$currency = CurrencyFormatter::from(Currency::JPY);

$currency->value(); // 'JPY'
$currency->symbol(); // '¥'
$currency->format(1234); // '¥1,234'
$currency->format(1234, grouping: false); // '¥1234'

CurrencyFormatter::from(Currency::USD)->format(1234.5); // '$1,234.50'
CurrencyFormatter::from(Currency::USD)->format(1234.5, grouping: false); // '$1234.50'
CurrencyFormatter::from(Currency::EUR)->format(1234.5); // '€1,234.50'
```

The formatter applies the currency's usual number of decimal places with a fixed display convention. Digit grouping is enabled by default and can be disabled with `grouping: false`. It is not locale-aware and does not perform currency conversion.

See [Backed / Currency](https://github.com/gachakra/php-enumex/blob/21843ce4cc3856c09260422236763ce2a54c3fc8/examples/NativeExtension/Backed/Currency.php).

The [byte unit example](#byte-units-same-enum-different-formatting) above uses the same extension mechanism with integer backing values.

### 2. Extend an enum from a third-party library

Suppose a vendor SDK exposes a `PaymentStatus` enum. Application-specific policies can be added without modifying the SDK or wrapping its values in a second enum definition.

```php
use Notonza\PhpEnumEx\Extension\Case\EnumCase;
use Examples\NativeExtension\External\Vendor\PaymentStatus;

/** @extends EnumCase<PaymentStatus> */
final readonly class PaymentStatusPolicy extends EnumCase {

    public static function from(PaymentStatus $status): self {
        return new self($status);
    }

    public function requiresNotification(): bool {
        return match ($this->unwrap()) {
            PaymentStatus::Succeeded, PaymentStatus::Failed    => true,
            PaymentStatus::Processing, PaymentStatus::Refunded => false,
        };
    }
}

$policy = PaymentStatusPolicy::from(PaymentStatus::Failed);
$policy->requiresNotification(); // true
$policy->unwrap() === PaymentStatus::Failed; // true
```

The example simulates a vendor SDK; replace the imported enum with the actual vendor type in an application. See [External / PaymentStatus](https://github.com/gachakra/php-enumex/blob/21843ce4cc3856c09260422236763ce2a54c3fc8/examples/NativeExtension/External/PaymentStatus.php).

### 3. Share and specialize behavior through inheritance

Native enums cannot inherit from other enums or classes. Extension classes can share implementation through an abstract parent and specialize it for distinct enum types.

```php
use Notonza\PhpEnumEx\Extension\Case\EnumCase;

/**
 * @template TCase of BackedEnum
 * @extends EnumCase<TCase>
 */
abstract readonly class PermissionPolicy extends EnumCase {

    abstract public function level(): int;

    final public function allows(int $requiredLevel): bool {
        return $this->level() >= $requiredLevel;
    }
}
```

For example, `ArticleAccess` and `UserAccess` can extend this policy for `ArticlePermission` and `UserPermission` respectively, sharing level comparisons while defining their own operations. This assumes a hierarchical permission model; real authorization rules may require additional checks.

```php
ArticleAccess::from(ArticlePermission::Write)->canPublish(); // false
UserAccess::from(UserPermission::Admin)->canDeleteUser(); // true
```

See [Inheritance / Permission](https://github.com/gachakra/php-enumex/blob/21843ce4cc3856c09260422236763ce2a54c3fc8/examples/NativeExtension/Inheritance/Permission.php).

### 4. Strategy: vary behavior without changing the enum

Use a single native enum for weight categories and choose a strategy according to the destination. Each strategy receives the same type of enum case but supplies a different implementation. This example fixes the strategy constructor so the inherited factory can safely instantiate every subclass. If strategies require different constructor arguments, define factories in their concrete classes instead.

```mermaid
classDiagram
    class AirmailWeight {
        <<enumeration>>
        UpTo25Grams
        UpTo50Grams
    }
    class EnumCase
    class AirmailRateStrategy {
        <<abstract>>
        +postage() int
    }
    class AsiaAirmailRate {
        +postage() int
    }
    class EuropeAirmailRate {
        +postage() int
    }

    EnumCase <|-- AirmailRateStrategy
    AirmailRateStrategy <|-- AsiaAirmailRate
    AirmailRateStrategy <|-- EuropeAirmailRate
    AirmailRateStrategy --> AirmailWeight : wraps one case of
```

```php
use Notonza\PhpEnumEx\Extension\Case\EnumCase;

enum AirmailWeight: int {
    case UpTo25Grams = 25;
    case UpTo50Grams = 50;
}

/** @extends EnumCase<AirmailWeight> */
abstract readonly class AirmailRateStrategy extends EnumCase {

    final protected function __construct(AirmailWeight $weight) {
        parent::__construct($weight);
    }

    final public static function from(AirmailWeight $weight): static {
        return new static($weight);
    }

    abstract public function postage(): int;
}

final readonly class AsiaAirmailRate extends AirmailRateStrategy {

    public function postage(): int {
        return match ($this->unwrap()) {
            AirmailWeight::UpTo25Grams => 90,
            AirmailWeight::UpTo50Grams => 160,
        };
    }
}

final readonly class EuropeAirmailRate extends AirmailRateStrategy {

    public function postage(): int {
        return match ($this->unwrap()) {
            AirmailWeight::UpTo25Grams => 110,
            AirmailWeight::UpTo50Grams => 190,
        };
    }
}
```

A business function can depend on the shared strategy type instead of selecting a destination itself. With a fixed origin, the concrete strategy determines the destination region, while the enum case determines the weight category.

```php
function calculatePostage(AirmailRateStrategy $rate): int {
    return $rate->postage();
}

$weight = AirmailWeight::UpTo25Grams;

calculatePostage(AsiaAirmailRate::from($weight)); // 90
calculatePostage(EuropeAirmailRate::from($weight)); // 110
```

Use the same strategies across a collection:

```php
use Notonza\PhpEnumEx\Extension\Collection\EnumCollection;

$weights = EnumCollection::of(AirmailWeight::class);

$asia   = $weights->wrapCasesAs(AsiaAirmailRate::from(...));
$europe = $weights->wrapCasesAs(EuropeAirmailRate::from(...));

calculatePostage($asia->fromValue(25)); // 90
calculatePostage($europe->fromValue(25)); // 110

$affordable = fn (AirmailRateStrategy $rate): bool
    => $rate->postage() <= 100;

array_keys($asia->filter($affordable)); // ['UpTo25Grams']
array_keys($europe->filter($affordable)); // []
```

The concrete strategies above are selected explicitly for illustration. In an application, configuration or runtime context can determine the strategy through a factory, a resolver, or a dependency injection container. The collection does not need to know how that choice was made.

For example, an application-defined resolver can return a factory, a strategy class, or a native enum case. The following are independent usage examples based on the linked implementation. The resolver implementations are omitted here; each approach has its own executable example linked below. They share the enum, strategies and business function from [AirmailPostage.php](https://github.com/gachakra/php-enumex/blob/21843ce4cc3856c09260422236763ce2a54c3fc8/examples/NativeExtension/Strategies/AirmailPostage.php).

Resolve a factory (a typed Closure) and pass it directly to the collection ([AirmailPostageByFactory.php](https://github.com/gachakra/php-enumex/blob/21843ce4cc3856c09260422236763ce2a54c3fc8/examples/NativeExtension/Strategies/AirmailPostageByFactory.php)):

```php
$destination = 'asia'; // Selected by application configuration or runtime context.

$rateFactory = AirmailRateFactory::resolve($destination); // returns Closure

$rates = EnumCollection::of(AirmailWeight::class)
    ->wrapCasesAs($rateFactory);

calculatePostage($rates->fromValue(25)); // 90 (for $destination = 'asia')
```

Alternatively, resolve a strategy type (a class-string) and turn its factory method into a Closure ([AirmailPostageByType.php](https://github.com/gachakra/php-enumex/blob/21843ce4cc3856c09260422236763ce2a54c3fc8/examples/NativeExtension/Strategies/AirmailPostageByType.php)):

```php
$rateType = AirmailRate::resolve($destination); // returns class-string

$rates = EnumCollection::of(AirmailWeight::class)
    ->wrapCasesAs($rateType::from(...));

calculatePostage($rates->fromValue(25)); // 90 (for $destination = 'asia')
```

Or resolve a native enum case that provides a strategy factory method ([AirmailPostageByEnum.php](https://github.com/gachakra/php-enumex/blob/21843ce4cc3856c09260422236763ce2a54c3fc8/examples/NativeExtension/Strategies/AirmailPostageByEnum.php)):

```php
$region = AirmailRegion::resolve($destination); // returns enum

$rates = EnumCollection::of(AirmailWeight::class)
    ->wrapCasesAs($region->rate(...));

calculatePostage($rates->fromValue(25)); // 90 (for $destination = 'asia')
```

All three approaches separate strategy selection from business logic. A factory can also capture additional configuration or dependencies when constructing wrappers. The enum-based approach lets one native enum determine the behavior of another. `AirmailRateFactory`, `AirmailRate` and `AirmailRegion` are application-defined examples, not EnumEx APIs.

The original enum remains unchanged. New strategies can be added without modifying its definition or existing strategies. The rates are illustrative, not current postal rates. The complete example also includes an Africa strategy. See [Strategies / AirmailPostage](https://github.com/gachakra/php-enumex/blob/21843ce4cc3856c09260422236763ce2a54c3fc8/examples/NativeExtension/Strategies/AirmailPostage.php).

### 5. Reuse and combine existing behaviors

Suppose a localized order-status label already exists, and a badge needs that label together with a badge-specific color. Rather than duplicating translation logic or inheriting from the presentation class, retain the existing presentation object and delegate its behavior.

```php
$presentation = new OrderStatusPresentation(OrderStatus::Paid, 'ja');
$badge = new OrderStatusBadge($presentation);

$badge->label(); // '支払い済み'
$badge->color(); // 'green'
$badge->is($presentation); // true
```

The existing extension is reused without changing native case identity. See [Composing Enum Extensions](#composing-enum-extensions) for the implementation.

### 6. Decisions based on combinations of enum cases

An order state combines payment, stock and shipment status into one value. Its typed constructor establishes one case per domain role, while its match expression supplies application-specific behavior.

```php
use Notonza\PhpEnumEx\Extension\Composite\CompositeDuplicates;
use Notonza\PhpEnumEx\Extension\Composite\CompositeOrder;
use Notonza\PhpEnumEx\Extension\Composite\EnumComposite;

enum PaymentStatus {
    case Pending;
    case Paid;
}

enum StockStatus {
    case Unavailable;
    case Reserved;
    case Deducted;
}

enum ShipmentStatus {
    case Pending;
    case Shipped;
}

final readonly class OrderState extends EnumComposite {

    public function __construct(
        public PaymentStatus  $payment,
        public StockStatus    $stock,
        public ShipmentStatus $shipment,
    ) {
        parent::__construct(
            CompositeOrder::Insensitive,
            CompositeDuplicates::Reject,
            $payment,
            $stock,
            $shipment,
        );
    }

    public function label(): string {
        return match ([$this->payment, $this->stock, $this->shipment]) {
            [PaymentStatus::Pending, StockStatus::Reserved,    ShipmentStatus::Pending] => 'Awaiting payment',
            [PaymentStatus::Paid,    StockStatus::Unavailable, ShipmentStatus::Pending] => 'Awaiting stock',
            [PaymentStatus::Paid,    StockStatus::Reserved,    ShipmentStatus::Pending] => 'Ready to ship',
            [PaymentStatus::Paid,    StockStatus::Deducted,    ShipmentStatus::Shipped] => 'Shipped',
            default                                                                     => 'Requires attention',
        };
    }
}

$order = new OrderState(
    PaymentStatus::Paid,
    StockStatus::Reserved,
    ShipmentStatus::Pending,
);

$another = new OrderState(
    PaymentStatus::Paid,
    StockStatus::Reserved,
    ShipmentStatus::Pending,
);

$order->label(); // 'Ready to ship'
$order->has(PaymentStatus::Paid);     // true
$order->has(ShipmentStatus::Shipped); // false

$order === $another;      // false
$order->equals($another); // true
```

See [OrderState](https://github.com/gachakra/php-enumex/blob/9cb1e3920004f910a6afb4524716b0771287bf2e/examples/NativeExtension/Composite/OrderState.php) for the runnable example.

A different combination can represent a later state:

```php
$shipped = new OrderState(
    PaymentStatus::Paid,
    StockStatus::Deducted,
    ShipmentStatus::Shipped,
);

$shipped->label();        // 'Shipped'
$order->equals($shipped); // false
```

A native enum method, a readonly class or a policy service may be sufficient when only the decision is needed. A composite is useful when the combination itself must also be carried, compared or inspected as one value. EnumComposite represents one combination, not a decision table. See [Domain-specific composites](#domain-specific-composites).

### 7. File permissions: same enum, different context

A bit flag occupies one bit. Combine flags into an integer mask and give each wrapper the mask for its context, without changing the original enum.

```php
use Notonza\PhpEnumEx\Extension\Case\EnumCase;
use Notonza\PhpEnumEx\Extension\Collection\EnumCollection;

enum FilePermission: int {
    case READ    = 1 << 0;
    case WRITE   = 1 << 1;
    case EXECUTE = 1 << 2;
}

/** @extends EnumCase<FilePermission> */
final readonly class PermissionCheck extends EnumCase {

    public function __construct(
        FilePermission $permission,
        private int    $mask,
    ) {
        parent::__construct($permission);
    }

    public function isGranted(): bool {
        $flag = $this->unwrap()->value;

        return ($this->mask & $flag) === $flag;
    }
}
```

Use `filter()` and `reject()` to select granted and denied permissions:

```php
$mask = FilePermission::READ->value
      | FilePermission::WRITE->value;

$permissions = EnumCollection::of(FilePermission::class);
$checks = $permissions->wrapCasesAs(
    fn (FilePermission $case)
        => new PermissionCheck($case, $mask),
);

$granted = $checks->filter(
    fn (PermissionCheck $case): bool
        => $case->isGranted(),
);

$denied = $checks->reject(
    fn (PermissionCheck $case): bool
        => $case->isGranted(),
);

array_keys($granted); // ['READ', 'WRITE']
array_keys($denied);  // ['EXECUTE']

$guest = $permissions->wrapCasesAs(
    fn (FilePermission $case)
        => new PermissionCheck($case, FilePermission::READ->value),
);

$checks->fromName('WRITE')->isGranted(); // true
$guest->fromName('WRITE')->isGranted();  // false
$checks->fromName('WRITE')->is($guest->fromName('WRITE')); // true
```

The original native case remains the same, even when different masks produce different results. The mask is an integer, not an enum case; unknown bits do not create cases. This is an illustrative bit-flag example, not a complete authorization policy.

See [FilePermission](https://github.com/gachakra/php-enumex/blob/21843ce4cc3856c09260422236763ce2a54c3fc8/examples/NativeExtension/Collections/FilePermission.php), the [trait variant](#working-with-bit-flags) and the [class-based inheritance variant](README-ClassBased.md#extend-bit-flags-through-inheritance).

## Native Enum Extensions

Prefer native PHP enums for new domain types. Keep behavior intrinsic to the domain in the enum itself when appropriate. Use `EnumCase` when the behavior belongs outside that enum or needs a class-based extension mechanism.

For a simple method that naturally belongs to an enum you control, prefer an ordinary native enum method. A stateless helper or service may also be simpler than a wrapper when object state, inheritance, and instance-style APIs are not needed.

### Extension contract

Extensions preserve the original native case. `unwrap()` returns that case, and `is()` / `isNot()` compare native case identity rather than wrapper state.

See the [EnumCase reference](https://github.com/gachakra/php-enumex/blob/5c5a1c99e403fd59c5fd692e798ac005dfaa7de2/docs/api/enum-case.md#extension-contract) for construction, typing and identity contracts.

## Composing Enum Extensions

An EnumCase extension can retain another extension and reuse its behavior through delegation. This does not require any additional library API. Reuse the OrderStatus and OrderStatusPresentation definitions from the [presentation example](#1-presentation-and-context-specific-behavior).

```mermaid
flowchart TD
    B["OrderStatusBadge"]
    P["OrderStatusPresentation"]
    S["OrderStatus::Paid"]

    B -->|retains and delegates label to| P
    B -->|wraps| S
    P -->|wraps| S
    B -->|color| C["green"]
    P -->|label| L["支払い済み"]
```

```php
/** @extends EnumCase<OrderStatus> */
final readonly class OrderStatusBadge extends EnumCase {

    public function __construct(
        private OrderStatusPresentation $presentation,
    ) {
        parent::__construct($presentation->unwrap());
    }

    public function label(): string {
        return $this->presentation->label();
    }

    public function color(): string {
        return match ($this->unwrap()) {
            OrderStatus::Pending => 'gray',
            OrderStatus::Paid    => 'green',
        };
    }
}

$presentation = new OrderStatusPresentation(OrderStatus::Paid, 'ja');

$badge = new OrderStatusBadge($presentation);

$badge->label(); // '支払い済み'
$badge->color(); // 'green'

$badge->is($presentation);    // true
$badge->is(OrderStatus::Paid); // true
```

The badge explicitly retains and delegates to the presentation object while preserving native case identity. See [composition contracts](https://github.com/gachakra/php-enumex/blob/5c5a1c99e403fd59c5fd692e798ac005dfaa7de2/docs/api/enum-case.md#composing-enum-extensions).

See [Composition / OrderStatusBadge](https://github.com/gachakra/php-enumex/blob/21843ce4cc3856c09260422236763ce2a54c3fc8/examples/NativeExtension/Composition/OrderStatusBadge.php) for the runnable example, including additional statuses and locale checks.

This combines behaviors around one native case. [Native Enum Composites](#native-enum-composites), in contrast, represent multiple native cases as a single structured value.

## Native Enum Collections

Use `EnumCollection` when you want collection operations on an enum without modifying its definition. The default collection creates standard `EnumCase` wrappers; custom factories preserve the concrete wrapper type in PHPDoc-aware static analysis.

Continuing the [presentation example](#1-presentation-and-context-specific-behavior), the same collections also support lookup, iteration and other collection operations:

```php
$statuses->names(); // ['Pending', 'Paid']
$statuses->isEmpty(); // false
$statuses->isNotEmpty(); // true
$statuses->fromName('Paid')->unwrap(); // OrderStatus::Paid

$japanese->tryFromName('Unknown'); // null

foreach ($japanese as $name => $presentation) {
    echo $presentation->label();
}
```

See the [EnumCollection reference](https://github.com/gachakra/php-enumex/blob/5c5a1c99e403fd59c5fd692e798ac005dfaa7de2/docs/api/enum-collection.md) for factory, lookup, iteration, typing and exception contracts.

### Mapping Operations

A map makes the source and target explicit. In an EnumCollection, a **case** is the original native enum instance; an **element** is the EnumCase wrapper created by the configured factory.

Continuing the presentation example, the pure OrderStatus enum has Pending and Paid cases:

```php
$statuses->nameToValue(); // ['Pending' => 'Pending', 'Paid' => 'Paid']
$statuses->valueToName(); // ['Pending' => 'Pending', 'Paid' => 'Paid']

$statuses->nameToCase()['Paid']; // OrderStatus::Paid
$statuses->valueToCase()['Paid']; // OrderStatus::Paid

$japanese->nameToElement()['Paid']; // OrderStatusPresentation wrapper
$japanese->valueToElement()['Paid']->unwrap(); // OrderStatus::Paid
```

See [mapping operations](https://github.com/gachakra/php-enumex/blob/5c5a1c99e403fd59c5fd692e798ac005dfaa7de2/docs/api/enum-collection.md#mapping-operations) for all six maps, key conversion and collision rules.

### Qualified names and information

`qualifiedName()` identifies the case by its native enum class and case name; `qualifiedInfo()` also includes the exported backing value for backed cases.

```php
EnumCase::of(OrderStatus::Paid)->qualifiedName(); // e.g. 'App\\OrderStatus::Paid'
EnumCase::of(OrderStatus::Paid)->qualifiedInfo(); // e.g. 'App\\OrderStatus::Paid'
$statuses->qualifiedNames(); // list of qualified names
$statuses->listQualifiedInfo(' = '); // list of qualified information strings
```

See [qualified names and information](https://github.com/gachakra/php-enumex/blob/5c5a1c99e403fd59c5fd692e798ac005dfaa7de2/docs/api/common.md#qualified-names-and-information) for formatting details.



### Selection Operations

The four selection operations return arrays keyed by case name. Their generator counterparts evaluate selection lazily.

| Operation | Array result | Lazy generator |
| --- | --- | --- |
| General inclusion | `filter(array\|Closure $selector)` | `iterateFilter(array\|Closure $selector)` |
| General exclusion | `reject(array\|Closure $selector)` | `iterateReject(array\|Closure $selector)` |
| Explicit inclusion | `only(array $targets)` | `iterateOnly(array $targets)` |
| Explicit exclusion | `except(array $targets)` | `iterateExcept(array $targets)` |

```php
$statuses->filter(fn (EnumCase $case): bool => $case->is(OrderStatus::Paid));
$statuses->reject(fn (EnumCase $case): bool => $case->is(OrderStatus::Paid));
$statuses->only([OrderStatus::Paid]);
$statuses->except([OrderStatus::Paid]);

foreach ($statuses->iterateOnly([OrderStatus::Paid]) as $name => $case) {
    // ...
}
```

The same selection operations are available on native enum traits and [Class-based Enum](README-ClassBased.md). See [selection operations](https://github.com/gachakra/php-enumex/blob/5c5a1c99e403fd59c5fd692e798ac005dfaa7de2/docs/api/enum-collection.md#selection-operations) for matching and evaluation rules.

## Native Enum Composites

`EnumComposite` represents several native enum cases as one readonly value. Unlike an EnumCase wrapper's additional context, all retained cases participate in structural comparison. Cases may belong to different enum types or repeat the same type. A composite is not a collection of every case of one enum type.

### Representing sequences of enum cases

A travel route needs both the order and the repeated occurrence of a country:

```php
use Notonza\PhpEnumEx\Extension\Composite\CompositeDuplicates;
use Notonza\PhpEnumEx\Extension\Composite\CompositeOrder;
use Notonza\PhpEnumEx\Extension\Composite\EnumComposite;

enum Country {
    case Japan;
    case France;
}

$route = EnumComposite::of(
    Country::Japan,
    Country::France,
    Country::Japan,
);

$route->unwrap(); // [Country::Japan, Country::France, Country::Japan]
$route->at(1);    // Country::France
count($route);    // 3
```

### Order and duplicate policies

The default is `CompositeOrder::Sensitive` + `CompositeDuplicates::Preserve`: order matters to `equals()`, and all occurrences are retained. Select other policies before supplying the cases:

```php
enum Requirement {
    case IdentityVerification;
    case AgeVerification;
    case AddressVerification;
}

$defaultRequirements = [
    Requirement::IdentityVerification,
    Requirement::AgeVerification,
];

$regionalRequirements = [
    Requirement::IdentityVerification,
    Requirement::AddressVerification,
];

$requirements = EnumComposite::as(
    CompositeOrder::Insensitive,
    CompositeDuplicates::Remove,
)->of(
    ...$defaultRequirements,
    ...$regionalRequirements,
);

count($requirements); // 3
$requirements->has(Requirement::AddressVerification); // true
```

When merging requirements, a repeated verification is needed only once, and the order does not affect comparison. Both order policies preserve input order in storage and iteration. See [order and duplicate policies](https://github.com/gachakra/php-enumex/blob/9cb1e3920004f910a6afb4524716b0771287bf2e/docs/api/enum-composite.md#order-and-duplicate-policies) for the complete contract.

| Order | Preserve | Remove | Reject |
| --- | --- | --- | --- |
| Sensitive | Sequence | Ordered unique sequence | Ordered unique sequence (validated) |
| Insensitive | Multiset | Set | Set (validated) |

For more policy examples, see [Composite / ConstructionPolicies](https://github.com/gachakra/php-enumex/blob/9cb1e3920004f910a6afb4524716b0771287bf2e/examples/NativeExtension/Composite/ConstructionPolicies.php): merge or validate an ordered workflow, compare package contents including quantities, and validate an unordered set of notification channels. Together with the examples above, these cover all six construction-policy combinations.

### Structural equality

Compare the retained sequence with `equalsExactly()`, multiplicities with `equalsIgnoringOrder()`, or use the configured order policy with `equals()`. See [structural equality](https://github.com/gachakra/php-enumex/blob/9cb1e3920004f910a6afb4524716b0771287bf2e/docs/api/enum-composite.md#structural-equality) for the full comparison contract.

For example, the same countries in a different order have the same multiplicities but are not the same sequence:

```php
$other = EnumComposite::of(
    Country::France,
    Country::Japan,
    Country::Japan,
);

$route->equalsExactly($other);       // false
$route->equalsIgnoringOrder($other); // true
$route->equals($other);              // false

$unordered = EnumComposite::as(CompositeOrder::Insensitive);
$a = $unordered->of(...$route->unwrap());
$b = $unordered->of(...$other->unwrap());

$a->equals($b); // true
```

### Membership and access

Use `has()`, `hasAll()`, and `hasAny()` to check membership; `at()` accesses cases by zero-based index. Native PHP serialization is not supported.

See [membership, access and serialization contracts](https://github.com/gachakra/php-enumex/blob/9cb1e3920004f910a6afb4524716b0771287bf2e/docs/api/enum-composite.md#membership-and-access).

### Domain-specific composites

The opening [CombatCombo example](#playing-with-combinations) uses inherited factories to vary construction policies. The [OrderState example](#6-decisions-based-on-combinations-of-enum-cases) shows how a subclass can name the roles of its components and add domain-specific behavior. Use typed properties when roles matter. All retained cases participate in structural comparison; the duplicate policy alone does not enforce one case per enum type.

Because OrderState selects order-insensitive comparison, a standard composite retaining the same cases in a different order is structurally equal:

```php
$reversed = EnumComposite::as(CompositeOrder::Insensitive)->of(
    ShipmentStatus::Pending,
    StockStatus::Reserved,
    PaymentStatus::Paid,
);

$order->equals($reversed);        // true
$order->equalsExactly($reversed); // false
```

Structural equality does not compare subclass identity or extra state. Both order policies preserve input order. See [domain-specific composites](https://github.com/gachakra/php-enumex/blob/9cb1e3920004f910a6afb4524716b0771287bf2e/docs/api/enum-composite.md#domain-specific-composites) for subclass and factory contracts.

See [OrderState](https://github.com/gachakra/php-enumex/blob/9cb1e3920004f910a6afb4524716b0771287bf2e/examples/NativeExtension/Composite/OrderState.php) for the runnable order state example, and [EnumComposite](https://github.com/gachakra/php-enumex/blob/9cb1e3920004f910a6afb4524716b0771287bf2e/examples/NativeExtension/Composite/EnumComposite.php) for additional examples, including an order status and user role policy, dynamic requirements and duplicate rejection.

### Specializing composites through inheritance

When the same native cases represent different domain concepts, a shared composite base can provide common behavior while its subclasses define their own policies and classification rules.

A migration pipeline describes an ordered sequence of stages, while a data quality plan describes coverage independently of execution order. Both share the work-estimation logic. The following excerpts omit the enum declarations, imports, shared final constructor and validation logic included in the runnable example.

```php
abstract readonly class ProcessingPlan extends EnumComposite {
    use InheritedCompositeFactories;

    // Shared final constructor and input validation ...

    /** @param list<UnitEnum> $cases */
    protected static function createComposite(
        CompositeOrder      $order,
        CompositeDuplicates $duplicates,
        array               $cases,
    ): static {
        return new static($order, $duplicates, ...$cases);
    }

    // Shared estimatedWork() and requires() ...

    abstract public function purpose(): PipelinePurpose;
}

final readonly class MigrationPipeline extends ProcessingPlan {

    // Validate order sensitivity and reject duplicate removal ...

    public function purpose(): PipelinePurpose {
        return match ($this->unwrap()) {
            [QualityCheck::Validate, DataOperation::Transform, QualityCheck::Validate]
                => PipelinePurpose::ValidatedMigration,

            [QualityCheck::Validate, DataOperation::Transform, DataOperation::Enrich, QualityCheck::Validate]
                => PipelinePurpose::EnrichedMigration,

            default => PipelinePurpose::Custom,
        };
    }
}

final readonly class DataQualityPlan extends ProcessingPlan {

    /** @return EnumCompositeBuilder<static> */
    public static function as(
        CompositeOrder      $order = CompositeOrder::Insensitive,
        CompositeDuplicates $duplicates = CompositeDuplicates::Remove,
    ): EnumCompositeBuilder {
        return self::createCompositeBuilder($order, $duplicates);
    }

    // Validate order insensitivity ...

    public function purpose(): PipelinePurpose {
        return match (true) {
            $this->equals(self::of(QualityCheck::Schema, QualityCheck::Uniqueness))
                => PipelinePurpose::DataQuality,

            default => PipelinePurpose::Custom,
        };
    }
}
```

```php
$migration = MigrationPipeline::of(
    QualityCheck::Validate, DataOperation::Transform, QualityCheck::Validate,
);

$quality = DataQualityPlan::of(
    QualityCheck::Schema, QualityCheck::Uniqueness, QualityCheck::Uniqueness,
);

$migration->purpose();       // PipelinePurpose::ValidatedMigration
$quality->purpose();         // PipelinePurpose::DataQuality
$migration->estimatedWork(); // 9
$quality->estimatedWork();   // 3

$migration->orderPolicy();      // CompositeOrder::Sensitive
$migration->duplicatesPolicy(); // CompositeDuplicates::Preserve
$quality->orderPolicy();        // CompositeOrder::Insensitive
$quality->duplicatesPolicy();   // CompositeDuplicates::Remove
```

Both subclasses inherit `of()`. Overriding `as()` defines the defaults for both factory entry points, and the shared construction hook returns the concrete subtype. The full example rejects incompatible policy choices rather than silently replacing them.

Use inheritance when domain behavior or supported operations differ; use policy selection when the same rules apply to differently composed values. See [ProcessingPipeline](https://github.com/gachakra/php-enumex/blob/9cb1e3920004f910a6afb4524716b0771287bf2e/examples/NativeExtension/Composite/ProcessingPipeline.php), [RewardCombination](https://github.com/gachakra/php-enumex/blob/9cb1e3920004f910a6afb4524716b0771287bf2e/examples/NativeExtension/Composite/RewardCombination.php) (separate sequence and collection reward rules), and [CustomerBehavior](https://github.com/gachakra/php-enumex/blob/9cb1e3920004f910a6afb4524716b0771287bf2e/examples/NativeExtension/Composite/CustomerBehavior.php) (journeys, engagement and distinct feature usage) for runnable examples.

## Native Enum Traits

For enums you own, use traits to add shared operations without wrapping the enum. This is useful when collection operations or debugging helpers should be available directly on several native enum types, but there is no need for an extension object:

```php
use Notonza\PhpEnumEx\EnumTraits\EnumCollections;
use Notonza\PhpEnumEx\EnumTraits\EnumMethods;

enum Status: string {
    use EnumCollections;
    use EnumMethods;

    case Pending = 'pending';
    case Paid    = 'paid';
}

Status::names(); // ['Pending', 'Paid']
Status::values(); // ['pending', 'paid']
Status::only(['paid']); // ['Paid' => Status::Paid]
Status::except([Status::Paid]); // ['Pending' => Status::Pending]
Status::fromValue('paid') === Status::Paid; // true
Status::Paid->qualifiedInfo(); // Status::Paid => 'paid'
```

`EnumCollections` provides static operations over native cases; `EnumMethods` provides single-case operations. Both work with pure and backed enums.

See the [native enum traits reference](https://github.com/gachakra/php-enumex/blob/5c5a1c99e403fd59c5fd692e798ac005dfaa7de2/docs/api/enum-traits.md) for the method list and detailed contracts.

For example, a pure enum can use exactly the same value operations:

```php
enum Direction {
    use EnumCollections;
    use EnumMethods;

    case North;
    case South;
}

Direction::values(); // ['North', 'South']
Direction::fromValue('North') === Direction::North; // true
Direction::North->value(); // 'North'
```

### Working with bit flags

An int-backed enum can represent individual permission flags. A bitwise OR combines them into an integer mask; `filter()` and `reject()` can then select granted and denied permissions using a shared predicate.

```php
use Notonza\PhpEnumEx\EnumTraits\EnumCollections;

enum FilePermission: int {
    use EnumCollections;

    case READ    = 1 << 0;
    case WRITE   = 1 << 1;
    case EXECUTE = 1 << 2;

    /** @return array<string, self> */
    public static function granted(int $mask): array {
        return self::filter(
            fn (self $permission): bool
                => $permission->isGrantedBy($mask),
        );
    }

    /** @return array<string, self> */
    public static function denied(int $mask): array {
        return self::reject(
            fn (self $permission): bool
                => $permission->isGrantedBy($mask),
        );
    }

    public function isGrantedBy(int $mask): bool {
        return ($mask & $this->value) === $this->value;
    }
}

$mask = FilePermission::READ->value
      | FilePermission::WRITE->value;

FilePermission::READ->isGrantedBy($mask);    // true
FilePermission::EXECUTE->isGrantedBy($mask); // false

array_keys(FilePermission::granted($mask)); // ['READ', 'WRITE']
array_keys(FilePermission::denied($mask));  // ['EXECUTE']
```

The mask is an integer, not an enum case. The collections contain the declared cases only, and unknown bits do not produce additional cases. This is a simplified bit-flag example, not a complete authorization policy.

See [Collections / FilePermission](https://github.com/gachakra/php-enumex/blob/21843ce4cc3856c09260422236763ce2a54c3fc8/examples/NativeTraits/Collections/FilePermission.php) and the [class-based inheritance variant](README-ClassBased.md#extend-bit-flags-through-inheritance).

### Combine library traits with your own traits

The library's collection methods can serve as building blocks for application-specific traits. For example, a custom `JoinsEnumValues` trait can turn all backing values into a comma- or semicolon-delimited list for an API filter or export configuration.

```php
enum ShipmentStatus: string {
    use EnumCollections;
    use JoinsEnumValues;

    case Unspecified = '';
    case Pending     = '0';
    case Shipped     = '1';
    case Delivered   = '2';
}

ShipmentStatus::joinValues();                    // ',0,1,2'
ShipmentStatus::joinValues(';', skipEmpty: true); // '0;1;2'
```

`JoinsEnumValues` is an example of an application-defined trait, not a library API. It builds on `values()` and optionally excludes empty strings while preserving valid values such as `'0'`. See [UseTrait / JoinsEnumValues](https://github.com/gachakra/php-enumex/blob/21843ce4cc3856c09260422236763ce2a54c3fc8/examples/NativeTraits/UseTrait/JoinsEnumValues.php).

## Detailed documentation

See the [documentation index](https://github.com/gachakra/php-enumex/blob/9cb1e3920004f910a6afb4524716b0771287bf2e/docs/README.md) for the complete API reference, [public namespaces](https://github.com/gachakra/php-enumex/blob/9cb1e3920004f910a6afb4524716b0771287bf2e/docs/api/README.md), migration guide and development documentation.

## Running the native enum examples

After [setting up your development environment](#local-development-from-a-git-checkout), run each script independently with assertions enabled:

```bash
php -d zend.assertions=1 examples/NativeExtension/Presentation/OrderStatus.php
```

See the [complete example list](https://github.com/gachakra/php-enumex/blob/9cb1e3920004f910a6afb4524716b0771287bf2e/docs/development/examples.md). Examples are not included in Composer dist archives.

### Running examples in Docker

Use Docker Compose 2.39.3 or later so that the local build provenance setting is correctly forwarded to Bake.

Follow the [Docker setup above](#local-development-from-a-git-checkout), then run the same example commands or `vendor/bin/phpunit` inside the PHP container. Exit the shell and run `docker compose down` when finished.

See [Docker development](https://github.com/gachakra/php-enumex/blob/5c5a1c99e403fd59c5fd692e798ac005dfaa7de2/docs/development/docker.md) for configuration, dependency synchronization and troubleshooting.

## Class-based Enums

The original class-based `Enum` is still part of this library. See its dedicated documentation for usage and examples.

[Read the Class-based Enum documentation](README-ClassBased.md).

## Background

This library was created in 2019 for PHP 7.0 and later, when PHP did not yet have built-in enums, inspired by [this article (Japanese)](https://qiita.com/Hiraku/items/71e385b56dcaa37629fe). Beyond simply defining enumerated values, its class-based `Enum` made it possible to express enumerated types with type-specific behavior and properties that could also be extended through inheritance.

With the introduction of native enums in PHP 8.1, the language itself took on many of the roles previously fulfilled by this library.

EnumEx has since evolved to extend the possibilities of native enums rather than replace them.

Through `EnumCase`, `EnumCollection`, `EnumComposite` and reusable traits, EnumEx extends native enum expressiveness while preserving native case identity.

The original [class-based Enum](README-ClassBased.md) also remains part of EnumEx, enabling forms of expression that native enums cannot provide.

## About Notonza

PHP EnumEx is an open-source project by [Notonza & Co.](https://notonza.dev).

## License

MIT

I call it いーなめ
