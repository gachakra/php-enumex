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

enum Weapon {
    case Sword;
    case Dagger;
    case Bow;

    public function hands(): int {
        return match ($this) {
            self::Sword, self::Dagger => 1,
            self::Bow                 => 2,
        };
    }

    public function attackPower(): int {
        return match ($this) {
            self::Sword  => 10,
            self::Dagger =>  6,
            self::Bow    => 12,
        };
    }
}

enum Shield {
    case Buckler;
    case Tower;

    public function defensePower(): int {
        return match ($this) {
            self::Buckler => 3,
            self::Tower   => 6,
        };
    }
}

enum Magic {
    case Fire;
    case Ice;
    case Healing;

    public function attackPower(): int {
        return match ($this) {
            self::Fire    => 5,
            self::Ice     => 4,
            self::Healing => 0,
        };
    }
}

enum BuildSpecialty {
    case DualDaggers;
    case Flameblade;
    case FrostArcher;
    case None;
}

// A valid loadout in a fictional game, not an inventory or combat simulator.
// Each weapon or shield occurrence denotes equipped gear; magic cases denote
// distinct learned abilities. Hand capacity matters, but hand positions do not.
final readonly class CharacterBuild extends EnumComposite {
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
            throw new InvalidArgumentException('CharacterBuild requires Insensitive + Preserve');
        }

        if ($cases === []) {
            throw new InvalidArgumentException('A build requires at least one component');
        }

        $hands        = 0;
        $hasShield    = false;
        $learnedMagic = [];

        foreach ($cases as $case) {
            if ($case instanceof Weapon) {
                $hands += $case->hands();
            } elseif ($case instanceof Shield) {
                if ($hasShield) {
                    throw new InvalidArgumentException('At most one shield may be equipped');
                }

                $hasShield = true;
                $hands++;
            } elseif ($case instanceof Magic) {
                if (in_array($case, $learnedMagic, true)) {
                    throw new InvalidArgumentException('A magic ability may be learned only once');
                }

                $learnedMagic[] = $case;
            } else {
                throw new InvalidArgumentException('Unsupported build component');
            }
        }

        if ($hands > 2) {
            throw new InvalidArgumentException('Equipped gear requires more than two hands');
        }

        return new self(CompositeOrder::Insensitive, CompositeDuplicates::Preserve, ...$cases);
    }

    public function occupiedHands(): int {
        $hands = 0;

        foreach ($this as $case) {
            $hands += match (true) {
                $case instanceof Weapon => $case->hands(),
                $case instanceof Shield => 1,
                default                 => 0,
            };
        }

        return $hands;
    }

    public function baseAttackPower(): int {
        $power = 0;

        foreach ($this as $case) {
            $power += match (true) {
                $case instanceof Weapon,
                $case instanceof Magic => $case->attackPower(),
                default                => 0,
            };
        }

        return $power;
    }

    public function defensePower(): int {
        $power = 0;

        foreach ($this as $case) {
            if ($case instanceof Shield) {
                $power += $case->defensePower();
            }
        }

        return $power;
    }

    // These specialties are mutually exclusive under the two-hand constraint.
    // Extra learned abilities do not prevent a qualifying combination.
    public function specialty(): BuildSpecialty {
        return match (true) {
            $this->hasAll(Weapon::Dagger, Weapon::Dagger) => BuildSpecialty::DualDaggers,
            $this->hasAll(Weapon::Sword, Magic::Fire)    => BuildSpecialty::Flameblade,
            $this->hasAll(Weapon::Bow, Magic::Ice)       => BuildSpecialty::FrostArcher,
            default                                     => BuildSpecialty::None,
        };
    }

    public function bonusPower(): int {
        return match ($this->specialty()) {
            BuildSpecialty::DualDaggers => 5,
            BuildSpecialty::Flameblade  => 8,
            BuildSpecialty::FrostArcher => 6,
            BuildSpecialty::None        => 0,
        };
    }

    public function attackPower(): int {
        return $this->baseAttackPower() + $this->bonusPower();
    }
}

