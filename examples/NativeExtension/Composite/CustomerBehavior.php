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

enum Browsing {
    case Search;
    case Product;
    case Review;
}

enum Shopping {
    case Cart;
    case Checkout;
    case Purchase;
}

enum JourneyType {
    case DirectPurchase;
    case PurchaseAfterReview;
    case ReturnToProductBeforePurchase;
    case ReturnedToBrowsing;
    case Unclassified;
}

// A short selected event trace or a projection of its event types, not a full session.
abstract readonly class CustomerBehavior extends EnumComposite {
    use InheritedCompositeFactories;

    // All subclasses share this input vocabulary and constructor contract.
    final protected function __construct(
        CompositeOrder      $order,
        CompositeDuplicates $duplicates,
        UnitEnum         ...$cases,
    ) {
        foreach ($cases as $case) {
            if (!$case instanceof Browsing && !$case instanceof Shopping) {
                throw new InvalidArgumentException('Unsupported case for CustomerBehavior');
            }
        }

        parent::__construct($order, $duplicates, ...$cases);
    }

    /** @param list<UnitEnum> $cases */
    protected static function createComposite(
        CompositeOrder      $order,
        CompositeDuplicates $duplicates,
        array               $cases,
    ): static {
        return new static($order, $duplicates, ...$cases);
    }

    // Counts retained occurrences; a distinct-type profile reports presence, not source frequency.
    public function eventCount(Browsing|Shopping $event): int {
        $count = 0;

        foreach ($this as $case) {
            if ($case === $event) {
                $count++;
            }
        }

        return $count;
    }
}

final readonly class PurchaseJourney extends CustomerBehavior {

    /** @param list<UnitEnum> $cases */
    protected static function createComposite(
        CompositeOrder      $order,
        CompositeDuplicates $duplicates,
        array               $cases,
    ): static {
        if ($order !== CompositeOrder::Sensitive || $duplicates === CompositeDuplicates::Remove) {
            throw new InvalidArgumentException('A purchase journey requires order and must retain every supplied event');
        }

        return parent::createComposite($order, $duplicates, $cases);
    }

    // Classifies the retained sequence; the labels describe observations, not causes.
    public function journeyType(): JourneyType {
        return match ($this->unwrap()) {
            [Browsing::Search, Browsing::Product, Shopping::Purchase]                    => JourneyType::DirectPurchase,
            [Browsing::Product, Browsing::Review, Shopping::Purchase]                    => JourneyType::PurchaseAfterReview,
            [Browsing::Product, Browsing::Review, Browsing::Product, Shopping::Purchase] => JourneyType::ReturnToProductBeforePurchase,
            [Browsing::Product, Shopping::Cart, Browsing::Product]                       => JourneyType::ReturnedToBrowsing,
            default                                                                      => JourneyType::Unclassified,
        };
    }
}

// Engagement compares event frequencies without interpreting their order.
final readonly class EngagementProfile extends CustomerBehavior {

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
        if ($order !== CompositeOrder::Insensitive || $duplicates === CompositeDuplicates::Remove) {
            throw new InvalidArgumentException('An engagement profile must retain every supplied event without order sensitivity');
        }

        return parent::createComposite($order, $duplicates, $cases);
    }
}

// Feature usage compares distinct event types, regardless of frequency or order.
final readonly class FeatureUsageProfile extends CustomerBehavior {

    /** @return EnumCompositeBuilder<static> */
    public static function as(
        CompositeOrder      $order = CompositeOrder::Insensitive,
        CompositeDuplicates $duplicates = CompositeDuplicates::Remove,
    ): EnumCompositeBuilder {
        return self::createCompositeBuilder($order, $duplicates);
    }

    /** @param list<UnitEnum> $cases */
    protected static function createComposite(
        CompositeOrder      $order,
        CompositeDuplicates $duplicates,
        array               $cases,
    ): static {
        if ($order !== CompositeOrder::Insensitive || $duplicates === CompositeDuplicates::Preserve) {
            throw new InvalidArgumentException('A feature usage profile requires distinct event types without order sensitivity');
        }

        return parent::createComposite($order, $duplicates, $cases);
    }
}

$observedEvents = [Browsing::Product, Browsing::Review, Browsing::Product, Shopping::Purchase];

$purchaseJourney = PurchaseJourney::of(...$observedEvents);

$engagement   = EngagementProfile::as();
$featureUsage = FeatureUsageProfile::as();

$engagementProfile   = EngagementProfile::of(...$observedEvents);
$featureUsageProfile = FeatureUsageProfile::of(...$observedEvents);

assert($purchaseJourney instanceof PurchaseJourney);
assert($engagementProfile instanceof EngagementProfile);
assert($featureUsageProfile instanceof FeatureUsageProfile);
assert($purchaseJourney->orderPolicy() === CompositeOrder::Sensitive);
assert($purchaseJourney->duplicatesPolicy() === CompositeDuplicates::Preserve);
assert($engagementProfile->orderPolicy() === CompositeOrder::Insensitive);
assert($engagementProfile->duplicatesPolicy() === CompositeDuplicates::Preserve);
assert($featureUsageProfile->orderPolicy() === CompositeOrder::Insensitive);
assert($featureUsageProfile->duplicatesPolicy() === CompositeDuplicates::Remove);

