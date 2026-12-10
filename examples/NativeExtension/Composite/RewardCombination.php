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

enum FruitStamp {
    case Apple;
    case Orange;
    case Banana;
}

enum SpecialStamp {
    case Star;
    case Crown;
}

enum Reward {
    case None;
    case Coupon;
    case FirstPrize;
    case SpecialPrize;
    case GrandPrize;
}

// A campaign may reward a sequence, a multiset, or distinct collected types.
// The same class represents both collected stamps and the patterns to match.
final readonly class RewardCombination extends EnumComposite {
    use InheritedCompositeFactories;

    /** @param list<UnitEnum> $cases */
    protected static function createComposite(
        ?CompositeOrder      $order,
        ?CompositeDuplicates $duplicates,
        array                $cases,
    ): static {
        if ($cases === []) {
            throw new InvalidArgumentException('A combination requires at least one stamp');
        }

        foreach ($cases as $case) {
            if (!$case instanceof FruitStamp && !$case instanceof SpecialStamp) {
                throw new InvalidArgumentException('Unsupported stamp');
            }
        }

        return new self(
            $order      ?? CompositeOrder::Sensitive,
            $duplicates ?? CompositeDuplicates::Preserve,
            ...$cases,
        );
    }

    public function reward(): Reward {
        return match ($this->order()) {
            CompositeOrder::Sensitive   => $this->sequenceReward(),
            CompositeOrder::Insensitive => $this->collectionReward(),
        };
    }

    private function sequenceReward(): Reward {
        return match ($this->unwrap()) {
            [SpecialStamp::Crown, SpecialStamp::Crown, SpecialStamp::Crown] => Reward::GrandPrize,
            [FruitStamp::Apple, SpecialStamp::Star, FruitStamp::Apple]     => Reward::SpecialPrize,
            [FruitStamp::Apple, FruitStamp::Apple, FruitStamp::Apple]      => Reward::FirstPrize,
            [FruitStamp::Apple, SpecialStamp::Star]                       => Reward::Coupon,
            [FruitStamp::Orange, FruitStamp::Banana]                      => Reward::Coupon,
            default                                                      => Reward::None,
        };
    }

    private function collectionReward(): Reward {
        return match (true) {
            $this->equalsIgnoringOrder(EnumComposite::of(
                SpecialStamp::Crown, SpecialStamp::Crown, SpecialStamp::Crown,
            )) => Reward::GrandPrize,

            $this->equalsIgnoringOrder(EnumComposite::of(
                FruitStamp::Apple, SpecialStamp::Star, FruitStamp::Apple,
            )) => Reward::SpecialPrize,

            $this->equalsIgnoringOrder(EnumComposite::of(
                FruitStamp::Apple, FruitStamp::Apple, FruitStamp::Apple,
            )) => Reward::FirstPrize,

            $this->equalsIgnoringOrder(EnumComposite::of(
                FruitStamp::Apple, SpecialStamp::Star,
            )),
            $this->equalsIgnoringOrder(EnumComposite::of(
                FruitStamp::Orange, FruitStamp::Banana,
            )) => Reward::Coupon,

            default => Reward::None,
        };
    }

    // Runtime-defined campaign rules. The first equal pattern wins.
    public function rewardFrom(RewardRule ...$rules): Reward {
        foreach ($rules as $rule) {
            if ($this->order() !== $rule->pattern->order()) {
                throw new InvalidArgumentException('A reward rule requires the same order policy');
            }
        }

        foreach ($rules as $rule) {
            if ($this->equals($rule->pattern)) {
                return $rule->reward;
            }
        }

        return Reward::None;
    }
}

final readonly class RewardRule {

    public function __construct(
        public RewardCombination $pattern,
        public Reward            $reward,
    ) {}
}

$collectedStamps = [FruitStamp::Apple, SpecialStamp::Star, FruitStamp::Apple];

$sequenceCampaign = RewardCombination::of(...$collectedStamps);

$collectionCampaign = RewardCombination::as(
    CompositeOrder::Insensitive,
    CompositeDuplicates::Preserve,
)->of(...$collectedStamps);

$varietyCampaign = RewardCombination::as(
    CompositeOrder::Insensitive,
    CompositeDuplicates::Remove,
)->of(...$collectedStamps);

