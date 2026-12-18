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

enum Attack {
    case Punch;
    case Kick;
    case Slash;
}

enum Skill {
    case Dash;
    case Jump;
    case Guard;
}

enum ComboResult {
    case Activated;
    case WrongSequence;
    case WrongActions;
}

// Custom combat game combos share one fictional scoring model.
// Ordered moves earn execution bonuses; unordered moves earn combination bonuses.
final readonly class CombatCombo extends EnumComposite {
    use InheritedCompositeFactories;

    /** @param list<UnitEnum> $cases */
    protected static function createComposite(
        CompositeOrder      $order,
        CompositeDuplicates $duplicates,
        array               $cases,
    ): static {
        if ($cases === []) {
            throw new InvalidArgumentException('A CombatCombo requires at least one case');
        }

        foreach ($cases as $case) {
            if (!$case instanceof Attack && !$case instanceof Skill) {
                throw new InvalidArgumentException('Unsupported CombatCombo case');
            }
        }

        return new self(
            $order,
            $duplicates,
            ...$cases,
        );
    }

    public function power(): int {
        $power = 0;

        foreach ($this as $action) {
            $power += match ($action) {
                Attack::Punch =>   400,
                Attack::Kick  =>   850,
                Attack::Slash => 1_250,
                Skill::Dash   =>   100,
                Skill::Jump   =>   150,
                Skill::Guard  =>     0,
                default       => throw new LogicException('Unexpected action'),
            };
        }

        return $power;
    }

    public function bonus(): int {
        return match ($this->orderPolicy()) {
            CompositeOrder::Sensitive   => $this->sequenceBonus(),
            CompositeOrder::Insensitive => $this->combinationBonus(),
        };
    }

    private function sequenceBonus(): int {
        return match ($this->unwrap()) {
            [Attack::Punch, Attack::Kick]                             =>   350,
            [Attack::Kick, Attack::Punch]                             =>   720,
            [Skill::Dash, Attack::Punch, Attack::Punch]               => 1_850,
            [Attack::Punch, Attack::Punch, Attack::Kick]              => 4_200,
            [Attack::Punch, Skill::Dash, Attack::Kick, Attack::Punch] => 8_650,
            default                                                   =>     0,
        };
    }

    private function combinationBonus(): int {
        return match (true) {
            $this->equalsIgnoringOrder(EnumComposite::of(
                Attack::Punch, Skill::Dash, Attack::Kick, Attack::Punch,
            )) => 2_750,

            $this->equalsIgnoringOrder(EnumComposite::of(
                Attack::Punch, Skill::Dash, Attack::Kick,
            )) => 950,

            default => 0,
        };
    }

    public function evaluate(UnitEnum ...$actions): ComboResult {
        $actual = EnumComposite::as($this->orderPolicy())->of(...$actions);

        return match (true) {
            $this->equals($actual)              => ComboResult::Activated,
            $this->equalsIgnoringOrder($actual) => ComboResult::WrongSequence,
            default                             => ComboResult::WrongActions,
        };
    }

    public function damageFor(UnitEnum ...$actions): int {
        return match ($this->evaluate(...$actions)) {
            ComboResult::Activated => $this->power() + $this->bonus(),
            default                => 0,
        };
    }
}

$actions = [Attack::Punch, Skill::Dash, Attack::Kick, Attack::Punch];

$dashFinisher = CombatCombo::as(
    CompositeOrder::Sensitive,
    CompositeDuplicates::Preserve,
)->of(...$actions);

$freestyleCombo = CombatCombo::as(
    CompositeOrder::Insensitive,
    CompositeDuplicates::Preserve,
)->of(...$actions);

$varietyCombo = CombatCombo::as(
    CompositeOrder::Insensitive,
    CompositeDuplicates::Remove,
)->of(...$actions);

assert(CombatCombo::of(...$actions)->equals($dashFinisher));
assert($dashFinisher->power() === 1_750);
assert($freestyleCombo->power() === 1_750);
assert($varietyCombo->power() === 1_350);
assert($dashFinisher->bonus() === 8_650);
assert($freestyleCombo->bonus() === 2_750);
assert($varietyCombo->bonus() === 950);
assert($dashFinisher->damageFor(...$actions) === 10_400);
assert($freestyleCombo->damageFor(...$actions) === 4_500);
assert($varietyCombo->damageFor(...$actions) === 0);
assert($varietyCombo->damageFor(Attack::Kick, Skill::Dash, Attack::Punch) === 2_300);

$reordered = [Attack::Punch, Attack::Punch, Attack::Kick, Skill::Dash];

assert($dashFinisher->evaluate(...$reordered) === ComboResult::WrongSequence);
assert($freestyleCombo->evaluate(...$reordered) === ComboResult::Activated);
assert($varietyCombo->evaluate(...$reordered) === ComboResult::WrongActions);
assert($dashFinisher->damageFor(...$reordered) === 0);
assert($freestyleCombo->damageFor(...$reordered) === 4_500);

assert(!$dashFinisher->equals($freestyleCombo));
assert($dashFinisher->equalsExactly($freestyleCombo));
assert(!$freestyleCombo->equalsIgnoringOrder($varietyCombo));
assert(!$freestyleCombo->equalsExactly(CombatCombo::as(CompositeOrder::Insensitive)->of(...$reordered)));

$customCombo = CombatCombo::of(Skill::Jump, Attack::Slash, Skill::Guard);

assert($customCombo->bonus() === 0);
assert($customCombo->damageFor(...$customCombo->unwrap()) === 1_400);
assert(CombatCombo::of(Attack::Punch, Attack::Kick)->bonus() === 350);
assert(CombatCombo::of(Attack::Kick, Attack::Punch)->bonus() === 720);
assert(CombatCombo::of(Skill::Dash, Attack::Punch, Attack::Punch)->bonus() === 1_850);
assert(CombatCombo::of(Attack::Punch, Attack::Punch, Attack::Kick)->bonus() === 4_200);
assert($customCombo->evaluate(ComboResult::Activated) === ComboResult::WrongActions);

try {
    CombatCombo::of(ComboResult::Activated);
    throw new LogicException('Expected unsupported case rejection');
} catch (InvalidArgumentException) {
    // The domain vocabulary is narrower than UnitEnum.
}

try {
    CombatCombo::of();
    throw new LogicException('Expected empty definition rejection');
} catch (InvalidArgumentException) {
    // This domain requires a nonempty definition.
}

try {
    CombatCombo::as(duplicates: CompositeDuplicates::Reject)->of(Attack::Punch, Attack::Punch);
    throw new LogicException('Expected duplicate rejection');
} catch (InvalidArgumentException) {
    // Reject is a construction constraint, not a normalization step.
}
