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

// The backing values of the numbered suits explicitly represent tile ranks.
// Equal ranks in different suits are distinct native enum cases.
enum Characters: int {
    case One   = 1;
    case Two   = 2;
    case Three = 3;
    case Four  = 4;
    case Five  = 5;
    case Six   = 6;
    case Seven = 7;
    case Eight = 8;
    case Nine  = 9;
}

enum Circles: int {
    case One   = 1;
    case Two   = 2;
    case Three = 3;
    case Four  = 4;
    case Five  = 5;
    case Six   = 6;
    case Seven = 7;
    case Eight = 8;
    case Nine  = 9;
}

enum Bamboo: int {
    case One   = 1;
    case Two   = 2;
    case Three = 3;
    case Four  = 4;
    case Five  = 5;
    case Six   = 6;
    case Seven = 7;
    case Eight = 8;
    case Nine  = 9;
}

enum Honor {
    case East;
    case South;
    case West;
    case North;
    case White;
    case Green;
    case Red;
}

enum MeldType {
    case Sequence;
    case Triplet;
}

enum StandardHandShape {
    case AllSequences;
    case AllTriplets;
    case Mixed;
}

// Shared input rules for tile-based values in this example, not a library API.
final class TileRules {

    /** @param list<UnitEnum> $tiles */
    public static function validateInput(
        CompositeOrder      $order,
        CompositeDuplicates $duplicates,
        array               $tiles,
    ): void {
        if ($order !== CompositeOrder::Insensitive || $duplicates !== CompositeDuplicates::Preserve) {
            throw new InvalidArgumentException('Tile values require Insensitive + Preserve');
        }

        foreach ($tiles as $tile) {
            if (!$tile instanceof Characters && !$tile instanceof Circles
                && !$tile instanceof Bamboo && !$tile instanceof Honor) {
                throw new InvalidArgumentException('Expected a mahjong tile');
            }
        }
    }

    public static function rank(UnitEnum $tile): ?int {
        return match (true) {
            $tile instanceof Characters,
            $tile instanceof Circles,
            $tile instanceof Bamboo => $tile->value,
            default                 => null,
        };
    }
}

// A thirteen- or fourteen-tile hand without declared quads.
// This validates tile inventory, not the existence of a winning shape or yaku.
final readonly class MahjongHand extends EnumComposite {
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
        TileRules::validateInput($order, $duplicates, $cases);

        if (count($cases) !== 13 && count($cases) !== 14) {
            throw new InvalidArgumentException('Expected thirteen or fourteen tiles');
        }

        $counts = [];

        foreach ($cases as $tile) {
            $id = spl_object_id($tile);
            $counts[$id] = ($counts[$id] ?? 0) + 1;

            if ($counts[$id] > 4) {
                throw new InvalidArgumentException('At most four copies of a tile type are allowed');
            }
        }

        return new self(CompositeOrder::Insensitive, CompositeDuplicates::Preserve, ...$cases);
    }

    public function hasFourteenTiles(): bool {
        return count($this) === 14;
    }
}

// Three tiles: a same-suit consecutive sequence or three identical cases.
// Input order is retained, but it is not part of the meld's identity.
final readonly class Meld extends EnumComposite {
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
        TileRules::validateInput($order, $duplicates, $cases);

        if (count($cases) !== 3) {
            throw new InvalidArgumentException('A meld requires three tiles in this example');
        }

        [$first, $second, $third] = $cases;

        if (!self::isTriplet($first, $second, $third)
            && !self::isSequence($first, $second, $third)) {
            throw new InvalidArgumentException('Expected a sequence or a triplet');
        }

        return new self(CompositeOrder::Insensitive, CompositeDuplicates::Preserve, ...$cases);
    }

    public function type(): MeldType {
        // The factory guarantees exactly one of these two shapes.
        return $this->at(0) === $this->at(1) ? MeldType::Triplet : MeldType::Sequence;
    }

    private static function isTriplet(UnitEnum $first, UnitEnum $second, UnitEnum $third): bool {
        return $first === $second && $second === $third;
    }

    private static function isSequence(UnitEnum $first, UnitEnum $second, UnitEnum $third): bool {
        if ($first::class !== $second::class || $second::class !== $third::class) {
            return false;
        }

        $a = TileRules::rank($first);
        $b = TileRules::rank($second);
        $c = TileRules::rank($third);

        if ($a === null || $b === null || $c === null) {
            return false;
        }

        $ranks = [$a, $b, $c];
        sort($ranks, SORT_NUMERIC);

        return $ranks[1] === $ranks[0] + 1 && $ranks[2] === $ranks[1] + 1;
    }
}

