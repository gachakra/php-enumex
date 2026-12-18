<?php

declare(strict_types=1);

namespace Notonza\PhpEnumEx\Extension\Composite;

use UnitEnum;

/**
 * Opt-in factories for domain-specific EnumComposite subclasses.
 *
 * The subclass supplies the construction contract through createComposite().
 * The standard EnumComposite factories remain unchanged for other subclasses.
 * The hook is trusted to enforce domain invariants and honor explicit policies.
 * The PHPStan requirement is a static-analysis constraint, not a native trait restriction.
 *
 * @phpstan-require-extends EnumComposite
 */
trait InheritedCompositeFactories {

    /**
     * Creates a domain-specific composite using its own default policies.
     * The hook must validate the input and construct a valid domain value.
     * The factory checks base initialization, not arbitrary subclass invariants.
     *
     * Example:
     * OrderStatusPolicy::of(OrderStatus::Paid, UserRole::Admin);
     * // OrderStatusPolicy wrapping the two supplied cases
     */
    final public static function of(UnitEnum ...$cases): static {
        return static::as()->of(...$cases);
    }

    /**
     * Captures selected policies in a reusable subtype-aware factory.
     * Override as() with different defaults to customize the direct and builder factories.
     * Delegate to createCompositeBuilder() to retain the standard construction path.
     * The hook must honor or reject the selected policies; validation runs at of().
     *
     * Example:
     * OrderStatusPolicy::as(CompositeOrder::Insensitive, CompositeDuplicates::Reject)
     *     ->of(OrderStatus::Paid, UserRole::Admin); // OrderStatusPolicy
     *
     * @return EnumCompositeBuilder<static>
     */
    public static function as(
        CompositeOrder      $order = CompositeOrder::Sensitive,
        CompositeDuplicates $duplicates = CompositeDuplicates::Preserve,
    ): EnumCompositeBuilder {
        return self::createCompositeBuilder($order, $duplicates);
    }

    /**
     * Shared builder construction for subclasses overriding as().
     *
     * @return EnumCompositeBuilder<static>
     */
    final protected static function createCompositeBuilder(
        CompositeOrder      $order,
        CompositeDuplicates $duplicates,
    ): EnumCompositeBuilder {
        $factory = static function (array $cases) use ($order, $duplicates) {
            // EnumCompositeBuilder::of() supplies a normalized list of native cases.
            /** @var list<UnitEnum> $cases */
            return self::createInitializedComposite($order, $duplicates, $cases);
        };

        return new EnumCompositeBuilder($factory);
    }

    /**
     * Constructs the called subtype through its normal constructor or factory.
     * The native static return type guarantees the returned type, not its initialized state.
     * Call the parent constructor and satisfy all domain invariants before returning.
     *
     * Policies are already resolved by as(). Honor them or reject incompatible combinations.
     * Validate the number, types and roles of the supplied native cases.
     * Cases arrive in input order with named variadic keys discarded.
     * Do not silently substitute policies or discard cases except under the selected duplicate policy.
     *
     * @param list<UnitEnum> $cases
     */
    abstract protected static function createComposite(
        CompositeOrder      $order,
        CompositeDuplicates $duplicates,
        array               $cases,
    ): static;

    /** @param list<UnitEnum> $cases */
    private static function createInitializedComposite(
        CompositeOrder      $order,
        CompositeDuplicates $duplicates,
        array               $cases,
    ): static {
        $composite = static::createComposite($order, $duplicates, $cases);
        $composite->unwrap();

        return $composite;
    }
}
