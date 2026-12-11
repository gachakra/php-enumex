<?php

declare(strict_types=1);

namespace Examples\NativeExtension\Composite;

require_once __DIR__ . '/../../../vendor/autoload.php';

use InvalidArgumentException;
use LogicException;
use Notonza\PhpEnumEx\Extension\Composite\CompositeDuplicates;
use Notonza\PhpEnumEx\Extension\Composite\CompositeOrder;
use Notonza\PhpEnumEx\Extension\Composite\EnumComposite;
use Notonza\PhpEnumEx\Extension\Composite\InheritedCompositeFactories;
use UnitEnum;

enum Hub {
    case Hotel;
    case Airport;
    case CityCenter;
}

enum Attraction {
    case Beach;
    case Museum;
    case Mountain;
}

enum Dining {
    case Restaurant;
    case Bar;
}

// A fictional activity and dining cost model, not a booking or actual travel quote.
final readonly class TourPattern extends EnumComposite {
    use InheritedCompositeFactories;

    /** @param list<UnitEnum> $cases */
    protected static function createComposite(
        CompositeOrder      $order,
        CompositeDuplicates $duplicates,
        array               $cases,
    ): static {
        if ($order === CompositeOrder::Sensitive && $duplicates === CompositeDuplicates::Remove) {
            throw new InvalidArgumentException('Ordered itinerary construction does not support duplicate removal');
        }

        foreach ($cases as $case) {
            if (!$case instanceof Hub
                && !$case instanceof Attraction
                && !$case instanceof Dining) {
                throw new InvalidArgumentException('Unsupported case for TourPattern');
            }
        }

        return new self($order, $duplicates, ...$cases);
    }

    // Counts retained stops, not the frequency of visits before duplicate removal.
    public function visitCount(Hub|Attraction|Dining $destination): int {
        $count = 0;

        foreach ($this as $stop) {
            if ($stop === $destination) {
                $count++;
            }
        }

        return $count;
    }

    public function subtotal(): int {
        $total = 0;

        foreach ($this as $stop) {
            $total += match ($stop) {
                Attraction::Beach    => 2000,
                Attraction::Museum   => 1500,
                Attraction::Mountain => 3000,
                Dining::Restaurant   => 4000,
                Dining::Bar          => 2500,

                Hub::Hotel,
                Hub::Airport,
                Hub::CityCenter      => 0,

                default => throw new LogicException('Unexpected destination'),
            };
        }

        return $total;
    }

    // Apply only the largest eligible discount. Sequence discounts require an ordered itinerary.
    public function discount(): int {
        return match (true) {
            $this->orderPolicy() === CompositeOrder::Sensitive
                && $this->hasConsecutiveStops(
                    Dining::Restaurant,
                    Dining::Bar,
                ) => 2000,

            $this->hasAll(
                Attraction::Beach,
                Attraction::Beach,
                Attraction::Museum,
            ) => 1500,

            $this->hasAll(
                Dining::Restaurant,
                Dining::Bar,
            ) => 1000,

            default => 0,
        };
    }

    public function estimatedCost(): int {
        return $this->subtotal() - $this->discount();
    }

    private function hasConsecutiveStops(
        Hub|Attraction|Dining $first,
        Hub|Attraction|Dining $second,
    ): bool {
        $stops = $this->unwrap();

        foreach ($stops as $index => $stop) {
            if ($stop === $first && ($stops[$index + 1] ?? null) === $second) {
                return true;
            }
        }

        return false;
    }
}

// One day: sightseeing, a hotel break, sunset at the beach, dinner and drinks.
$stops = [
    Hub::Hotel,
    Attraction::Beach,
    Attraction::Museum,
    Hub::Hotel,
    Attraction::Beach, // Sunset chilling
    Dining::Restaurant,
    Dining::Bar,
    Hub::Hotel,        // Sleep deeply
];

$itinerary = TourPattern::as(
    CompositeOrder::Sensitive,
    CompositeDuplicates::Preserve,
)->of(...$stops);

$visitProfile = TourPattern::as(
    CompositeOrder::Insensitive,
    CompositeDuplicates::Preserve,
)->of(...$stops);

$destinationCoverage = TourPattern::as(
    CompositeOrder::Insensitive,
    CompositeDuplicates::Remove,
)->of(...$stops);


$itinerary->estimatedCost();           // 10000 (JPY)
$visitProfile->estimatedCost();        // 10500
$destinationCoverage->estimatedCost(); //  9000

assert($itinerary->subtotal() === 12000);
assert($visitProfile->subtotal() === 12000);
assert($destinationCoverage->subtotal() === 10000);
assert($itinerary->discount() === 2000);
assert($visitProfile->discount() === 1500);
assert($destinationCoverage->discount() === 1000);
assert($itinerary->estimatedCost() === 10000);
assert($visitProfile->estimatedCost() === 10500);
assert($destinationCoverage->estimatedCost() === 9000);

assert(count($itinerary) === 8);
assert(count($visitProfile) === 8);
assert(count($destinationCoverage) === 5);
assert($visitProfile->visitCount(Hub::Hotel) === 3);
assert($visitProfile->visitCount(Attraction::Beach) === 2);
assert($destinationCoverage->visitCount(Hub::Hotel) === 1);
assert($destinationCoverage->visitCount(Attraction::Beach) === 1);
assert($destinationCoverage->unwrap() === [
    Hub::Hotel, Attraction::Beach, Attraction::Museum, Dining::Restaurant, Dining::Bar,
]);