final readonly class Pair extends EnumComposite {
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
        TileRules::validateInput($order, $duplicates, $cases);

        if (count($cases) !== 2 || $cases[0] !== $cases[1]) {
            throw new InvalidArgumentException('A pair requires two identical tile types');
        }

        return new self(CompositeOrder::Insensitive, CompositeDuplicates::Preserve, ...$cases);
    }
}

// A particular four-meld-and-pair decomposition, not a general winning hand.
// Ordinary composition preserves the boundaries without extending UnitEnum.
final readonly class StandardHandDecomposition {

    private MahjongHand $hand;

    public function __construct(
        public Meld $first,
        public Meld $second,
        public Meld $third,
        public Meld $fourth,
        public Pair $pair,
    ) {
        // Reuse the hand's cross-group inventory constraint.
        $this->hand = MahjongHand::of(
            ...$first->unwrap(),
            ...$second->unwrap(),
            ...$third->unwrap(),
            ...$fourth->unwrap(),
            ...$pair->unwrap(),
        );
    }

    /** @return list<Meld> */
    public function melds(): array {
        return [$this->first, $this->second, $this->third, $this->fourth];
    }

    // Explicit flat projection: group boundaries are absent from this value.
    public function hand(): MahjongHand {
        return $this->hand;
    }

    public function tripletCount(): int {
        $count = 0;

        foreach ($this->melds() as $meld) {
            if ($meld->type() === MeldType::Triplet) {
                $count++;
            }
        }

        return $count;
    }

    public function shape(): StandardHandShape {
        return match ($this->tripletCount()) {
            0       => StandardHandShape::AllSequences,
            4       => StandardHandShape::AllTriplets,
            default => StandardHandShape::Mixed,
        };
    }

    public function matches(MahjongHand $hand): bool {
        return $this->hand->equals($hand);
    }

    // Compare the pair and the multiset of whole melds, not just all tiles.
    // Meld positions and internal tile order are irrelevant.
    public function equals(self $other): bool {
        if (!$this->pair->equals($other->pair)) {
            return false;
        }

        $remaining = $other->melds();

        foreach ($this->melds() as $meld) {
            foreach ($remaining as $index => $candidate) {
                if ($meld->equals($candidate)) {
                    unset($remaining[$index]);
                    continue 2;
                }
            }

            return false;
        }

        return $remaining === [];
    }
}

// The tile vocabulary contains 34 native cases across four enum types.
assert(count(Characters::cases()) + count(Circles::cases()) + count(Bamboo::cases()) + count(Honor::cases()) === 34);
assert(Characters::One->value === Circles::One->value);
assert(!EnumComposite::of(Characters::One)->equals(EnumComposite::of(Circles::One)));

$sequence = Meld::of(Characters::One, Characters::Two, Characters::Three);
$reversed = Meld::as(
    CompositeOrder::Insensitive,
    CompositeDuplicates::Preserve,
)->of(Characters::Three, Characters::Two, Characters::One);

