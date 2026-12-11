<?php

declare(strict_types=1);

namespace Examples\NativeExtension\Composite;

require_once __DIR__ . '/../../../vendor/autoload.php';

use DomainException;
use InvalidArgumentException;
use LogicException;
use Notonza\PhpEnumEx\Extension\Composite\CompositeDuplicates;
use Notonza\PhpEnumEx\Extension\Composite\CompositeOrder;
use Notonza\PhpEnumEx\Extension\Composite\EnumComposite;
use Notonza\PhpEnumEx\Extension\Composite\InheritedCompositeFactories;
use UnitEnum;

enum Material {
    case Wood;
    case Metal;
    case Glass;
}

enum Processing {
    case Cutting;
    case Painting;
    case Polishing;
    case Coating;
}

enum ConfigurationViolation: string {
    case UnsupportedCombination = 'Glass painting is unavailable';
    case ProcessingLimitExceeded = 'At most two coating operations are allowed';
    case InvalidSequence          = 'Cut before painting and polish before coating';
    case InvalidRework            = 'The wood paint-cut-paint recipe is prohibited';
}

// A candidate configuration, not an approved manufacturing instruction.
// Fictional workshop rules; invalid business input remains available for diagnosis.
final readonly class ProductConfiguration extends EnumComposite {
    use InheritedCompositeFactories;

    /** @param list<UnitEnum> $cases */
    protected static function createComposite(
        ?CompositeOrder      $order,
        ?CompositeDuplicates $duplicates,
        array                $cases,
    ): static {
        if (($order !== null && $order !== CompositeOrder::Sensitive)
            || ($duplicates !== null && $duplicates !== CompositeDuplicates::Preserve)) {
            throw new InvalidArgumentException('ProductConfiguration requires Sensitive + Preserve');
        }

        if (count($cases) < 2 || !$cases[0] instanceof Material) {
            throw new InvalidArgumentException('Expected a material followed by processing steps');
        }

        foreach (array_slice($cases, 1) as $step) {
            if (!$step instanceof Processing) {
                throw new InvalidArgumentException('Expected processing steps after the material');
            }
        }

        return new self(CompositeOrder::Sensitive, CompositeDuplicates::Preserve, ...$cases);
    }

    /** @return list<ConfigurationViolation> */
    public function violations(): array {
        $violations = [];

        if ($this->hasAll(Material::Glass, Processing::Painting)) {
            $violations[] = ConfigurationViolation::UnsupportedCombination;
        }

        if ($this->hasAll(Processing::Coating, Processing::Coating, Processing::Coating)) {
            $violations[] = ConfigurationViolation::ProcessingLimitExceeded;
        }

        // Exact recipes can have a more specific diagnostic than a general rule.
        $sequenceViolation = match ($this->unwrap()) {
            [Material::Wood, Processing::Painting, Processing::Cutting, Processing::Painting]
                => ConfigurationViolation::InvalidRework,

            [Material::Wood, Processing::Painting, Processing::Cutting],
            [Material::Metal, Processing::Coating, Processing::Polishing]
                => ConfigurationViolation::InvalidSequence,

            default => $this->hasInvalidSequence() ? ConfigurationViolation::InvalidSequence : null,
        };

        if ($sequenceViolation !== null) {
            $violations[] = $sequenceViolation;
        }

        return $violations;
    }

    public function validate(): void {
        foreach ($this->violations() as $violation) {
            throw new DomainException($violation->value);
        }
    }

    public function isValid(): bool {
        return $this->violations() === [];
    }

    private function hasInvalidSequence(): bool {
        $painted = false;
        $coated  = false;

        foreach ($this as $step) {
            if (($step === Processing::Cutting && $painted)
                || ($step === Processing::Polishing && $coated)) {
                return true;
            }

            $painted = $painted || $step === Processing::Painting;
            $coated  = $coated  || $step === Processing::Coating;
        }

        return false;
    }
}

$workshop = ProductConfiguration::as(
    CompositeOrder::Sensitive,
    CompositeDuplicates::Preserve,
);

