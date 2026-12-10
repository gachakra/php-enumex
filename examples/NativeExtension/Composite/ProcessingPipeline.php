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

enum DataOperation {
    case Normalize;
    case Transform;
    case Enrich;
}

enum QualityCheck {
    case Validate;
    case Schema;
    case Uniqueness;
}

enum PipelinePurpose {
    case ValidatedMigration;
    case EnrichedMigration;
    case DataQuality;
    case Custom;
}

// Describe a plan, not an executor. Work units are fictional,
// additive estimates; an unordered plan does not establish execution safety.
final readonly class ProcessingPipeline extends EnumComposite {
    use InheritedCompositeFactories;

    /** @param list<UnitEnum> $cases */
    protected static function createComposite(
        ?CompositeOrder      $order,
        ?CompositeDuplicates $duplicates,
        array                $cases,
    ): static {
        if ($cases === []) {
            throw new InvalidArgumentException('A ProcessingPipeline requires at least one case');
        }

        foreach ($cases as $case) {
            if (!$case instanceof DataOperation && !$case instanceof QualityCheck) {
                throw new InvalidArgumentException('Unsupported ProcessingPipeline case');
            }
        }

        return new self(
            $order      ?? CompositeOrder::Sensitive,
            $duplicates ?? CompositeDuplicates::Preserve,
            ...$cases,
        );
    }

    public function estimatedWork(): int {
        $units = 0;

        foreach ($this as $stage) {
            $units += match ($stage) {
                DataOperation::Normalize => 2,
                DataOperation::Transform => 5,
                DataOperation::Enrich    => 3,
                QualityCheck::Validate   => 2,
                QualityCheck::Schema     => 1,
                QualityCheck::Uniqueness => 2,
                default                  => throw new LogicException('Unexpected stage'),
            };
        }

        return $units;
    }

    public function purpose(): PipelinePurpose {
        return match ($this->order()) {
            CompositeOrder::Sensitive   => $this->sequencePurpose(),
            CompositeOrder::Insensitive => $this->coveragePurpose(),
        };
    }

    private function sequencePurpose(): PipelinePurpose {
        return match ($this->unwrap()) {
            [QualityCheck::Validate, DataOperation::Transform, QualityCheck::Validate]
                => PipelinePurpose::ValidatedMigration,

            [QualityCheck::Validate, DataOperation::Transform, DataOperation::Enrich, QualityCheck::Validate]
                => PipelinePurpose::EnrichedMigration,

            default => PipelinePurpose::Custom,
        };
    }

    private function coveragePurpose(): PipelinePurpose {
        return match (true) {
            $this->equalsIgnoringOrder(EnumComposite::of(QualityCheck::Schema, QualityCheck::Uniqueness))
                => PipelinePurpose::DataQuality,

            default => PipelinePurpose::Custom,
        };
    }

    public function requires(QualityCheck|DataOperation ...$stages): bool {
        return $this->hasAll(...$stages);
    }
}

$dataMigrationPipeline = ProcessingPipeline::of(
    QualityCheck::Validate, DataOperation::Transform, QualityCheck::Validate,
);

$enrichedMigration = ProcessingPipeline::of(
    QualityCheck::Validate, DataOperation::Transform, DataOperation::Enrich, QualityCheck::Validate,
);

$schemaRequirements = [QualityCheck::Schema, QualityCheck::Uniqueness];
$qualityRequirements = [QualityCheck::Uniqueness];

$dataQualityChecks = ProcessingPipeline::as(
    CompositeOrder::Insensitive,
    CompositeDuplicates::Remove,
)->of(...$schemaRequirements, ...$qualityRequirements);

assert($dataMigrationPipeline->purpose() === PipelinePurpose::ValidatedMigration);
assert($enrichedMigration->purpose() === PipelinePurpose::EnrichedMigration);
assert($dataMigrationPipeline->estimatedWork() === 9);
assert($enrichedMigration->estimatedWork() === 12);
assert($dataMigrationPipeline->requires(QualityCheck::Validate, QualityCheck::Validate));
assert(!$dataMigrationPipeline->requires(QualityCheck::Validate, QualityCheck::Validate, QualityCheck::Validate));

$reorderedMigration = ProcessingPipeline::of(
    QualityCheck::Validate, QualityCheck::Validate, DataOperation::Transform,
);

assert($reorderedMigration->purpose() === PipelinePurpose::Custom);
assert($reorderedMigration->estimatedWork() === $dataMigrationPipeline->estimatedWork());
assert(!$dataMigrationPipeline->equals($reorderedMigration));
assert($dataMigrationPipeline->equalsIgnoringOrder($reorderedMigration));

assert($dataQualityChecks->purpose() === PipelinePurpose::DataQuality);
assert($dataQualityChecks->estimatedWork() === 3);
assert(count($dataQualityChecks) === 2);
assert(!$dataQualityChecks->requires(QualityCheck::Uniqueness, QualityCheck::Uniqueness));

$reorderedQualityChecks = ProcessingPipeline::as(
    CompositeOrder::Insensitive,
    CompositeDuplicates::Reject,
)->of(QualityCheck::Uniqueness, QualityCheck::Schema);

assert($dataQualityChecks->equals($reorderedQualityChecks));
assert(!$dataQualityChecks->equalsExactly($reorderedQualityChecks));

$repeatedQualityChecks = ProcessingPipeline::as(CompositeOrder::Insensitive)->of(
    ...$schemaRequirements, ...$qualityRequirements,
);

assert($repeatedQualityChecks->estimatedWork() === 5);
assert($repeatedQualityChecks->purpose() === PipelinePurpose::Custom);
assert(!$dataQualityChecks->equalsIgnoringOrder($repeatedQualityChecks));

$unorderedMigration = ProcessingPipeline::as(CompositeOrder::Insensitive)->of(...$dataMigrationPipeline->unwrap());

assert($unorderedMigration->purpose() === PipelinePurpose::Custom);
assert($unorderedMigration->equalsExactly($dataMigrationPipeline));
assert(!$unorderedMigration->equals($dataMigrationPipeline));
assert(ProcessingPipeline::of(DataOperation::Normalize)->estimatedWork() === 2);

try {
    ProcessingPipeline::of(PipelinePurpose::Custom);
    throw new LogicException('Expected unsupported case rejection');
} catch (InvalidArgumentException) {
    // The domain vocabulary is narrower than UnitEnum.
}

try {
    ProcessingPipeline::of();
    throw new LogicException('Expected empty definition rejection');
} catch (InvalidArgumentException) {
    // This domain requires a nonempty definition.
}

try {
    ProcessingPipeline::as(duplicates: CompositeDuplicates::Reject)->of(QualityCheck::Validate, QualityCheck::Validate);
    throw new LogicException('Expected duplicate rejection');
} catch (InvalidArgumentException) {
    // Reject is a construction constraint, not a normalization step.
}
