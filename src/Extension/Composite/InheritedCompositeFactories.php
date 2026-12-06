<?php

declare(strict_types=1);

namespace Notonza\PhpEnumEx\Extension\Composite;

use UnitEnum;

/**
 * Opt-in factories for domain-specific EnumComposite subclasses.
 *
 * The subclass supplies the construction contract through createComposite().
 * The standard EnumComposite factories remain unchanged for other subclasses.
 *
 * @phpstan-require-extends EnumComposite
 */
trait InheritedCompositeFactories {

    /**
     * Creates a domain-specific composite using its own default policies.
     *
     * Example:
     * OrderStatusPolicy::of(OrderStatus::Paid, UserRole::Admin);
     * // OrderStatusPolicy wrapping the two supplied cases
     */
    final public static function of(UnitEnum ...$cases): static {
        return static::createComposite(null, null, array_values($cases));
    }

    /**
     * Captures explicitly requested policies in a reusable subtype-aware factory.
     * Null or omitted policies are resolved by the subclass when of() is called.
     *
     * Example:
     * OrderStatusPolicy::as(CompositeOrder::Insensitive, CompositeDuplicates::Reject)
     *     ->of(OrderStatus::Paid, UserRole::Admin); // OrderStatusPolicy
     *
     * @return EnumCompositeBuilder<static>
     */
    final public static function as(
        ?CompositeOrder      $order = null,
        ?CompositeDuplicates $duplicates = null,
    ): EnumCompositeBuilder {
        return new EnumCompositeBuilder(
            static fn (array $cases): static => static::createComposite($order, $duplicates, $cases),
        );
    }

    /**
     * Constructs the called subtype through its normal constructor or factory.
     *
     * Null denotes an unspecified policy. Resolve it to a domain default.
     * Honor explicitly requested policies or reject them when incompatible.
     * Validate the number, types and roles of the supplied native cases.
     * Cases arrive in input order with named variadic keys discarded.
     * Do not silently substitute policies or discard cases except under the selected duplicate policy.
     *
     * @param list<UnitEnum> $cases
     */
    abstract protected static function createComposite(
        ?CompositeOrder      $order,
        ?CompositeDuplicates $duplicates,
        array                $cases,
    ): static;
}