assert($itinerary->orderPolicy() === CompositeOrder::Sensitive);
assert($itinerary->duplicatesPolicy() === CompositeDuplicates::Preserve);
assert($destinationCoverage->orderPolicy() === CompositeOrder::Insensitive);
assert($destinationCoverage->duplicatesPolicy() === CompositeDuplicates::Remove);
assert(TourPattern::of(...$stops)->equals($itinerary));
assert($itinerary->equalsExactly($visitProfile));
assert($itinerary->equalsIgnoringOrder($visitProfile));
assert(!$itinerary->equals($visitProfile));
assert(!$visitProfile->equals($destinationCoverage));

// Reversing the dining order changes the ordered discount, not unordered profiles.
$alternateStops = [
    Hub::Hotel,
    Attraction::Beach,
    Attraction::Museum,
    Hub::Hotel,
    Attraction::Beach,
    Dining::Bar,
    Dining::Restaurant,
    Hub::Hotel,
];

$alternateTour = TourPattern::of(...$alternateStops);
$visits = TourPattern::as(CompositeOrder::Insensitive, CompositeDuplicates::Preserve);
$destinations = TourPattern::as(CompositeOrder::Insensitive, CompositeDuplicates::Remove);

assert($alternateTour->subtotal() === 12000);
assert($alternateTour->discount() === 1500);
assert($alternateTour->estimatedCost() === 10500);
assert(!$itinerary->equals($alternateTour));
assert($itinerary->equalsIgnoringOrder($alternateTour));
assert($visitProfile->equals($visits->of(...$alternateStops)));
assert($visits->of(...$alternateStops)->estimatedCost() === 10500);
assert($destinationCoverage->equals($destinations->of(...$alternateStops)));
assert($destinations->of(...$alternateStops)->estimatedCost() === 9000);

// The dining discount needs both stops; the larger discount needs adjacency.
assert(TourPattern::of(Dining::Restaurant, Dining::Bar)->discount() === 2000);
assert(TourPattern::of(Dining::Restaurant, Hub::Hotel, Dining::Bar)->discount() === 1000);
assert(TourPattern::of(Dining::Bar, Dining::Restaurant)->discount() === 1000);
assert(TourPattern::of(Dining::Restaurant)->discount() === 0);
assert(TourPattern::of(Dining::Bar)->discount() === 0);
assert(TourPattern::of(Attraction::Beach, Attraction::Museum)->discount() === 0);
assert(TourPattern::of(Attraction::Beach, Attraction::Beach, Attraction::Museum)->discount() === 1500);
assert(TourPattern::of(Hub::Airport, Attraction::Mountain, Hub::CityCenter)->subtotal() === 3000);
assert(TourPattern::of()->estimatedCost() === 0);
assert($destinations->of()->isEmpty());

// Removing a visit changes the multiplicity profile, but not distinct coverage.
$fewerStops = [
    Hub::Hotel, Attraction::Beach, Attraction::Museum, Dining::Restaurant, Dining::Bar, Hub::Hotel,
];

assert(!$visitProfile->equals($visits->of(...$fewerStops)));
assert($destinationCoverage->equals($destinations->of(...$fewerStops)));
assert($visitProfile->hasAll(Attraction::Beach, Attraction::Beach));
assert(!$destinationCoverage->hasAll(Attraction::Beach, Attraction::Beach));

// All five supported policy pairs, including the no-repetition constraint.
$repeatedInput = [Hub::Airport, Attraction::Mountain, Hub::Airport];
$distinctInput = [Hub::Airport, Attraction::Mountain];

foreach (CompositeOrder::cases() as $order) {
    foreach (CompositeDuplicates::cases() as $duplicates) {
        if ($order === CompositeOrder::Sensitive && $duplicates === CompositeDuplicates::Remove) {
            continue;
        }

        $factory = TourPattern::as($order, $duplicates);
        $value   = $factory->of(...$distinctInput);

        assert($value->orderPolicy() === $order);
        assert($value->duplicatesPolicy() === $duplicates);
        assert($value->unwrap() === $distinctInput);
        assert($value->visitCount(Hub::Airport) === 1);
        assert($value->estimatedCost() === 3000);
        assert($factory->of()->estimatedCost() === 0);

        if ($duplicates === CompositeDuplicates::Reject) {
            try {
                $factory->of(...$repeatedInput);
                throw new LogicException('Expected repeated case rejection');
            } catch (InvalidArgumentException $exception) {
                assert(str_starts_with($exception->getMessage(), 'Duplicate native enum case: '));
            }
        } else {
            $repeatedValue = $factory->of(...$repeatedInput);

            assert($repeatedValue->unwrap() === (
                $duplicates === CompositeDuplicates::Remove ? $distinctInput : $repeatedInput
            ));
            assert($repeatedValue->visitCount(Hub::Airport) === (
                $duplicates === CompositeDuplicates::Remove ? 1 : 2
            ));
        }
    }
}

// The policy pair is invalid even for empty or distinct input. A builder validates at of().
foreach ([
    TourPattern::as(CompositeOrder::Sensitive, CompositeDuplicates::Remove),
    TourPattern::as(duplicates: CompositeDuplicates::Remove),
] as $factory) {
    foreach ([$repeatedInput, $distinctInput, []] as $input) {
        try {
            $factory->of(...$input);
            throw new LogicException('Expected incompatible policy rejection');
        } catch (InvalidArgumentException $exception) {
            assert($exception->getMessage() === 'Ordered itinerary construction does not support duplicate removal');
        }
    }
}

try {
    TourPattern::of(CompositeOrder::Sensitive);
    throw new LogicException('Expected unsupported stop rejection');
} catch (InvalidArgumentException $exception) {
    assert($exception->getMessage() === 'Unsupported case for TourPattern');
}
