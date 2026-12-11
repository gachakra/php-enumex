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

enum SongSection {
    case Intro;
    case Verse;
    case Chorus;
    case Bridge;
    case Outro;
}

enum Theme {
    case A;
    case B;
    case C;
}

enum ArrangementForm {
    case AABA;
    case ABAB;
    case VerseChorus;
    case VerseChorusWithBridge;
    case Custom;
}

// A nonempty sketch of ordered section roles or abstract theme labels.
// A sketch uses one vocabulary, not an implicit mapping between vocabularies.
// This represents structural labels, not audio, melody, duration or harmony.
final readonly class MusicArrangement extends EnumComposite {
    use InheritedCompositeFactories;

    /** @param list<UnitEnum> $cases */
    protected static function createComposite(
        ?CompositeOrder      $order,
        ?CompositeDuplicates $duplicates,
        array                $cases,
    ): static {
        if (($order !== null && $order !== CompositeOrder::Sensitive)
            || ($duplicates !== null && $duplicates !== CompositeDuplicates::Preserve)) {
            throw new InvalidArgumentException('MusicArrangement requires Sensitive + Preserve');
        }

        if ($cases === []) {
            throw new InvalidArgumentException('An arrangement requires at least one section');
        }

        $vocabulary = $cases[0]::class;

        foreach ($cases as $case) {
            if (!$case instanceof SongSection && !$case instanceof Theme) {
                throw new InvalidArgumentException('Unsupported arrangement section');
            }

            if ($case::class !== $vocabulary) {
                throw new InvalidArgumentException('Use one section vocabulary per arrangement');
            }
        }

        return new self(CompositeOrder::Sensitive, CompositeDuplicates::Preserve, ...$cases);
    }

    public function sectionCount(SongSection|Theme $section): int {
        $count = 0;

        foreach ($this as $case) {
            if ($case === $section) {
                $count++;
            }
        }

        return $count;
    }

    // Count changes of adjacent section labels, not all section boundaries.
    public function transitionCount(): int {
        $count    = 0;
        $previous = null;

        foreach ($this as $section) {
            if ($previous !== null && $section !== $previous) {
                $count++;
            }

            $previous = $section;
        }

        return $count;
    }

    // Recognize only the complete illustrative templates below.
    // Custom does not imply that a real musical form is invalid or unrecognized.
    public function form(): ArrangementForm {
        return match ($this->unwrap()) {
            [Theme::A, Theme::A, Theme::B, Theme::A] => ArrangementForm::AABA,
            [Theme::A, Theme::B, Theme::A, Theme::B] => ArrangementForm::ABAB,

            [SongSection::Verse, SongSection::Chorus, SongSection::Verse, SongSection::Chorus],
            [SongSection::Intro, SongSection::Verse, SongSection::Chorus,
                SongSection::Verse, SongSection::Chorus, SongSection::Outro]
                => ArrangementForm::VerseChorus,

            [SongSection::Verse, SongSection::Chorus,
                SongSection::Verse, SongSection::Bridge, SongSection::Chorus]
                => ArrangementForm::VerseChorusWithBridge,

            default => ArrangementForm::Custom,
        };
    }

    // A return requires another section label between two occurrences.
    // Adjacent repetitions alone do not constitute a return.
    public function returnsTo(SongSection|Theme $section): bool {
        $seen = false;
        $left = false;

        foreach ($this as $case) {
            if ($case === $section) {
                if ($left) {
                    return true;
                }

                $seen = true;
            } elseif ($seen) {
                $left = true;
            }
        }

        return false;
    }
}

$arrangements = MusicArrangement::as(
    CompositeOrder::Sensitive,
    CompositeDuplicates::Preserve,
);

$aaba = MusicArrangement::of(Theme::A, Theme::A, Theme::B, Theme::A);
$aaab = $arrangements->of(Theme::A, Theme::A, Theme::A, Theme::B);
$abaa = $arrangements->of(Theme::A, Theme::B, Theme::A, Theme::A);
$abab = $arrangements->of(Theme::A, Theme::B, Theme::A, Theme::B);