$loadout = CharacterBuild::as(
    CompositeOrder::Insensitive,
    CompositeDuplicates::Preserve,
);

$dualDaggers  = CharacterBuild::of(Weapon::Dagger, Weapon::Dagger);
$singleDagger = CharacterBuild::of(Weapon::Dagger);

assert($dualDaggers->occupiedHands() === 2);
assert($dualDaggers->hasAll(Weapon::Dagger, Weapon::Dagger));
assert($dualDaggers->baseAttackPower() === 12);
assert($dualDaggers->specialty() === BuildSpecialty::DualDaggers);
assert($dualDaggers->bonusPower() === 5);
assert($dualDaggers->attackPower() === 17);
assert($singleDagger->attackPower() === 6);
assert($singleDagger->specialty() === BuildSpecialty::None);
assert(!$dualDaggers->equals($singleDagger));

$flameblade  = $loadout->of(Weapon::Sword, Shield::Buckler, Magic::Fire);
$frostArcher = $loadout->of(Weapon::Bow, Magic::Ice);

assert($flameblade->occupiedHands() === 2);
assert($flameblade->baseAttackPower() === 15);
assert($flameblade->defensePower() === 3);
assert($flameblade->specialty() === BuildSpecialty::Flameblade);
assert($flameblade->attackPower() === 23);
assert($frostArcher->occupiedHands() === 2);
assert($frostArcher->specialty() === BuildSpecialty::FrostArcher);
assert($frostArcher->attackPower() === 22);
assert($frostArcher->defensePower() === 0);

$reorderedFlameblade = $loadout->of(Magic::Fire, Shield::Buckler, Weapon::Sword);

assert($flameblade->equals($reorderedFlameblade));
assert(!$flameblade->equalsExactly($reorderedFlameblade));
assert($flameblade->attackPower() === $reorderedFlameblade->attackPower());

$versatileFlameblade = $loadout->of(
    Weapon::Sword, Shield::Buckler, Magic::Fire, Magic::Healing,
);

assert(!$versatileFlameblade->equals($flameblade));
assert($versatileFlameblade->hasAll(...$flameblade->unwrap()));
assert($versatileFlameblade->specialty() === $flameblade->specialty());
assert($versatileFlameblade->attackPower() === $flameblade->attackPower());

$guardian = $loadout->of(Weapon::Sword, Shield::Tower);
$mage     = $loadout->of(Magic::Fire, Magic::Ice, Magic::Healing);

assert($guardian->defensePower() === 6);
assert($guardian->attackPower() === 10);
assert($mage->occupiedHands() === 0);
assert($mage->attackPower() === 9);
assert($mage->specialty() === BuildSpecialty::None);

// Identical gear types can represent two equipped items, but repeated learned
// abilities are forbidden. A global duplicate policy cannot express that rule.
foreach ([
    [],
    [Weapon::Bow, Shield::Buckler],
    [Weapon::Bow, Weapon::Dagger],
    [Weapon::Dagger, Weapon::Dagger, Weapon::Dagger],
    [Shield::Buckler, Shield::Tower],
    [Magic::Fire, Magic::Fire],
    [Weapon::Sword, BuildSpecialty::Flameblade],
] as $invalidBuild) {
    try {
        $loadout->of(...$invalidBuild);
        throw new LogicException('Expected invalid build rejection');
    } catch (InvalidArgumentException) {
        // Unsupported vocabulary, hand capacity or category-specific constraints.
    }
}

foreach ([
    CharacterBuild::as(CompositeOrder::Sensitive),
    CharacterBuild::as(duplicates: CompositeDuplicates::Remove),
    CharacterBuild::as(duplicates: CompositeDuplicates::Reject),
] as $factory) {
    try {
        $factory->of(Weapon::Dagger);
        throw new LogicException('Expected incompatible loadout policy rejection');
    } catch (InvalidArgumentException) {
        // Equipment multiplicity is meaningful; positions are not represented.
    }
}
