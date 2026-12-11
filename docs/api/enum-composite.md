# EnumComposite

[Documentation index](../README.md) · [Main README](../../README.md)

`EnumComposite` represents several native enum cases as one readonly value. Unlike an EnumCase wrapper's additional context, all retained cases participate in structural comparison. Cases may belong to different enum types or repeat the same type. A composite is not a collection of every case of one enum type.

## Representing sequences of enum cases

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

## Order and duplicate policies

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

When merging requirements, a repeated verification is needed only once, and the order does not affect comparison. Both order policies preserve input order in storage and iteration. Duplicate handling is a construction policy: Preserve retains occurrences, Remove retains the first occurrence of each case, and Reject throws InvalidArgumentException if a case is repeated. Duplicate detection uses native case identity, not names or backing values. Both applied policies remain accessible through `orderPolicy()` and `duplicatesPolicy()`. The former `order()` accessor remains an alias for compatibility. The duplicate policy identifies the selected handling rule, not whether any occurrence was actually removed.

When upgrading from a version without the new final accessors, rename any subclass methods named `orderPolicy()` or `duplicatesPolicy()` before loading the subclass. The existing `order()` accessor remains supported.

| Order | Preserve | Remove | Reject |
| --- | --- | --- | --- |
| Sensitive | Sequence | Ordered unique sequence | Ordered unique sequence (validated) |
| Insensitive | Multiset | Set | Set (validated) |