assert($sequenceCampaign->reward() === Reward::SpecialPrize);
assert($collectionCampaign->reward() === Reward::SpecialPrize);
assert($varietyCampaign->reward() === Reward::Coupon);
assert($varietyCampaign->unwrap() === [FruitStamp::Apple, SpecialStamp::Star]);
assert(!$sequenceCampaign->equals($collectionCampaign));
assert($sequenceCampaign->equalsExactly($collectionCampaign));
assert(!$collectionCampaign->equalsIgnoringOrder($varietyCampaign));

$grandPrize = RewardCombination::of(SpecialStamp::Crown, SpecialStamp::Crown, SpecialStamp::Crown);
$firstPrize = RewardCombination::of(FruitStamp::Apple, FruitStamp::Apple, FruitStamp::Apple);

assert($grandPrize->reward() === Reward::GrandPrize);
assert($firstPrize->reward() === Reward::FirstPrize);
assert(RewardCombination::as(CompositeOrder::Insensitive)->of(...$grandPrize->unwrap())->reward() === Reward::GrandPrize);
assert(RewardCombination::as(CompositeOrder::Insensitive)->of(...$firstPrize->unwrap())->reward() === Reward::FirstPrize);

$reorderedStamps = [SpecialStamp::Star, FruitStamp::Apple, FruitStamp::Apple];

$reorderedSequence = RewardCombination::of(...$reorderedStamps);
$reorderedCollection = RewardCombination::as(CompositeOrder::Insensitive)->of(...$reorderedStamps);

assert($reorderedSequence->reward() === Reward::None);
assert($reorderedCollection->reward() === Reward::SpecialPrize);
assert($collectionCampaign->equals($reorderedCollection));
assert(!$collectionCampaign->equalsExactly($reorderedCollection));

$extraStamp = RewardCombination::of(...[...$collectedStamps, SpecialStamp::Star]);

assert($extraStamp->reward() === Reward::None);
assert($extraStamp->hasAll(...$collectedStamps));

$registeredTypes = RewardCombination::as(
    CompositeOrder::Insensitive,
    CompositeDuplicates::Reject,
);

assert($registeredTypes->of(SpecialStamp::Star, FruitStamp::Apple)->equals($varietyCampaign));

try {
    $registeredTypes->of(...$collectedStamps);
    throw new LogicException('Expected repeated stamp rejection');
} catch (InvalidArgumentException) {
    // This campaign requires distinct registrations rather than normalization.
}

// Simulate campaign definitions loaded at runtime, not generated PHP code.
$patternFactory = RewardCombination::as(CompositeOrder::Insensitive);
$specialPattern = $patternFactory->of(...$reorderedStamps);
$couponPattern  = $patternFactory->of(FruitStamp::Orange, FruitStamp::Banana);

// A fixed number of match arms can use dynamically assembled values.
$reward = match (true) {
    $collectionCampaign->equals($specialPattern) => Reward::GrandPrize,
    $collectionCampaign->equals($couponPattern)  => Reward::Coupon,
    default                                      => Reward::None,
};

assert($reward === Reward::GrandPrize);

// A variable number of rules is data; explicit rule order determines priority.
$rules = [
    new RewardRule($specialPattern, Reward::GrandPrize),
    new RewardRule($couponPattern, Reward::Coupon),
];

assert($collectionCampaign->rewardFrom(...$rules) === Reward::GrandPrize);
assert($reorderedCollection->rewardFrom(...$rules) === Reward::GrandPrize);
assert($varietyCampaign->rewardFrom(...$rules) === Reward::None);
assert($couponPattern->rewardFrom(...$rules) === Reward::Coupon);
assert($collectionCampaign->rewardFrom() === Reward::None);

$rules[] = new RewardRule($collectionCampaign, Reward::FirstPrize);

assert($collectionCampaign->rewardFrom(...$rules) === Reward::GrandPrize);
assert($collectionCampaign->rewardFrom(...array_reverse($rules)) === Reward::FirstPrize);

try {
    $collectionCampaign->rewardFrom(...[...$rules, new RewardRule($sequenceCampaign, Reward::Coupon)]);
    throw new LogicException('Expected incompatible rule policy rejection');
} catch (InvalidArgumentException) {
    // Even an incompatible rule after a matching rule must be reported.
}

try {
    RewardCombination::of(Reward::Coupon);
    throw new LogicException('Expected unsupported stamp rejection');
} catch (InvalidArgumentException) {
    // A reward is an outcome, not an input stamp.
}

try {
    RewardCombination::of();
    throw new LogicException('Expected empty combination rejection');
} catch (InvalidArgumentException) {
    // No empty campaign patterns.
}
