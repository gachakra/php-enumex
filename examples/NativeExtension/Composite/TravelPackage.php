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

enum Transport {
    case Flight;
    case Train;
    case Ferry;
    case RentalCar;
}

enum Accommodation {
    case Hotel;
    case Resort;
    case Camping;
}

enum PackageType {
    case RailStay;
    case AirResort;
    case DriveAndStay;
    case Custom;
}

enum PackageBenefit {
    case RailTravelGuide;
    case ResortWelcomePack;
    case RoadTripGuide;
}

// A fictional service bundle template, not an itinerary or booking.
// Each occurrence denotes one service component, not a physical reservation,
// a particular journey direction, a passenger count or a number of nights.
final readonly class TravelPackage extends EnumComposite {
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
            throw new InvalidArgumentException('TravelPackage requires Insensitive + Preserve');
        }

        $hasTransport     = false;
        $hasAccommodation = false;

        foreach ($cases as $case) {
            if ($case instanceof Transport) {
                $hasTransport = true;
            } elseif ($case instanceof Accommodation) {
                $hasAccommodation = true;
            } else {
                throw new InvalidArgumentException('Unsupported travel service');
            }
        }

        if (!$hasTransport || !$hasAccommodation) {
            throw new InvalidArgumentException('A package requires transport and accommodation');
        }

        return new self(CompositeOrder::Insensitive, CompositeDuplicates::Preserve, ...$cases);
    }

    // Named templates match the complete multiset, including quantities.
    public function packageType(): PackageType {
        return match (true) {
            $this->equals(self::of(Transport::Train, Accommodation::Hotel))     => PackageType::RailStay,
            $this->equals(self::of(Transport::Flight, Accommodation::Resort))   => PackageType::AirResort,
            $this->equals(self::of(Transport::RentalCar, Accommodation::Hotel)) => PackageType::DriveAndStay,
            default                                                            => PackageType::Custom,
        };
    }

    public function serviceCount(Transport|Accommodation $service): int {
        $count = 0;

        foreach ($this as $case) {
            if ($case === $service) {
                $count++;
            }
        }

        return $count;
    }

    // Independent, fictional benefits use containment rather than exact matching.
    // Each qualifying benefit is included once, even if services are repeated.
    /** @return list<PackageBenefit> */
    public function benefits(): array {
        $benefits = [];

        if ($this->hasAll(Transport::Train, Accommodation::Hotel)) {
            $benefits[] = PackageBenefit::RailTravelGuide;
        }

        if ($this->hasAll(Transport::Flight, Accommodation::Resort)) {
            $benefits[] = PackageBenefit::ResortWelcomePack;
        }

        if ($this->hasAll(Transport::RentalCar, Accommodation::Hotel)) {
            $benefits[] = PackageBenefit::RoadTripGuide;
        }

        return $benefits;
    }
}

$railStay = TravelPackage::of(Transport::Train, Accommodation::Hotel);

$packageFactory = TravelPackage::as(
    CompositeOrder::Insensitive,
    CompositeDuplicates::Preserve,
);

$reorderedRailStay = $packageFactory->of(Accommodation::Hotel, Transport::Train);

assert($railStay->packageType() === PackageType::RailStay);
assert($reorderedRailStay->packageType() === PackageType::RailStay);
assert($railStay->equals($reorderedRailStay));
assert(!$railStay->equalsExactly($reorderedRailStay));
assert($railStay->benefits() === [PackageBenefit::RailTravelGuide]);

$airResort    = $packageFactory->of(Transport::Flight, Accommodation::Resort);
$driveAndStay = $packageFactory->of(Transport::RentalCar, Accommodation::Hotel);

assert($airResort->packageType() === PackageType::AirResort);
assert($airResort->benefits() === [PackageBenefit::ResortWelcomePack]);
assert($driveAndStay->packageType() === PackageType::DriveAndStay);
assert($driveAndStay->benefits() === [PackageBenefit::RoadTripGuide]);

$extendedRailStay = $packageFactory->of(
    Transport::Train, Accommodation::Hotel, Transport::Train,
);

assert($extendedRailStay->packageType() === PackageType::Custom);
assert($extendedRailStay->benefits() === $railStay->benefits());
assert(!$extendedRailStay->equals($railStay));
assert($extendedRailStay->hasAll(...$railStay->unwrap()));
assert($extendedRailStay->serviceCount(Transport::Train) === 2);
assert($extendedRailStay->hasAll(Transport::Train, Transport::Train));
assert(!$railStay->hasAll(Transport::Train, Transport::Train));

$multiServicePackage = $packageFactory->of(
    Transport::Train, Accommodation::Hotel, Transport::Flight,
    Accommodation::Resort, Transport::RentalCar, Accommodation::Hotel,
);

assert($multiServicePackage->packageType() === PackageType::Custom);
assert($multiServicePackage->benefits() === [
    PackageBenefit::RailTravelGuide,
    PackageBenefit::ResortWelcomePack,
    PackageBenefit::RoadTripGuide,
]);
assert($multiServicePackage->serviceCount(Accommodation::Hotel) === 2);
assert($multiServicePackage->serviceCount(Transport::Ferry) === 0);

$reorderedPackage = $packageFactory->of(...array_reverse($multiServicePackage->unwrap()));

assert($multiServicePackage->equals($reorderedPackage));
assert(!$multiServicePackage->equalsExactly($reorderedPackage));
assert($multiServicePackage->benefits() === $reorderedPackage->benefits());

// A valid custom package need not qualify for any named template or benefit.
$islandCamping = $packageFactory->of(Transport::Ferry, Accommodation::Camping);

assert($islandCamping->packageType() === PackageType::Custom);
assert($islandCamping->benefits() === []);

foreach ([
    [],
    [Transport::Train],
    [Accommodation::Hotel, Accommodation::Resort],
    [Transport::Train, Accommodation::Hotel, PackageBenefit::RailTravelGuide],
] as $invalidPackage) {
    try {
        $packageFactory->of(...$invalidPackage);
        throw new LogicException('Expected malformed service package rejection');
    } catch (InvalidArgumentException) {
        // The service bundle requires both categories and only service cases.
    }
}

foreach ([
    TravelPackage::as(CompositeOrder::Sensitive),
    TravelPackage::as(duplicates: CompositeDuplicates::Remove),
    TravelPackage::as(duplicates: CompositeDuplicates::Reject),
] as $factory) {
    try {
        $factory->of(Transport::Train, Accommodation::Hotel);
        throw new LogicException('Expected incompatible package policy rejection');
    } catch (InvalidArgumentException) {
        // Component quantities matter, but the bundle is not an ordered route.
    }
}