For more policy examples, see [Composite / ConstructionPolicies](https://github.com/gachakra/php-enumex/blob/21843ce4cc3856c09260422236763ce2a54c3fc8/examples/NativeExtension/Composite/ConstructionPolicies.php): merge or validate an ordered workflow, compare package contents including quantities, and validate an unordered set of notification channels. Together with the examples above, these cover all six construction-policy combinations.

## Structural equality

`equalsExactly()` compares the retained sequence; `equalsIgnoringOrder()` compares multiplicities without order. Both ignore the construction and comparison policies. `equals()` requires the same order policy on both operands and uses the corresponding comparison. Duplicate policy, subclass and additional state do not affect these comparisons. PHP's native object comparison (`==`) includes stored properties and can distinguish values with different duplicate policies; use the explicit structural comparison methods instead.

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

## Membership and access

Use `has()`, `hasAll()`, and `hasAny()` to check membership. Repeated targets in hasAll() require repeated occurrences. Empty and singleton composites are supported. `isEmpty()` and `isNotEmpty()` check whether the composite itself contains any cases. `hasAll()` with no targets is true and `hasAny()` with no targets is false, regardless of whether the composite is empty. `at()` throws OutOfBoundsException for a missing zero-based index. Named variadic keys are not retained.

Native PHP serialization and deserialization are not supported yet. The final `__serialize()` and `__unserialize()` hooks throw `LogicException` for serialization and ordinary object-format restoration of EnumComposite and its subclasses. Subclasses implementing the legacy `Serializable` interface are outside the supported serialization contract: PHP can dispatch legacy `C` records directly to their `unserialize()` method, bypassing the inherited hook. Do not use this interface to persist composites. Persist the required domain data explicitly and reconstruct the composite through its normal construction API instead.

## Domain-specific composites

A subclass can name the roles of its components and add behavior. The inherited standard factories return a standard EnumComposite, as before. To make the same factory syntax construct a domain-specific subtype, opt in with the InheritedCompositeFactories trait and implement its protected construction hook.

For example, a cancellation policy depends on an order status and a user role. Its typed constructor fixes the roles and the policies:

```php
use InvalidArgumentException;
use Notonza\PhpEnumEx\Extension\Composite\CompositeDuplicates;
use Notonza\PhpEnumEx\Extension\Composite\CompositeOrder;
use Notonza\PhpEnumEx\Extension\Composite\EnumComposite;
use Notonza\PhpEnumEx\Extension\Composite\EnumCompositeBuilder;
use Notonza\PhpEnumEx\Extension\Composite\InheritedCompositeFactories;
use UnitEnum;

enum OrderStatus {
    case Pending;
    case Paid;
}

enum UserRole {
    case Admin;
    case Guest;
}

final readonly class OrderStatusPolicy extends EnumComposite {
    use InheritedCompositeFactories;

    public function __construct(
        public OrderStatus $status,
        public UserRole    $role,
    ) {
        parent::__construct(
            CompositeOrder::Insensitive,
            CompositeDuplicates::Reject,
            $status,
            $role,
        );
    }

    /** @return EnumCompositeBuilder<static> */
    public static function as(
        CompositeOrder      $order = CompositeOrder::Insensitive,
        CompositeDuplicates $duplicates = CompositeDuplicates::Reject,
    ): EnumCompositeBuilder {
        return self::createCompositeBuilder($order, $duplicates);
    }

    /** @param list<UnitEnum> $cases */
    protected static function createComposite(
        CompositeOrder      $order,
        CompositeDuplicates $duplicates,
        array               $cases,
    ): static {
        if ($order !== CompositeOrder::Insensitive || $duplicates !== CompositeDuplicates::Reject) {
            throw new InvalidArgumentException('OrderStatusPolicy requires Insensitive + Reject');
        }

        if (count($cases) !== 2) {
            throw new InvalidArgumentException('OrderStatusPolicy requires two cases');
        }

        [$status, $role] = $cases;

        if (!$status instanceof OrderStatus || !$role instanceof UserRole) {
            throw new InvalidArgumentException('Expected an order status followed by a user role');
        }

        return new self($status, $role);
    }

    public function canCancel(): bool {
        return match ([$this->status, $this->role]) {
            [OrderStatus::Pending, UserRole::Admin] => true,
            [OrderStatus::Pending, UserRole::Guest] => true,
            [OrderStatus::Paid, UserRole::Admin]    => true,
            default                                 => false,
        };
    }
}
```

Both direct construction and the two-stage factory now produce an OrderStatusPolicy:

```php
$policy = OrderStatusPolicy::of(OrderStatus::Paid, UserRole::Admin);

$factory = OrderStatusPolicy::as(
    CompositeOrder::Insensitive,
    CompositeDuplicates::Reject,
);

$another = $factory->of(OrderStatus::Paid, UserRole::Admin);
$guest   = $factory->of(OrderStatus::Paid, UserRole::Guest);

$policy->canCancel();     // true
$guest->canCancel();      // false
$policy === $another;   // false
$policy->equals($another); // true
```

### Inherited factory contract

- Subclasses that do not opt in retain the v3 standard factory behavior. The base methods are no longer final so a subclass can opt in; the trait's of() is final while as() is overridable to define subtype-specific defaults.
- The public factory input remains a variadic list of native UnitEnum cases. Named variadic keys are discarded and input order is retained. The protected hook validates arity, case types and positional domain roles; the public variadic signature cannot express a heterogeneous fixed-arity tuple to a static analyzer. The typed constructor remains available for callers who need that signature.
- The trait's of() delegates to static::as()->of(), so as() declares the defaults for both entry points. Override as() only when different defaults are needed, retaining its non-nullable parameters, named arguments and subtype-aware return contract. Delegate to the protected final createCompositeBuilder() to reuse the construction and initialization checks. The hook receives concrete policies; explicit null is not accepted. Selected policies must be honored or rejected, not silently replaced. A fixed-policy subclass can reject even a conflicting policy that would happen to produce the same retained cases. Policy and domain input validation happen during of(), not when the reusable builder is captured.
- The hook returns the called subtype using normal construction; it must ensure that the parent constructor is called and that the retained cases correspond to the supplied input under the selected duplicate policy. Both trait factories check base initialization through the final unwrap() method before returning, throwing LogicException if the parent constructor was omitted. The native static return type is a type guarantee, not proof of valid domain state or policy application. The hook remains responsible for domain validation and policy compatibility; the factory does not recompute duplicate handling or verify arbitrary subclass state. No reflection, constructor bypass or automatic constructor-argument guessing is used.
- InheritedCompositeFactories is intended only for EnumComposite subclasses. Its @phpstan-require-extends annotation is enforced by static analysis, not by PHP itself. Generic code accepting `class-string<EnumComposite>` must not assume that every opt-in factory accepts every native case tuple or uses the standard defaults.
- The builder's PHPDoc result template preserves the concrete subtype. It does not infer domain-specific argument tuples; the native builder return type remains EnumComposite. Structural equality continues to compare retained cases and order policy rather than subclass identity or additional state.
- Further-derived classes inherit the parent's as() defaults or override as() with their own. They must supply a hook that returns the called subtype, or inherit a hook whose construction contract supports them. In a final subclass, returning new self is sufficient. Do not assume that an arbitrary constructor is compatible with new static.

A caller requesting a policy that conflicts with the example's fixed contract gets an exception when supplying cases:

```php
OrderStatusPolicy::as(duplicates: CompositeDuplicates::Preserve)
    ->of(OrderStatus::Paid, UserRole::Admin); // InvalidArgumentException
```

See [EnumComposite](../../examples/NativeExtension/Composite/EnumComposite.php) for the runnable example and [InheritedCompositeFactoriesTest](../../tests/NativeExtension/InheritedCompositeFactoriesTest.php) for the three-axis state, builder reuse, further-derived classes, initialization checks, policy conflicts and configurable defaults.
