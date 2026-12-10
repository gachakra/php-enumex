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
    case CityCenter;
    case Airport;
}

enum Attraction {
    case Museum;
    case Beach;
    case Mountain;
}

enum TourRoute {
    case BeachThenMuseum;
    case MuseumThenBeach;
    case MountainCircuit;
    case Custom;
}

// An itinerary template or a visit profile, not an actual route or reservation.
final readonly class TourPattern extends EnumComposite {
    use InheritedCompositeFactories;

    /** @param list<UnitEnum> $cases */
    protected static function createComposite(
        ?CompositeOrder      $order,
        ?CompositeDuplicates $duplicates,
        array                $cases,
    ): static {
        foreach ($cases as $case) {
            if (!$case instanceof Hub && !$case instanceof Attraction) {
                throw new InvalidArgumentException('Unsupported case for TourPattern');
            }
        }

        return new self(
            $order      ?? CompositeOrder::Sensitive,
            $duplicates ?? CompositeDuplicates::Preserve,
            ...$cases,
        );
    }

    // Recognizes complete retained stop sequences, not subsequences.
    public function routeType(): TourRoute {
        if ($this->order() !== CompositeOrder::Sensitive) {
            throw new LogicException('Route classification requires an ordered itinerary');
        }

        return match ($this->unwrap()) {
            [Hub::CityCenter, Attraction::Beach, Hub::CityCenter, Attraction::Museum, Hub::CityCenter]
                => TourRoute::BeachThenMuseum,

            [Hub::CityCenter, Attraction::Museum, Hub::CityCenter, Attraction::Beach, Hub::CityCenter]
                => TourRoute::MuseumThenBeach,

            [Hub::Airport, Attraction::Mountain, Hub::Airport]
                => TourRoute::MountainCircuit,

            default => TourRoute::Custom,
        };
    }

    public function visitCount(Hub|Attraction $destination): int {
        $count = 0;

        foreach ($this as $case) {
            if ($case === $destination) {
                $count++;
            }
        }

        return $count;
    }
}

$stops = [
    Hub::CityCenter, Attraction::Beach, Hub::CityCenter, Attraction::Museum, Hub::CityCenter,
];

$guidedTour = TourPattern::of(...$stops);

$visits = TourPattern::as(
    CompositeOrder::Insensitive,
    CompositeDuplicates::Preserve,
);

$destinations = TourPattern::as(
    CompositeOrder::Insensitive,
    CompositeDuplicates::Remove,
);

$visitProfile        = $visits->of(...$stops);
$destinationCoverage = $destinations->of(...$stops);

assert($guidedTour->routeType() === TourRoute::BeachThenMuseum);
assert($guidedTour->equalsExactly($visitProfile));
assert(!$guidedTour->equals($visitProfile));
assert($visitProfile->visitCount(Hub::CityCenter) === 3);
assert($destinationCoverage->unwrap() === [Hub::CityCenter, Attraction::Beach, Attraction::Museum]);
assert(!$visitProfile->equalsIgnoringOrder($destinationCoverage));

$alternateStops = [
    Hub::CityCenter, Attraction::Museum, Hub::CityCenter, Attraction::Beach, Hub::CityCenter,
];

$alternateTour = TourPattern::of(...$alternateStops);

assert($alternateTour->routeType() === TourRoute::MuseumThenBeach);
assert(!$guidedTour->equals($alternateTour));
assert($guidedTour->equalsIgnoringOrder($alternateTour));
assert($visitProfile->equals($visits->of(...$alternateStops)));
assert(!$visitProfile->equalsExactly($visits->of(...$alternateStops)));
assert($destinationCoverage->equals($destinations->of(...$alternateStops)));

$withoutIntermediateReturn = [
    Hub::CityCenter, Attraction::Beach, Attraction::Museum, Hub::CityCenter,
];

assert(TourPattern::of(...$withoutIntermediateReturn)->routeType() === TourRoute::Custom);
assert(!$visitProfile->equals($visits->of(...$withoutIntermediateReturn)));
assert($destinationCoverage->equals($destinations->of(...$withoutIntermediateReturn)));
assert($visitProfile->hasAll(Hub::CityCenter, Hub::CityCenter, Hub::CityCenter));
assert(!$destinationCoverage->hasAll(Hub::CityCenter, Hub::CityCenter));

$mountainTour = TourPattern::of(Hub::Airport, Attraction::Mountain, Hub::Airport);

assert($mountainTour->routeType() === TourRoute::MountainCircuit);
assert($mountainTour->visitCount(Hub::Airport) === 2);
assert($mountainTour->visitCount(Attraction::Beach) === 0);
assert(TourPattern::of(
    Hub::Airport, Attraction::Mountain, Hub::Airport, Attraction::Beach,
)->routeType() === TourRoute::Custom);

// A template may be incomplete; no stops is an empty custom template.
assert(TourPattern::of()->routeType() === TourRoute::Custom);
assert($destinations->of()->isEmpty());

foreach ([$visitProfile, $destinationCoverage] as $profile) {
    try {
        $profile->routeType();
        throw new InvalidArgumentException('Expected ordered itinerary requirement');
    } catch (LogicException $exception) {
        assert($exception->getMessage() === 'Route classification requires an ordered itinerary');
    }
}

try {
    TourPattern::of(TourRoute::Custom);
    throw new LogicException('Expected unsupported stop rejection');
} catch (InvalidArgumentException) {
    // A route classification is not a stop.
}