assert($purchaseJourney->journeyType() === JourneyType::ReturnToProductBeforePurchase);
assert($purchaseJourney->equalsExactly($engagementProfile));
assert(!$purchaseJourney->equals($engagementProfile));
assert($engagementProfile->eventCount(Browsing::Product) === 2);
assert($featureUsageProfile->eventCount(Browsing::Product) === 1);
assert($featureUsageProfile->unwrap() === [Browsing::Product, Browsing::Review, Shopping::Purchase]);
assert(!$engagementProfile->equalsIgnoringOrder($featureUsageProfile));

$anotherTrace = [Browsing::Product, Browsing::Product, Browsing::Review, Shopping::Purchase];

$anotherJourney    = PurchaseJourney::of(...$anotherTrace);
$anotherEngagement = $engagement->of(...$anotherTrace);

assert($anotherJourney->journeyType() === JourneyType::Unclassified);
assert(!$purchaseJourney->equals($anotherJourney));
assert($engagementProfile->equals($anotherEngagement));
assert(!$engagementProfile->equalsExactly($anotherEngagement));
assert($featureUsageProfile->equals($featureUsage->of(...$anotherTrace)));

$shorterTrace = [Browsing::Product, Browsing::Review, Shopping::Purchase];

assert(PurchaseJourney::of(...$shorterTrace)->journeyType() === JourneyType::PurchaseAfterReview);
assert(!$engagementProfile->equals($engagement->of(...$shorterTrace)));
assert($featureUsageProfile->equals($featureUsage->of(...$shorterTrace)));
// Structural equality is not domain type identity.
assert($engagement->of(...$shorterTrace)->equals($featureUsage->of(...$shorterTrace)));
assert($engagementProfile->hasAll(Browsing::Product, Browsing::Product, Shopping::Purchase));
assert(!$featureUsageProfile->hasAll(Browsing::Product, Browsing::Product));

assert(PurchaseJourney::of(
    Browsing::Search, Browsing::Product, Shopping::Purchase,
)->journeyType() === JourneyType::DirectPurchase);

assert(PurchaseJourney::of(
    Browsing::Product, Shopping::Cart, Browsing::Product,
)->journeyType() === JourneyType::ReturnedToBrowsing);

assert(PurchaseJourney::of(
    Browsing::Product, Browsing::Review, Shopping::Checkout, Shopping::Purchase,
)->journeyType() === JourneyType::Unclassified);

// No observed events is a valid empty observation.
assert(PurchaseJourney::of()->journeyType() === JourneyType::Unclassified);
assert($engagement->of()->isEmpty());
assert($featureUsage->of()->eventCount(Shopping::Purchase) === 0);

// A profile has no temporal classification API, even though input order is retained.
assert(!method_exists($engagementProfile, 'journeyType'));
assert(!method_exists($featureUsageProfile, 'journeyType'));

// Ordered classifications preserve all supplied occurrences, including repeated events.
$repeatedInput = [Browsing::Search, Browsing::Product, Browsing::Search, Shopping::Purchase];
$distinctInput = [Browsing::Search, Browsing::Product, Shopping::Purchase];

assert(PurchaseJourney::of(...$repeatedInput)->journeyType() === JourneyType::Unclassified);

// Validate the supported policy pairs across the concrete subtypes.
foreach ([
    [PurchaseJourney::class, CompositeOrder::Sensitive, CompositeDuplicates::Preserve],
    [PurchaseJourney::class, CompositeOrder::Sensitive, CompositeDuplicates::Reject],
    [EngagementProfile::class, CompositeOrder::Insensitive, CompositeDuplicates::Preserve],
    [EngagementProfile::class, CompositeOrder::Insensitive, CompositeDuplicates::Reject],
    [FeatureUsageProfile::class, CompositeOrder::Insensitive, CompositeDuplicates::Remove],
    [FeatureUsageProfile::class, CompositeOrder::Insensitive, CompositeDuplicates::Reject],
] as [$type, $order, $duplicates]) {
    $factory = $type::as($order, $duplicates);
    $value   = $factory->of(...$distinctInput);

    assert($value instanceof $type);
    assert($value->orderPolicy() === $order);
    assert($value->duplicatesPolicy() === $duplicates);
    assert($value->unwrap() === $distinctInput);
    assert($value->eventCount(Browsing::Search) === 1);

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
        assert($repeatedValue->eventCount(Browsing::Search) === (
            $duplicates === CompositeDuplicates::Remove ? 1 : 2
        ));

        if ($repeatedValue instanceof PurchaseJourney) {
            assert($repeatedValue->journeyType() === JourneyType::Unclassified);
        }
    }

    if ($value instanceof PurchaseJourney) {
        assert($value->journeyType() === JourneyType::DirectPurchase);
    }
}

// Incompatible policies are rejected at of(), even for empty or distinct input.
foreach ([
    PurchaseJourney::as(CompositeOrder::Insensitive),
    PurchaseJourney::as(duplicates: CompositeDuplicates::Remove),
    EngagementProfile::as(CompositeOrder::Sensitive),
    EngagementProfile::as(duplicates: CompositeDuplicates::Remove),
    FeatureUsageProfile::as(CompositeOrder::Sensitive),
    FeatureUsageProfile::as(duplicates: CompositeDuplicates::Preserve),
] as $factory) {
    foreach ([$repeatedInput, $distinctInput, []] as $input) {
        try {
            $factory->of(...$input);
            throw new LogicException('Expected incompatible policy rejection');
        } catch (InvalidArgumentException) {
            // A policy must agree with the subtype's observation contract.
        }
    }
}

try {
    PurchaseJourney::of(JourneyType::DirectPurchase);
    throw new LogicException('Expected unsupported event rejection');
} catch (InvalidArgumentException) {
    // A classification is not an observed event.
}
