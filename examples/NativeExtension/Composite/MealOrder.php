<?php

declare(strict_types=1);

namespace Examples\NativeExtension\Composite;

require_once __DIR__ . '/../../../vendor/autoload.php';

use InvalidArgumentException;
use LogicException;
use Notonza\PhpEnumEx\Extension\Composite\CompositeDuplicates;
use Notonza\PhpEnumEx\Extension\Composite\CompositeOrder;
use Notonza\PhpEnumEx\Extension\Composite\EnumComposite;
use Notonza\PhpEnumEx\Extension\Composite\EnumCompositeBuilder;
use Notonza\PhpEnumEx\Extension\Composite\InheritedCompositeFactories;
use UnitEnum;

enum MainDish {
    case Burger;
    case Cheeseburger;
    case Nuggets;
}

enum SideDish {
    case Fries;
    case Salad;
}

enum Drink {
    case Cola;
    case Coffee;
}

// A fictional restaurant: quantities matter, but ordering sequence does not.
// Only the highest applicable bundle discount is granted once per order.
final readonly class MealOrder extends EnumComposite {
    use InheritedCompositeFactories;

    /** @return EnumCompositeBuilder<static> */
    public static function as(
        CompositeOrder      $order = CompositeOrder::Insensitive,
        CompositeDuplicates $duplicates = CompositeDuplicates::Preserve,
    ): EnumCompositeBuilder {
        return self::createCompositeBuilder($order, $duplicates);
    }

    /** @param list<UnitEnum> $cases */
    protected static function createComposite(
        CompositeOrder      $order,
        CompositeDuplicates $duplicates,
        array               $cases,
    ): static {
        if ($order !== CompositeOrder::Insensitive || $duplicates !== CompositeDuplicates::Preserve) {
            throw new InvalidArgumentException('MealOrder requires Insensitive + Preserve');
        }

        if ($cases === []) {
            throw new InvalidArgumentException('An order requires at least one item');
        }

        foreach ($cases as $case) {
            if (!$case instanceof MainDish && !$case instanceof SideDish && !$case instanceof Drink) {
                throw new InvalidArgumentException('Unsupported menu item');
            }
        }

        return new self(CompositeOrder::Insensitive, CompositeDuplicates::Preserve, ...$cases);
    }

    // All prices are fictional integer amounts in yen.
    public function subtotal(): int {
        $total = 0;

        foreach ($this as $item) {
            $total += match ($item) {
                MainDish::Burger       => 400,
                MainDish::Cheeseburger => 450,
                MainDish::Nuggets      => 300,
                SideDish::Fries        => 250,
                SideDish::Salad        => 200,
                Drink::Cola            => 200,
                Drink::Coffee          => 220,
                default                => throw new LogicException('Unexpected menu item'),
            };
        }

        return $total;
    }

    public function discount(): int {
        return match (true) {
            $this->hasAll(
                MainDish::Cheeseburger, SideDish::Salad, Drink::Coffee,
            ) => 200,

            $this->hasAll(
                MainDish::Burger, SideDish::Fries, Drink::Cola,
            ) => 150,

            $this->hasAll(
                MainDish::Burger, MainDish::Burger, Drink::Cola,
            ) => 100,

            default => 0,
        };
    }

    public function price(): int {
        return $this->subtotal() - $this->discount();
    }
}

$burgerMeal = MealOrder::of(
    MainDish::Burger,
    SideDish::Fries,
    Drink::Cola,
);

$takeaway = MealOrder::as(
    CompositeOrder::Insensitive,
    CompositeDuplicates::Preserve,
);

$sameMeal = $takeaway->of(
    Drink::Cola,
    MainDish::Burger,
    SideDish::Fries,
);

assert($burgerMeal->subtotal() === 850);
assert($burgerMeal->discount() === 150);
assert($burgerMeal->price() === 700);
assert($burgerMeal !== $sameMeal);
assert($burgerMeal->equals($sameMeal));
assert(!$burgerMeal->equalsExactly($sameMeal));
assert($sameMeal->price() === $burgerMeal->price());

$doubleBurger = $takeaway->of(MainDish::Burger, MainDish::Burger, Drink::Cola);
$singleBurger = $takeaway->of(MainDish::Burger, Drink::Cola);

assert($doubleBurger->hasAll(MainDish::Burger, MainDish::Burger));
assert(!$singleBurger->hasAll(MainDish::Burger, MainDish::Burger));
assert(!$doubleBurger->equalsIgnoringOrder($singleBurger));
assert($doubleBurger->subtotal() === 1000);
assert($doubleBurger->price() === 900);
assert($singleBurger->discount() === 0);
assert($singleBurger->price() === 600);

// Additional items do not prevent a bundle discount.
$withExtra = $takeaway->of(MainDish::Nuggets, ...$burgerMeal->unwrap());

assert($withExtra->discount() === 150);
assert($withExtra->price() === 1000);
assert(!$withExtra->equals($burgerMeal));

// When two promotions qualify, the higher discount wins; they do not stack.
$familyOrder = $takeaway->of(
    MainDish::Cheeseburger,
    SideDish::Salad,
    Drink::Coffee,
    ...$burgerMeal->unwrap(),
);

assert($familyOrder->subtotal() === 1720);
assert($familyOrder->discount() === 200);
assert($familyOrder->price() === 1520);

$twoMeals = $takeaway->of(...$burgerMeal->unwrap(), ...$burgerMeal->unwrap());

assert(count($twoMeals) === 6);
assert($twoMeals->discount() === 150);
assert($twoMeals->price() === 1550);

try {
    MealOrder::as(duplicates: CompositeDuplicates::Remove)->of(MainDish::Burger);
    throw new LogicException('Expected incompatible policy rejection');
} catch (InvalidArgumentException) {
    // Even a singleton order must not silently change the requested policy.
}

try {
    MealOrder::as(CompositeOrder::Sensitive)->of(MainDish::Burger);
    throw new LogicException('Expected incompatible order policy rejection');
} catch (InvalidArgumentException) {
    // Adding an item earlier does not define a different kind of order.
}

try {
    MealOrder::of(CompositeOrder::Sensitive);
    throw new LogicException('Expected menu item rejection');
} catch (InvalidArgumentException) {
    // Native enum identity alone does not make a case a menu item.
}

try {
    MealOrder::of();
    throw new LogicException('Expected empty order rejection');
} catch (InvalidArgumentException) {
    // The domain requires at least one item.
}
