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
final readonly class CustomerBehavior extends EnumComposite {
    use InheritedCompositeFactories;

    /** @param list<UnitEnum> $cases */
    protected static function createComposite(
        ?CompositeOrder      $order,
        ?CompositeDuplicates $duplicates,
        array                $cases,
    ): static {
        foreach ($cases as $case) {
            if (!$case instanceof Browsing && !$case instanceof Shopping) {
                throw new InvalidArgumentException('Unsupported case for CustomerBehavior');
            }
        }

        return new self(
            $order      ?? CompositeOrder::Sensitive,
            $duplicates ?? CompositeDuplicates::Preserve,
            ...$cases,
        );
    }

    // Classifies the retained sequence; the labels describe observations, not causes.
    public function journeyType(): JourneyType {
        if ($this->order() !== CompositeOrder::Sensitive) {
            throw new LogicException('Journey classification requires an ordered trace');
        }

        return match ($this->unwrap()) {
            [Browsing::Search, Browsing::Product, Shopping::Purchase]                    => JourneyType::DirectPurchase,
            [Browsing::Product, Browsing::Review, Shopping::Purchase]                    => JourneyType::PurchaseAfterReview,
            [Browsing::Product, Browsing::Review, Browsing::Product, Shopping::Purchase] => JourneyType::ReturnToProductBeforePurchase,
            [Browsing::Product, Shopping::Cart, Browsing::Product]                       => JourneyType::ReturnedToBrowsing,
            default                                                                      => JourneyType::Unclassified,
        };
    }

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

$observedEvents = [Browsing::Product, Browsing::Review, Browsing::Product, Shopping::Purchase];

$purchaseJourney = CustomerBehavior::of(...$observedEvents);

$engagement = CustomerBehavior::as(
    CompositeOrder::Insensitive,
    CompositeDuplicates::Preserve,
);

$featureUsage = CustomerBehavior::as(
    CompositeOrder::Insensitive,
    CompositeDuplicates::Remove,
);

$engagementProfile   = $engagement->of(...$observedEvents);
$featureUsageProfile = $featureUsage->of(...$observedEvents);

assert($purchaseJourney->journeyType() === JourneyType::ReturnToProductBeforePurchase);
assert($purchaseJourney->equalsExactly($engagementProfile));
assert(!$purchaseJourney->equals($engagementProfile));
assert($engagementProfile->eventCount(Browsing::Product) === 2);
assert($featureUsageProfile->eventCount(Browsing::Product) === 1);
assert($featureUsageProfile->unwrap() === [Browsing::Product, Browsing::Review, Shopping::Purchase]);
assert(!$engagementProfile->equalsIgnoringOrder($featureUsageProfile));

$anotherTrace = [Browsing::Product, Browsing::Product, Browsing::Review, Shopping::Purchase];

$anotherJourney    = CustomerBehavior::of(...$anotherTrace);
$anotherEngagement = $engagement->of(...$anotherTrace);

assert($anotherJourney->journeyType() === JourneyType::Unclassified);
assert(!$purchaseJourney->equals($anotherJourney));
assert($engagementProfile->equals($anotherEngagement));
assert(!$engagementProfile->equalsExactly($anotherEngagement));
assert($featureUsageProfile->equals($featureUsage->of(...$anotherTrace)));

$shorterTrace = [Browsing::Product, Browsing::Review, Shopping::Purchase];

assert(CustomerBehavior::of(...$shorterTrace)->journeyType() === JourneyType::PurchaseAfterReview);
assert(!$engagementProfile->equals($engagement->of(...$shorterTrace)));
assert($featureUsageProfile->equals($featureUsage->of(...$shorterTrace)));
assert($engagementProfile->hasAll(Browsing::Product, Browsing::Product, Shopping::Purchase));
assert(!$featureUsageProfile->hasAll(Browsing::Product, Browsing::Product));

assert(CustomerBehavior::of(
    Browsing::Search, Browsing::Product, Shopping::Purchase,
)->journeyType() === JourneyType::DirectPurchase);

assert(CustomerBehavior::of(
    Browsing::Product, Shopping::Cart, Browsing::Product,
)->journeyType() === JourneyType::ReturnedToBrowsing);

assert(CustomerBehavior::of(
    Browsing::Product, Browsing::Review, Shopping::Checkout, Shopping::Purchase,
)->journeyType() === JourneyType::Unclassified);

// No observed events is a valid empty observation.
assert(CustomerBehavior::of()->journeyType() === JourneyType::Unclassified);
assert($engagement->of()->isEmpty());
assert($featureUsage->of()->eventCount(Shopping::Purchase) === 0);

// A profile is not an ordered journey even though input order is retained.
foreach ([$engagementProfile, $featureUsageProfile] as $profile) {
    try {
        $profile->journeyType();
        throw new InvalidArgumentException('Expected ordered trace requirement');
    } catch (LogicException $exception) {
        assert($exception->getMessage() === 'Journey classification requires an ordered trace');
    }
}

try {
    CustomerBehavior::of(JourneyType::DirectPurchase);
    throw new LogicException('Expected unsupported event rejection');
} catch (InvalidArgumentException) {
    // A classification is not an observed event.
}