$paintedWood = ProductConfiguration::of(
    Material::Wood, Processing::Cutting, Processing::Painting,
);

$reversedSteps = $workshop->of(
    Material::Wood, Processing::Painting, Processing::Cutting,
);

assert($paintedWood->isValid());
$paintedWood->validate();

assert(!$reversedSteps->isValid());
assert($reversedSteps->violations() === [ConfigurationViolation::InvalidSequence]);
assert(!$paintedWood->equals($reversedSteps));
assert($paintedWood->equalsIgnoringOrder($reversedSteps));

$rework = $workshop->of(
    Material::Wood, Processing::Painting, Processing::Cutting, Processing::Painting,
);

$reversedMetalSteps = $workshop->of(
    Material::Metal, Processing::Coating, Processing::Polishing,
);

assert($rework->violations() === [ConfigurationViolation::InvalidRework]);
assert($reversedMetalSteps->violations() === [ConfigurationViolation::InvalidSequence]);

// A longer recipe also violates precedence, even without an exact match.
$longRecipe = $workshop->of(
    Material::Metal, Processing::Coating, Processing::Cutting, Processing::Polishing,
);

assert($longRecipe->violations() === [ConfigurationViolation::InvalidSequence]);

$doubleCoating = $workshop->of(Material::Wood, Processing::Coating, Processing::Coating);
$tripleCoating = $workshop->of(Material::Wood, Processing::Coating, Processing::Coating, Processing::Coating);

assert($doubleCoating->isValid());
assert($tripleCoating->violations() === [ConfigurationViolation::ProcessingLimitExceeded]);
assert(count($tripleCoating) === 4);
assert($tripleCoating->hasAll(Processing::Coating, Processing::Coating, Processing::Coating));

$unsupportedGlass = $workshop->of(Material::Glass, Processing::Painting);

assert($unsupportedGlass->violations() === [ConfigurationViolation::UnsupportedCombination]);

$submitted = $workshop->of(
    Material::Glass,
    Processing::Painting,
    Processing::Cutting,
    Processing::Coating,
    Processing::Coating,
    Processing::Coating,
    Processing::Coating,
);

assert($submitted->violations() === [
    ConfigurationViolation::UnsupportedCombination,
    ConfigurationViolation::ProcessingLimitExceeded,
    ConfigurationViolation::InvalidSequence,
]);

try {
    $submitted->validate();
    throw new LogicException('Expected business validation failure');
} catch (DomainException $exception) {
    assert($exception->getMessage() === ConfigurationViolation::UnsupportedCombination->value);
}

assert(count($submitted) === 7);
assert($submitted->unwrap() === [
    Material::Glass,
    Processing::Painting,
    Processing::Cutting,
    Processing::Coating,
    Processing::Coating,
    Processing::Coating,
    Processing::Coating,
]);

// Structural validation is different from business validation.
foreach ([CompositeDuplicates::Remove, CompositeDuplicates::Reject] as $duplicates) {
    try {
        ProductConfiguration::as(duplicates: $duplicates)->of(Material::Wood, Processing::Coating);
        throw new LogicException('Expected incompatible duplicate policy rejection');
    } catch (InvalidArgumentException) {
        // Neither policy can represent every candidate with its original occurrences.
    }
}

try {
    ProductConfiguration::as(CompositeOrder::Insensitive)->of(Material::Wood, Processing::Cutting);
    throw new LogicException('Expected incompatible order policy rejection');
} catch (InvalidArgumentException) {
    // Order is part of a processing recipe's identity.
}

foreach ([
    [],
    [Material::Wood],
    [Processing::Cutting, Material::Wood],
    [Material::Wood, Material::Glass],
    [Material::Wood, CompositeOrder::Sensitive],
] as $invalidInput) {
    try {
        $workshop->of(...$invalidInput);
        throw new LogicException('Expected malformed candidate rejection');
    } catch (InvalidArgumentException) {
        // Invalid roles or vocabulary cannot form a candidate.
    }
}
