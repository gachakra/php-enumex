<?php

declare(strict_types=1);

namespace Notonza\PhpEnumEx\Extension\Composite;

use ArrayIterator;
use Countable;
use InvalidArgumentException;
use IteratorAggregate;
use LogicException;
use OutOfBoundsException;
use UnitEnum;

/**
 * Readonly composite of native enum cases, possibly from different enum types.
 * Input order is retained regardless of the comparison policy.
 * Both applied policies are retained; only order policy participates in structural equality.
 *
 * Examples below assume App\Country is a pure enum with Japan and France,
 * App\OrderStatus has Paid, and App\UserRole has Admin.
 * $route denotes EnumComposite::of(Country::Japan, Country::France, Country::Japan).
 * $pair denotes EnumComposite::of(Country::Japan, Country::France).
 * $reverse denotes EnumComposite::of(Country::France, Country::Japan).
 *
 * @implements IteratorAggregate<int, UnitEnum>
 */
readonly class EnumComposite implements Countable, IteratorAggregate {

    /** @var list<UnitEnum> */
    private array $cases;

    /**
     * Stores native cases in input order. Subclasses choose the policies explicitly.
     * Named variadic keys are discarded; only the supplied cases and their order matter.
     *
     * Example:
     * // Inside a custom route composite's constructor:
     * parent::__construct(
     *     CompositeOrder::Sensitive,
     *     CompositeDuplicates::Preserve,
     *     $origin,
     *     $destination,
     * );
     *
     * @throws InvalidArgumentException If Reject is selected and a case is repeated.
     */
    protected function __construct(
        private CompositeOrder      $order,
        private CompositeDuplicates $duplicates,
        UnitEnum                 ...$cases,
    ) {
        $retained = [];

        foreach ($cases as $case) {
            if ($duplicates !== CompositeDuplicates::Preserve && in_array($case, $retained, true)) {
                if ($duplicates === CompositeDuplicates::Reject) {
                    throw new InvalidArgumentException(
                        'Duplicate native enum case: ' . $case::class . '::' . $case->name,
                    );
                }

                continue;
            }

            $retained[] = $case;
        }

        $this->cases = $retained;
    }

    /**
     * Creates a standard composite with order sensitivity and duplicate preservation.
     * The inherited standard implementation returns EnumComposite even through a subclass.
     * A subclass may opt in to InheritedCompositeFactories for subtype-specific creation.
     *
     * Example:
     * EnumComposite::of(Country::Japan, Country::France, Country::Japan);
     * // Composite retaining [Country::Japan, Country::France, Country::Japan]
     * EnumComposite::of(OrderStatus::Paid, UserRole::Admin);
     * // Composite retaining [OrderStatus::Paid, UserRole::Admin]
     */
    public static function of(UnitEnum ...$cases): self {
        return self::as()->of(...$cases);
    }

    /**
     * Selects the comparison and construction policies before supplying the cases.
     * Returns an immutable, reusable factory; no composite is created until of() is called.
     *
     * Example:
     * $countries = EnumComposite::as(
     *     CompositeOrder::Insensitive,
     *     CompositeDuplicates::Remove,
     * )->of(Country::Japan, Country::France, Country::Japan);
     * $countries->unwrap(); // [Country::Japan, Country::France]
     * EnumComposite::as(duplicates: CompositeDuplicates::Reject)
     *     ->of(Country::Japan, Country::Japan); // throws InvalidArgumentException
     *
     * @return EnumCompositeBuilder<EnumComposite>
     */
    public static function as(
        CompositeOrder      $order = CompositeOrder::Sensitive,
        CompositeDuplicates $duplicates = CompositeDuplicates::Preserve,
    ): EnumCompositeBuilder {
        return new EnumCompositeBuilder(
            static fn (array $cases): self => new self($order, $duplicates, ...$cases),
        );
    }

    /**
     * Returns the retained native cases as a zero-based list in input order.
     *
     * Example:
     * $route->unwrap(); // [Country::Japan, Country::France, Country::Japan]
     * [$origin, $destination] = $pair->unwrap();
     * // $origin = Country::Japan, $destination = Country::France
     *
     * @return list<UnitEnum>
     * @throws LogicException If a subclass did not call the parent constructor.
     */
    final public function unwrap(): array {
        if (!isset($this->cases)) {
            throw new LogicException(static::class . ' must call parent::__construct() with native enum cases');
        }

        return $this->cases;
    }

    /**
     * Returns the retained native case at the given zero-based index.
     *
     * Example:
     * $route->at(0); // Country::Japan
     * $route->at(1); // Country::France
     * $route->at(3); // throws OutOfBoundsException
     *
     * @throws OutOfBoundsException If the zero-based index does not exist.
     */
    final public function at(int $index): UnitEnum {
        $cases = $this->unwrap();

        return $cases[$index] ?? throw new OutOfBoundsException('No native enum case at index ' . $index);
    }

    /**
     * Returns the applied order policy; it does not change the iteration order.
     *
     * Example:
     * $route->orderPolicy(); // CompositeOrder::Sensitive
     * EnumComposite::as(CompositeOrder::Insensitive)
     *     ->of(Country::Japan, Country::France)->orderPolicy(); // CompositeOrder::Insensitive
     */
    final public function orderPolicy(): CompositeOrder {
        $this->unwrap();

        return $this->order;
    }

    /**
     * Alias for orderPolicy(), retained for compatibility.
     *
     * @see self::orderPolicy()
     */
    final public function order(): CompositeOrder {
        return $this->orderPolicy();
    }

    /**
     * Returns the duplicate policy applied during construction.
     * This is not evidence that any occurrence was actually removed.
     *
     * Example:
     * $route->duplicatesPolicy(); // CompositeDuplicates::Preserve
     * EnumComposite::as(duplicates: CompositeDuplicates::Remove)
     *     ->of(Country::Japan)->duplicatesPolicy(); // CompositeDuplicates::Remove
     */
    final public function duplicatesPolicy(): CompositeDuplicates {
        $this->unwrap();

        return $this->duplicates;
    }

    /**
     * Returns the number of retained occurrences, including duplicates.
     *
     * Example:
     * $route->count(); // 3
     * count($route); // 3
     * EnumComposite::of()->count(); // 0
     */
    final public function count(): int {
        return count($this->unwrap());
    }

    /**
     * Iterates over the retained native cases with zero-based integer keys, in input order.
     * Changes to the returned iterator do not change the composite.
     *
     * Example:
     * foreach ($route as $index => $case) {
     *     echo $index . ': ' . $case->name . PHP_EOL;
     * }
     * // 0: Japan
     * // 1: France
     * // 2: Japan
     *
     * @return ArrayIterator<int, UnitEnum>
     */
    final public function getIterator(): ArrayIterator {
        return new ArrayIterator($this->unwrap());
    }

    /**
     * Checks whether the exact native case occurs at least once.
     *
     * Example:
     * $route->has(Country::Japan); // true
     * $route->has(OrderStatus::Paid); // false
     */
    final public function has(UnitEnum $case): bool {
        return in_array($case, $this->unwrap(), true);
    }

    /**
     * Checks that every requested occurrence exists, regardless of order.
     * Repeated targets require repeated cases. No targets returns true.
     *
     * Example:
     * $route->hasAll(Country::France, Country::Japan); // true
     * $route->hasAll(Country::Japan, Country::Japan); // true
     * $pair->hasAll(Country::Japan, Country::Japan); // false
     * $route->hasAll(); // true
     */
    final public function hasAll(UnitEnum ...$cases): bool {
        $available = self::frequencies($this->unwrap());

        foreach (self::frequencies($cases) as $id => $count) {
            if (($available[$id] ?? 0) < $count) {
                return false;
            }
        }

        return true;
    }

    /**
     * Checks that at least one requested native case exists. No targets returns false.
     *
     * Example:
     * $route->hasAny(OrderStatus::Paid, Country::Japan); // true
     * $route->hasAny(OrderStatus::Paid, UserRole::Admin); // false
     * $route->hasAny(); // false
     */
    final public function hasAny(UnitEnum ...$cases): bool {
        $retained = $this->unwrap();

        foreach ($cases as $case) {
            if (in_array($case, $retained, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Returns true when the composite contains no cases.
     *
     * Example:
     * $route->isEmpty(); // false
     * EnumComposite::of()->isEmpty(); // true
     */
    final public function isEmpty(): bool {
        return $this->unwrap() === [];
    }

    /**
     * Returns true when the composite contains at least one case.
     *
     * Example:
     * $route->isNotEmpty(); // true
     * EnumComposite::of()->isNotEmpty(); // false
     */
    final public function isNotEmpty(): bool {
        return !$this->isEmpty();
    }

    /**
     * Compares the retained sequence, including order and multiplicity, independently of policy.
     *
     * Example:
     * $pair->equalsExactly(EnumComposite::of(Country::Japan, Country::France)); // true
     * $pair->equalsExactly($reverse); // false
     * $pair->equalsExactly($route); // false
     */
    final public function equalsExactly(self $other): bool {
        return $this->unwrap() === $other->unwrap();
    }

    /**
     * Compares the retained case multiplicities, ignoring order and comparison policy.
     *
     * Example:
     * $pair->equalsIgnoringOrder($reverse); // true
     * $route->equalsIgnoringOrder($pair); // false (different occurrence counts)
     * $route->equalsIgnoringOrder(
     *     EnumComposite::of(Country::France, Country::Japan, Country::Japan),
     * ); // true
     */
    final public function equalsIgnoringOrder(self $other): bool {
        // Integer identity keys and integer counts; map insertion order is irrelevant.
        return self::frequencies($this->unwrap()) == self::frequencies($other->unwrap());
    }

    /**
     * Compares composites with the same order policy according to that policy.
     * Different order policies are unequal; duplicate policy, construction history, subclass and extra state are ignored.
     *
     * Example:
     * $pair->equals($reverse); // false
     * $unordered = EnumComposite::as(CompositeOrder::Insensitive);
     * $a = $unordered->of(Country::Japan, Country::France);
     * $b = $unordered->of(Country::France, Country::Japan);
     * $a->equals($b); // true
     * $a->equals($pair); // false (different order policies)
     * $a->equalsExactly($pair); // true (same retained sequence)
     */
    final public function equals(self $other): bool {
        $order = $this->orderPolicy();

        if ($order !== $other->orderPolicy()) {
            return false;
        }

        return match ($order) {
            CompositeOrder::Sensitive   => $this->equalsExactly($other),
            CompositeOrder::Insensitive => $this->equalsIgnoringOrder($other),
        };
    }

    /**
     * Enum cases are singleton objects. Their object IDs are unique while the input cases are alive.
     *
     * @param array<array-key, UnitEnum> $cases
     * @return array<int, positive-int>
     */
    private static function frequencies(array $cases): array {
        $counts = [];

        foreach ($cases as $case) {
            $id = spl_object_id($case);
            $counts[$id] = ($counts[$id] ?? 0) + 1;
        }

        return $counts;
    }

    /**
     * Native PHP object serialization is not supported yet.
     * The inherited magic hooks reject serialization and object-format restoration.
     * Subclasses implementing the legacy Serializable interface are outside this contract.
     *
     * Example:
     * serialize($route); // throws LogicException
     *
     * @return array<string, mixed>
     * @throws LogicException Always.
     */
    final public function __serialize(): array {
        throw new LogicException(
            'Serialization of EnumComposite is not supported YET',
        );
    }

    /**
     * Rejects native PHP object-format restoration, which would bypass the construction contract.
     * Legacy Serializable restoration is outside the supported contract.
     *
     * Example:
     * $route->__unserialize([]); // throws LogicException
     *
     * @param array<array-key, mixed> $data
     * @throws LogicException Always.
     */
    final public function __unserialize(array $data): void {
        throw new LogicException(
            'Deserialization of EnumComposite is not supported YET',
        );
    }
}
