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

// A campaign may reward a sequence or a collection of stamps.
// The shared vocabulary and runtime rule matching belong to the base type.
abstract readonly class RewardCombination extends EnumComposite {
    use InheritedCompositeFactories;

    // All subclasses share this input vocabulary and constructor contract.
    final protected function __construct(
        CompositeOrder      $order,
        CompositeDuplicates $duplicates,
        UnitEnum         ...$cases,
    ) {
        if ($cases === []) {
            throw new InvalidArgumentException('A combination requires at least one stamp');
        }

        foreach ($cases as $case) {
            if (!$case instanceof FruitStamp && !$case instanceof SpecialStamp) {
                throw new InvalidArgumentException('Unsupported stamp');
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

    abstract public function reward(): Reward;

    // Runtime-defined campaign rules share the comparison policy, not a reward table.
    // The first equal pattern wins.
    public function rewardFrom(RewardRule ...$rules): Reward {
        foreach ($rules as $rule) {
            if ($this->orderPolicy() !== $rule->pattern->orderPolicy()) {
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

final readonly class SequenceRewardCombination extends RewardCombination {

    /** @param list<UnitEnum> $cases */
    protected static function createComposite(
        CompositeOrder      $order,
        CompositeDuplicates $duplicates,
        array               $cases,
    ): static {
        if ($order !== CompositeOrder::Sensitive) {
            throw new InvalidArgumentException('A sequence reward requires order sensitivity');
        }

        return parent::createComposite($order, $duplicates, $cases);
    }

    public function reward(): Reward {
        return match ($this->unwrap()) {
            [SpecialStamp::Crown, SpecialStamp::Crown, SpecialStamp::Crown] => Reward::GrandPrize,
            [FruitStamp::Apple, SpecialStamp::Star, FruitStamp::Apple]     => Reward::SpecialPrize,
            [FruitStamp::Apple, FruitStamp::Apple, FruitStamp::Apple]      => Reward::FirstPrize,
            [FruitStamp::Apple, SpecialStamp::Star]                       => Reward::Coupon,
            [FruitStamp::Orange, FruitStamp::Banana]                      => Reward::Coupon,
            default                                                      => Reward::None,
        };
    }
}

final readonly class CollectionRewardCombination extends RewardCombination {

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
        if ($order !== CompositeOrder::Insensitive) {
            throw new InvalidArgumentException('A collection reward requires order insensitivity');
        }

        return parent::createComposite($order, $duplicates, $cases);
    }

    public function reward(): Reward {
        return match (true) {
            $this->equals(self::of(
                SpecialStamp::Crown, SpecialStamp::Crown, SpecialStamp::Crown,
            )) => Reward::GrandPrize,

            $this->equals(self::of(
                FruitStamp::Apple, SpecialStamp::Star, FruitStamp::Apple,
            )) => Reward::SpecialPrize,

            $this->equals(self::of(
                FruitStamp::Apple, FruitStamp::Apple, FruitStamp::Apple,
            )) => Reward::FirstPrize,

            $this->equals(self::of(
                FruitStamp::Apple, SpecialStamp::Star,
            )),
            $this->equals(self::of(
                FruitStamp::Orange, FruitStamp::Banana,
            )) => Reward::Coupon,

            default => Reward::None,
        };
    }
}

final readonly class RewardRule {

    public function __construct(
        public RewardCombination $pattern,
        public Reward            $reward,
    ) {}
}

$collectedStamps = [FruitStamp::Apple, SpecialStamp::Star, FruitStamp::Apple];

$sequenceCampaign = SequenceRewardCombination::of(...$collectedStamps);

$collectionCampaign = CollectionRewardCombination::of(...$collectedStamps);

// Same collection reward rules, but only distinct stamp types contribute.
$varietyCampaign = CollectionRewardCombination::as(duplicates: CompositeDuplicates::Remove)->of(...$collectedStamps);

assert($sequenceCampaign instanceof SequenceRewardCombination);
assert($collectionCampaign instanceof CollectionRewardCombination);
assert($varietyCampaign instanceof CollectionRewardCombination);
assert($sequenceCampaign->orderPolicy() === CompositeOrder::Sensitive);
assert($collectionCampaign->orderPolicy() === CompositeOrder::Insensitive);
assert($collectionCampaign->duplicatesPolicy() === CompositeDuplicates::Preserve);
assert($varietyCampaign->duplicatesPolicy() === CompositeDuplicates::Remove);

assert($sequenceCampaign->reward() === Reward::SpecialPrize);
assert($collectionCampaign->reward() === Reward::SpecialPrize);
assert($varietyCampaign->reward() === Reward::Coupon);
assert(SequenceRewardCombination::as(duplicates: CompositeDuplicates::Remove)
    ->of(...$collectedStamps)->reward() === Reward::Coupon);
assert($varietyCampaign->unwrap() === [FruitStamp::Apple, SpecialStamp::Star]);
assert(!$sequenceCampaign->equals($collectionCampaign));
assert($sequenceCampaign->equalsExactly($collectionCampaign));
assert(!$collectionCampaign->equalsIgnoringOrder($varietyCampaign));

$grandPrize = SequenceRewardCombination::of(SpecialStamp::Crown, SpecialStamp::Crown, SpecialStamp::Crown);
$firstPrize = SequenceRewardCombination::of(FruitStamp::Apple, FruitStamp::Apple, FruitStamp::Apple);

assert($grandPrize->reward() === Reward::GrandPrize);
assert($firstPrize->reward() === Reward::FirstPrize);
assert(CollectionRewardCombination::of(...$grandPrize->unwrap())->reward() === Reward::GrandPrize);
assert(CollectionRewardCombination::of(...$firstPrize->unwrap())->reward() === Reward::FirstPrize);

$reorderedStamps = [SpecialStamp::Star, FruitStamp::Apple, FruitStamp::Apple];

$reorderedSequence = SequenceRewardCombination::of(...$reorderedStamps);
$reorderedCollection = CollectionRewardCombination::of(...$reorderedStamps);

assert($reorderedSequence->reward() === Reward::None);
assert($reorderedCollection->reward() === Reward::SpecialPrize);
assert($collectionCampaign->equals($reorderedCollection));
assert(!$collectionCampaign->equalsExactly($reorderedCollection));

$extraStamp = SequenceRewardCombination::of(...[...$collectedStamps, SpecialStamp::Star]);

assert($extraStamp->reward() === Reward::None);
assert($extraStamp->hasAll(...$collectedStamps));

$registeredTypes = CollectionRewardCombination::as(duplicates: CompositeDuplicates::Reject);

assert($registeredTypes->of(SpecialStamp::Star, FruitStamp::Apple)->equals($varietyCampaign));

try {
    $registeredTypes->of(...$collectedStamps);
    throw new LogicException('Expected repeated stamp rejection');
} catch (InvalidArgumentException) {
    // This campaign requires distinct registrations rather than normalization.
}

// Simulate campaign definitions loaded at runtime, not generated PHP code.
$patternFactory = CollectionRewardCombination::as();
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
    SequenceRewardCombination::of(Reward::Coupon);
    throw new LogicException('Expected unsupported stamp rejection');
} catch (InvalidArgumentException) {
    // A reward is an outcome, not an input stamp.
}

try {
    SequenceRewardCombination::of();
    throw new LogicException('Expected empty combination rejection');
} catch (InvalidArgumentException) {
    // No empty campaign patterns.
}

// Explicit incompatible order policies are rejected when the value is built.
foreach ([
    SequenceRewardCombination::as(CompositeOrder::Insensitive),
    CollectionRewardCombination::as(CompositeOrder::Sensitive),
] as $factory) {
    try {
        $factory->of(...$collectedStamps);
        throw new LogicException('Expected incompatible order policy rejection');
    } catch (InvalidArgumentException) {
        // The reward subtype determines the comparison context.
    }
}
