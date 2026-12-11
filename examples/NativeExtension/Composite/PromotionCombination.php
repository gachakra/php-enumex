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

enum Discount {
    case Member;
    case Seasonal;
    case Student;
}

enum Coupon {
    case Welcome;
    case Referral;
    case Birthday;
}

enum PromotionViolation {
    case ConflictingDiscounts;
    case ConflictingCoupons;
    case RepeatedDiscount;
    case RepeatedCoupon;
}

// A candidate combination of promotion types, not redemption events.
// Fictional campaign rules; retain invalid registrations for diagnosis.
final readonly class PromotionCombination extends EnumComposite {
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
            throw new InvalidArgumentException('PromotionCombination requires Insensitive + Preserve');
        }

        foreach ($cases as $case) {
            if (!$case instanceof Discount && !$case instanceof Coupon) {
                throw new InvalidArgumentException('Unsupported promotion');
            }
        }

        return new self(CompositeOrder::Insensitive, CompositeDuplicates::Preserve, ...$cases);
    }

    /** @return list<PromotionViolation> */
    public function violations(): array {
        $violations = [];

        if ($this->hasAll(Discount::Member, Discount::Student)) {
            $violations[] = PromotionViolation::ConflictingDiscounts;
        }

        if ($this->hasAll(Coupon::Welcome, Coupon::Referral)) {
            $violations[] = PromotionViolation::ConflictingCoupons;
        }

        foreach (Discount::cases() as $discount) {
            if ($this->hasAll($discount, $discount)) {
                $violations[] = PromotionViolation::RepeatedDiscount;
                break;
            }
        }

        foreach (Coupon::cases() as $coupon) {
            if ($this->hasAll($coupon, $coupon)) {
                $violations[] = PromotionViolation::RepeatedCoupon;
                break;
            }
        }

        return $violations;
    }

    // Checks promotion-type compatibility, not customer eligibility or redemption.
    public function isCompatible(): bool {
        return $this->violations() === [];
    }
}

$campaign = PromotionCombination::as(
    CompositeOrder::Insensitive,
    CompositeDuplicates::Preserve,
);

$memberOffer = PromotionCombination::of(Discount::Member, Discount::Seasonal, Coupon::Birthday);
$reordered   = $campaign->of(Coupon::Birthday, Discount::Seasonal, Discount::Member);

assert($memberOffer->isCompatible());
assert($reordered->isCompatible());
assert($memberOffer->equals($reordered));
assert(!$memberOffer->equalsExactly($reordered));

$studentOffer = $campaign->of(Discount::Student, Coupon::Welcome);

assert($studentOffer->isCompatible());
assert(!$studentOffer->equals($memberOffer));
assert($memberOffer->hasAll(Discount::Seasonal, Coupon::Birthday));

$conflictingDiscounts = $campaign->of(Discount::Member, Discount::Student);
$conflictingCoupons   = $campaign->of(Coupon::Welcome, Coupon::Referral);
$repeatedDiscount     = $campaign->of(Discount::Seasonal, Discount::Seasonal);
$repeatedCoupon       = $campaign->of(Coupon::Birthday, Coupon::Birthday);

assert($conflictingDiscounts->violations() === [PromotionViolation::ConflictingDiscounts]);
assert($conflictingCoupons->violations() === [PromotionViolation::ConflictingCoupons]);
assert($repeatedDiscount->violations() === [PromotionViolation::RepeatedDiscount]);
assert($repeatedCoupon->violations() === [PromotionViolation::RepeatedCoupon]);
assert(!$repeatedCoupon->isCompatible());

$submittedPromotions = [
    Discount::Member, Coupon::Welcome, Discount::Student, Coupon::Referral,
    Discount::Member, Coupon::Welcome, Coupon::Welcome,
];

$submitted = $campaign->of(...$submittedPromotions);

assert(!$submitted->isCompatible());
assert($submitted->violations() === [
    PromotionViolation::ConflictingDiscounts,
    PromotionViolation::ConflictingCoupons,
    PromotionViolation::RepeatedDiscount,
    PromotionViolation::RepeatedCoupon,
]);

assert($submitted->unwrap() === $submittedPromotions);
assert($submitted->hasAll(Coupon::Welcome, Coupon::Welcome, Coupon::Welcome));
assert(!$submitted->hasAll(Coupon::Welcome, Coupon::Welcome, Coupon::Welcome, Coupon::Welcome));

$reorderedSubmission = $campaign->of(...array_reverse($submittedPromotions));

assert($submitted->equals($reorderedSubmission));
assert($submitted->violations() === $reorderedSubmission->violations());

// No promotion is also a valid candidate under these compatibility rules.
assert(PromotionCombination::of()->isCompatible());
assert(PromotionCombination::of()->isEmpty());
assert(PromotionCombination::of(Coupon::Referral)->isCompatible());

foreach ([CompositeDuplicates::Remove, CompositeDuplicates::Reject] as $duplicates) {
    try {
        PromotionCombination::as(duplicates: $duplicates)->of(Coupon::Birthday);
        throw new LogicException('Expected incompatible duplicate policy rejection');
    } catch (InvalidArgumentException) {
        // The candidate must be able to retain invalid repeated registrations.
    }
}

try {
    PromotionCombination::as(CompositeOrder::Sensitive)->of(Discount::Member);
    throw new LogicException('Expected incompatible order policy rejection');
} catch (InvalidArgumentException) {
    // These compatibility rules do not depend on registration order.
}

try {
    PromotionCombination::of(PromotionViolation::RepeatedCoupon);
    throw new LogicException('Expected unsupported promotion rejection');
} catch (InvalidArgumentException) {
    // A diagnostic is not a promotion.
}