assert($sequence->type() === MeldType::Sequence);
assert($sequence->equals($reversed));
assert(!$sequence->equalsExactly($reversed));
assert($reversed->unwrap() === [Characters::Three, Characters::Two, Characters::One]);
assert(Meld::of(Circles::Seven, Circles::Eight, Circles::Nine)->type() === MeldType::Sequence);
assert(Meld::of(Bamboo::Two, Bamboo::Three, Bamboo::Four)->type() === MeldType::Sequence);
assert(Meld::of(Honor::East, Honor::East, Honor::East)->type() === MeldType::Triplet);
assert(!Meld::of(Circles::One, Circles::Two, Circles::Three)->equals($sequence));

$ones   = Meld::of(Characters::One, Characters::One, Characters::One);
$twos   = Meld::of(Characters::Two, Characters::Two, Characters::Two);
$threes = Meld::of(Characters::Three, Characters::Three, Characters::Three);
$fours  = Meld::of(Characters::Four, Characters::Four, Characters::Four);
$white  = Pair::of(Honor::White, Honor::White);

// Independently observed tiles: 111 222 333 444 characters and two white dragons.
$tiles = [
    Characters::One, Characters::One, Characters::One,
    Characters::Two, Characters::Two, Characters::Two,
    Characters::Three, Characters::Three, Characters::Three,
    Characters::Four, Characters::Four, Characters::Four,
    Honor::White, Honor::White,
];

$hand = MahjongHand::of(...$tiles);

$handFactory = MahjongHand::as(
    CompositeOrder::Insensitive,
    CompositeDuplicates::Preserve,
);

$reorderedHand = $handFactory->of(...array_reverse($tiles));
$beforeDraw    = $handFactory->of(...array_slice($tiles, 0, -1));

assert($hand->hasFourteenTiles());
assert(!$beforeDraw->hasFourteenTiles());
assert(count($beforeDraw) === 13);
assert($hand->equals($reorderedHand));
assert(!$hand->equalsExactly($reorderedHand));
assert(!$hand->equals($beforeDraw));
assert($hand->hasAll(Characters::One, Characters::One, Characters::One));
assert(!$hand->hasAll(Characters::One, Characters::One, Characters::One, Characters::One));
assert(!$hand->has(Circles::One));

// Two distinct decompositions of exactly the same fourteen tile occurrences.
// 111 | 222 | 333 | 444 | WW
// 123 | 123 | 123 | 444 | WW
$tripletDecomposition = new StandardHandDecomposition($ones, $twos, $threes, $fours, $white);
$mixedDecomposition   = new StandardHandDecomposition($sequence, $sequence, $sequence, $fours, $white);

assert($tripletDecomposition->matches($hand));
assert($mixedDecomposition->matches($hand));
assert($mixedDecomposition->matches($reorderedHand));
assert(!$mixedDecomposition->matches($beforeDraw));
assert($tripletDecomposition->hand()->equals($mixedDecomposition->hand()));
assert(!$tripletDecomposition->equals($mixedDecomposition));
assert(!$mixedDecomposition->equals($tripletDecomposition));
assert($tripletDecomposition->tripletCount() === 4);
assert($mixedDecomposition->tripletCount() === 1);
assert($tripletDecomposition->shape() === StandardHandShape::AllTriplets);
assert($mixedDecomposition->shape() === StandardHandShape::Mixed);

$reorderedGroups = new StandardHandDecomposition($fours, $reversed, $sequence, $reversed, $white);

assert($mixedDecomposition->equals($reorderedGroups));
assert($reorderedGroups->equals($mixedDecomposition));
assert(!$mixedDecomposition->hand()->equalsExactly($reorderedGroups->hand()));

// A third decomposition of the same inventory changes the grouping:
// 111 | 234 | 234 | 234 | WW.
$otherSequence = Meld::of(Characters::Two, Characters::Three, Characters::Four);
$otherDecomposition = new StandardHandDecomposition($ones, $otherSequence, $otherSequence, $otherSequence, $white);

assert($otherDecomposition->matches($hand));
assert(!$otherDecomposition->equals($mixedDecomposition));
assert(!$otherDecomposition->equals($tripletDecomposition));