assert($aaba->form() === ArrangementForm::AABA);
assert($aaab->form() === ArrangementForm::Custom);
assert($abaa->form() === ArrangementForm::Custom);
assert($abab->form() === ArrangementForm::ABAB);
assert($aaba->sectionCount(Theme::A) === 3);
assert($aaba->sectionCount(Theme::C) === 0);
assert($aaba->transitionCount() === 2);
assert($aaab->transitionCount() === 1);
assert($abab->transitionCount() === 3);
assert($aaba->returnsTo(Theme::A));
assert(!$aaab->returnsTo(Theme::A));
assert($abaa->returnsTo(Theme::A));
assert($abab->returnsTo(Theme::B));
assert(!$aaba->returnsTo(Theme::B));
assert(!$aaba->equals($aaab));
assert($aaba->equalsIgnoringOrder($aaab));
assert($aaba->equalsIgnoringOrder($abaa));
assert(!$aaba->equalsIgnoringOrder($abab));
assert($aaba->hasAll(Theme::A, Theme::A, Theme::A));
assert(!$aaba->hasAll(Theme::A, Theme::A, Theme::A, Theme::A));

$verseChorus = $arrangements->of(
    SongSection::Verse, SongSection::Chorus,
    SongSection::Verse, SongSection::Chorus,
);

$framedSong = $arrangements->of(...[
    SongSection::Intro,
    ...$verseChorus->unwrap(),
    SongSection::Outro,
]);

$bridgeSong = $arrangements->of(
    SongSection::Verse, SongSection::Chorus,
    SongSection::Verse, SongSection::Bridge, SongSection::Chorus,
);

assert($verseChorus->form() === ArrangementForm::VerseChorus);
assert($framedSong->form() === ArrangementForm::VerseChorus);
assert($bridgeSong->form() === ArrangementForm::VerseChorusWithBridge);
assert(!$framedSong->equals($verseChorus));
assert($framedSong->hasAll(...$verseChorus->unwrap()));
assert($bridgeSong->returnsTo(SongSection::Chorus));
assert(!$bridgeSong->returnsTo(SongSection::Bridge));
assert($bridgeSong->sectionCount(SongSection::Chorus) === 2);
assert($bridgeSong->transitionCount() === 4);
assert($bridgeSong->sectionCount(Theme::A) === 0);

$otherBridgeSong = $arrangements->of(
    SongSection::Verse, SongSection::Verse, SongSection::Chorus,
    SongSection::Bridge, SongSection::Chorus,
);

assert($otherBridgeSong->form() === ArrangementForm::Custom);
assert(!$bridgeSong->equals($otherBridgeSong));
assert($bridgeSong->equalsIgnoringOrder($otherBridgeSong));

$singleSection = MusicArrangement::of(SongSection::Intro);
$repeatedTheme = MusicArrangement::of(Theme::C, Theme::C, Theme::C);

assert($singleSection->form() === ArrangementForm::Custom);
assert($singleSection->transitionCount() === 0);
assert(!$singleSection->returnsTo(SongSection::Intro));
assert($repeatedTheme->sectionCount(Theme::C) === 3);
assert($repeatedTheme->transitionCount() === 0);
assert(!$repeatedTheme->returnsTo(Theme::C));

// Even a known arrangement label is not the arrangement's structural identity.
assert($verseChorus->form() === $framedSong->form());
assert(!$verseChorus->equalsIgnoringOrder($framedSong));

foreach ([
    [],
    [SongSection::Verse, Theme::A],
    [Theme::B, SongSection::Chorus],
    [ArrangementForm::AABA],
] as $invalidSketch) {
    try {
        $arrangements->of(...$invalidSketch);
        throw new LogicException('Expected invalid arrangement rejection');
    } catch (InvalidArgumentException) {
        // An arrangement uses a nonempty, consistent section vocabulary.
    }
}

foreach ([
    MusicArrangement::as(CompositeOrder::Insensitive),
    MusicArrangement::as(duplicates: CompositeDuplicates::Remove),
    MusicArrangement::as(duplicates: CompositeDuplicates::Reject),
] as $factory) {
    try {
        $factory->of(Theme::A);
        throw new LogicException('Expected incompatible arrangement policy rejection');
    } catch (InvalidArgumentException) {
        // Both sequence and repeated occurrences are part of the structure.
    }
}
