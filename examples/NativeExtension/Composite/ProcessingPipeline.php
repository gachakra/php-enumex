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

// Describe a plan, not an executor. Work units are fictional, additive
// estimates; an unordered plan does not establish execution safety.
abstract readonly class ProcessingPlan extends EnumComposite {
    use InheritedCompositeFactories;

    // All subclasses share this input vocabulary and constructor contract.
    final protected function __construct(
        CompositeOrder      $order,
        CompositeDuplicates $duplicates,
        UnitEnum         ...$cases,
    ) {
        if ($cases === []) {
            throw new InvalidArgumentException('A ProcessingPlan requires at least one case');
        }

        foreach ($cases as $case) {
            if (!$case instanceof DataOperation && !$case instanceof QualityCheck) {
                throw new InvalidArgumentException('Unsupported ProcessingPlan case');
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

    abstract public function purpose(): PipelinePurpose;

    public function requires(QualityCheck|DataOperation ...$stages): bool {
        return $this->hasAll(...$stages);
    }
}

final readonly class MigrationPipeline extends ProcessingPlan {

    /** @param list<UnitEnum> $cases */
    protected static function createComposite(
        CompositeOrder      $order,
        CompositeDuplicates $duplicates,
        array               $cases,
    ): static {
        if ($order !== CompositeOrder::Sensitive || $duplicates === CompositeDuplicates::Remove) {
            throw new InvalidArgumentException('A migration pipeline requires order and must retain every supplied stage');
        }

        return parent::createComposite($order, $duplicates, $cases);
    }

    public function purpose(): PipelinePurpose {
        return match ($this->unwrap()) {
            [QualityCheck::Validate, DataOperation::Transform, QualityCheck::Validate]
                => PipelinePurpose::ValidatedMigration,

            [QualityCheck::Validate, DataOperation::Transform, DataOperation::Enrich, QualityCheck::Validate]
                => PipelinePurpose::EnrichedMigration,

            default => PipelinePurpose::Custom,
        };
    }
}

// Coverage is independent of execution order; data operations may be included
// as preparation for the quality checks.
final readonly class DataQualityPlan extends ProcessingPlan {

    /** @return EnumCompositeBuilder<static> */
    public static function as(
        CompositeOrder      $order = CompositeOrder::Insensitive,
        CompositeDuplicates $duplicates = CompositeDuplicates::Remove,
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
            throw new InvalidArgumentException('A data quality plan requires order insensitivity');
        }

        return parent::createComposite($order, $duplicates, $cases);
    }

    public function purpose(): PipelinePurpose {
        return match (true) {
            $this->equals(self::of(QualityCheck::Schema, QualityCheck::Uniqueness))
                => PipelinePurpose::DataQuality,

            default => PipelinePurpose::Custom,
        };
    }
}

$dataMigrationPipeline = MigrationPipeline::of(
    QualityCheck::Validate, DataOperation::Transform, QualityCheck::Validate,
);

$enrichedMigration = MigrationPipeline::of(
    QualityCheck::Validate, DataOperation::Transform, DataOperation::Enrich, QualityCheck::Validate,
);

$schemaRequirements = [QualityCheck::Schema, QualityCheck::Uniqueness];
$qualityRequirements = [QualityCheck::Uniqueness];

$dataQualityChecks = DataQualityPlan::of(...$schemaRequirements, ...$qualityRequirements);

assert($dataMigrationPipeline instanceof MigrationPipeline);
assert($dataQualityChecks instanceof DataQualityPlan);
assert($dataMigrationPipeline->orderPolicy() === CompositeOrder::Sensitive);
assert($dataMigrationPipeline->duplicatesPolicy() === CompositeDuplicates::Preserve);
assert($dataQualityChecks->orderPolicy() === CompositeOrder::Insensitive);
assert($dataQualityChecks->duplicatesPolicy() === CompositeDuplicates::Remove);

assert($dataMigrationPipeline->purpose() === PipelinePurpose::ValidatedMigration);
assert($enrichedMigration->purpose() === PipelinePurpose::EnrichedMigration);
assert($dataMigrationPipeline->estimatedWork() === 9);
assert($enrichedMigration->estimatedWork() === 12);
assert($dataMigrationPipeline->requires(QualityCheck::Validate, QualityCheck::Validate));
assert(!$dataMigrationPipeline->requires(QualityCheck::Validate, QualityCheck::Validate, QualityCheck::Validate));

$reorderedMigration = MigrationPipeline::of(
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

$reorderedQualityChecks = DataQualityPlan::as(duplicates: CompositeDuplicates::Reject)->of(
    QualityCheck::Uniqueness, QualityCheck::Schema,
);

assert($dataQualityChecks->equals($reorderedQualityChecks));
assert(!$dataQualityChecks->equalsExactly($reorderedQualityChecks));

$repeatedQualityChecks = DataQualityPlan::as(duplicates: CompositeDuplicates::Preserve)->of(
    ...$schemaRequirements, ...$qualityRequirements,
);

assert($repeatedQualityChecks->estimatedWork() === 5);
assert($repeatedQualityChecks->purpose() === PipelinePurpose::Custom);
assert(!$dataQualityChecks->equalsIgnoringOrder($repeatedQualityChecks));

$unorderedMigration = DataQualityPlan::as(duplicates: CompositeDuplicates::Preserve)->of(
    ...$dataMigrationPipeline->unwrap(),
);

assert($unorderedMigration->purpose() === PipelinePurpose::Custom);
assert($unorderedMigration->equalsExactly($dataMigrationPipeline));
assert(!$unorderedMigration->equals($dataMigrationPipeline));
assert(MigrationPipeline::of(DataOperation::Normalize)->estimatedWork() === 2);

try {
    MigrationPipeline::of(PipelinePurpose::Custom);
    throw new LogicException('Expected unsupported case rejection');
} catch (InvalidArgumentException) {
    // The domain vocabulary is narrower than UnitEnum.
}

try {
    MigrationPipeline::of();
    throw new LogicException('Expected empty definition rejection');
} catch (InvalidArgumentException) {
    // This domain requires a nonempty definition.
}

try {
    MigrationPipeline::as(duplicates: CompositeDuplicates::Reject)->of(QualityCheck::Validate, QualityCheck::Validate);
    throw new LogicException('Expected duplicate rejection');
} catch (InvalidArgumentException) {
    // Reject is a construction constraint, not a normalization step.
}

// A plan's subtype fixes the meaning of its purpose classification.
foreach ([
    MigrationPipeline::as(CompositeOrder::Insensitive),
    MigrationPipeline::as(duplicates: CompositeDuplicates::Remove),
    DataQualityPlan::as(CompositeOrder::Sensitive),
] as $factory) {
    try {
        $factory->of(QualityCheck::Schema);
        throw new LogicException('Expected incompatible policy rejection');
    } catch (InvalidArgumentException) {
        // Even distinct input cannot make these policy combinations valid.
    }
}