// Four copies of a tile are permitted across groups, not five or more.
$fourCopies = new StandardHandDecomposition($sequence, $ones, $twos, $threes, $white);

assert($fourCopies->hand()->hasAll(
    Characters::One, Characters::One, Characters::One, Characters::One,
));
assert(!$fourCopies->matches($hand));

$allSequences = new StandardHandDecomposition(
    Meld::of(Characters::One, Characters::Two, Characters::Three),
    Meld::of(Circles::Four, Circles::Five, Circles::Six),
    Meld::of(Bamboo::Seven, Bamboo::Eight, Bamboo::Nine),
    Meld::of(Bamboo::One, Bamboo::Two, Bamboo::Three),
    $white,
);

assert($allSequences->shape() === StandardHandShape::AllSequences);

// A legal inventory need not have a standard decomposition.
$sevenPairs = MahjongHand::of(
    Characters::One, Characters::One,
    Characters::Three, Characters::Three,
    Characters::Five, Characters::Five,
    Circles::Two, Circles::Two,
    Circles::Four, Circles::Four,
    Bamboo::Nine, Bamboo::Nine,
    Honor::Red, Honor::Red,
);

assert($sevenPairs->hasFourteenTiles());
assert(!$allSequences->matches($sevenPairs));

foreach ([
    [],
    [Characters::One, Characters::Two],
    [Characters::One, Characters::Two, Characters::Four],
    [Characters::One, Circles::Two, Bamboo::Three],
    [Characters::Eight, Characters::Nine, Characters::One],
    [Honor::East, Honor::South, Honor::West],
    [Characters::One, Characters::One, Characters::Two],
    [Honor::White, Honor::White, Honor::White, Honor::White],
    [Characters::One, Characters::Two, MeldType::Sequence],
] as $invalidMeld) {
    try {
        Meld::of(...$invalidMeld);
        throw new LogicException('Expected invalid meld rejection');
    } catch (InvalidArgumentException) {
        // Invalid arity, tile vocabulary, rank sequence or multiplicity.
    }
}

foreach ([
    [],
    [Honor::White],
    [Honor::White, Honor::Green],
    [Characters::One, Circles::One],
    [Honor::White, Honor::White, Honor::White],
] as $invalidPair) {
    try {
        Pair::of(...$invalidPair);
        throw new LogicException('Expected invalid pair rejection');
    } catch (InvalidArgumentException) {
        // A pair must contain exactly two identical tile types.
    }
}

foreach ([
    array_slice($tiles, 0, 12),
    [...$tiles, Honor::Red],
    [Characters::One, Characters::One, ...array_slice($tiles, 0, 12)],
    [StandardHandShape::Mixed, ...array_slice($tiles, 0, 13)],
] as $invalidHand) {
    try {
        MahjongHand::of(...$invalidHand);
        throw new LogicException('Expected invalid hand inventory rejection');
    } catch (InvalidArgumentException) {
        // Wrong number of tiles, more than four copies, or invalid vocabulary.
    }
}

try {
    new StandardHandDecomposition($ones, $ones, $threes, $fours, $white);
    throw new LogicException('Expected cross-group inventory rejection');
} catch (InvalidArgumentException) {
    // Each individual meld is valid, but together they would use six ones.
}

foreach ([MahjongHand::class => $tiles, Meld::class => $sequence->unwrap(), Pair::class => $white->unwrap()] as $type => $input) {
    foreach ([
        $type::as(CompositeOrder::Sensitive),
        $type::as(duplicates: CompositeDuplicates::Remove),
        $type::as(duplicates: CompositeDuplicates::Reject),
    ] as $factory) {
        try {
            $factory->of(...$input);
            throw new LogicException('Expected incompatible tile policy rejection');
        } catch (InvalidArgumentException) {
            // Ordering is not identity; no tile occurrence may be silently discarded.
        }
    }
}
