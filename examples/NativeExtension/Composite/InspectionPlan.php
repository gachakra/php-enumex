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

enum MechanicalCheck {
    case Pressure;
    case Torque;
}

enum VisualCheck {
    case Leak;
    case Surface;
}

enum InspectionResult {
    case Complete;
    case MissingChecks;
    case WrongSequence;
    case UnexpectedChecks;
}

// Compare performed check types, not physical measurements or safety outcomes.
final readonly class InspectionPlan extends EnumComposite {
    use InheritedCompositeFactories;

    /** @param list<UnitEnum> $cases */
    protected static function createComposite(
        ?CompositeOrder      $order,
        ?CompositeDuplicates $duplicates,
        array                $cases,
    ): static {
        if ($cases === []) {
            throw new InvalidArgumentException('A InspectionPlan requires at least one case');
        }

        foreach ($cases as $case) {
            if (!$case instanceof MechanicalCheck && !$case instanceof VisualCheck) {
                throw new InvalidArgumentException('Unsupported InspectionPlan case');
            }
        }

        return new self(
            $order      ?? CompositeOrder::Sensitive,
            $duplicates ?? CompositeDuplicates::Preserve,
            ...$cases,
        );
    }

    public function requiredCount(MechanicalCheck|VisualCheck $check): int {
        $count = 0;

        foreach ($this as $required) {
            if ($required === $check) {
                $count++;
            }
        }

        return $count;
    }

    /** @return list<UnitEnum> */
    public function missingChecks(UnitEnum ...$performed): array {
        $remaining = $this->unwrap();

        foreach ($performed as $check) {
            $index = array_search($check, $remaining, true);

            if ($index !== false) {
                unset($remaining[$index]);
            }
        }

        return array_values($remaining);
    }

    public function assess(UnitEnum ...$performed): InspectionResult {
        $actual = EnumComposite::as($this->order())->of(...$performed);

        return match (true) {
            !$this->hasAll(...$actual->unwrap()) => InspectionResult::UnexpectedChecks,
            $this->equals($actual)               => InspectionResult::Complete,
            $this->equalsIgnoringOrder($actual)  => InspectionResult::WrongSequence,
            default                             => InspectionResult::MissingChecks,
        };
    }
}

$pressureTestProcedure = InspectionPlan::of(
    MechanicalCheck::Pressure,
    VisualCheck::Leak,
    MechanicalCheck::Pressure,
);

// Aggregate independent routine requirements from two checklists.
$equipmentChecks = [MechanicalCheck::Torque, VisualCheck::Surface];
$worksiteChecks  = [VisualCheck::Leak, VisualCheck::Surface];

$routineInspection = InspectionPlan::as(
    CompositeOrder::Insensitive,
    CompositeDuplicates::Remove,
)->of(...$equipmentChecks, ...$worksiteChecks);

$spotInspection = InspectionPlan::as(
    CompositeOrder::Insensitive,
    CompositeDuplicates::Reject,
)->of(MechanicalCheck::Pressure, VisualCheck::Surface);

assert($pressureTestProcedure->requiredCount(MechanicalCheck::Pressure) === 2);
assert($pressureTestProcedure->requiredCount(VisualCheck::Surface) === 0);
assert($pressureTestProcedure->missingChecks(MechanicalCheck::Pressure, VisualCheck::Leak) === [
    MechanicalCheck::Pressure,
]);
assert($pressureTestProcedure->assess(MechanicalCheck::Pressure, VisualCheck::Leak) === InspectionResult::MissingChecks);
assert($pressureTestProcedure->assess(
    MechanicalCheck::Pressure, VisualCheck::Leak, MechanicalCheck::Pressure,
) === InspectionResult::Complete);
assert($pressureTestProcedure->assess(
    VisualCheck::Leak, MechanicalCheck::Pressure, MechanicalCheck::Pressure,
) === InspectionResult::WrongSequence);
assert($pressureTestProcedure->assess(
    MechanicalCheck::Pressure, MechanicalCheck::Pressure, MechanicalCheck::Pressure,
) === InspectionResult::UnexpectedChecks);

// Missing checks are a projection, not proof of a valid inspection history.
assert($pressureTestProcedure->missingChecks(VisualCheck::Surface) === $pressureTestProcedure->unwrap());
assert($pressureTestProcedure->assess(VisualCheck::Surface) === InspectionResult::UnexpectedChecks);

assert($routineInspection->requiredCount(VisualCheck::Surface) === 1);
assert($routineInspection->assess(
    VisualCheck::Leak, VisualCheck::Surface, MechanicalCheck::Torque,
) === InspectionResult::Complete);
assert($routineInspection->assess(
    VisualCheck::Leak, VisualCheck::Surface, MechanicalCheck::Torque, VisualCheck::Surface,
) === InspectionResult::UnexpectedChecks);
assert($spotInspection->assess(VisualCheck::Surface, MechanicalCheck::Pressure) === InspectionResult::Complete);

$reorderedRoutine = InspectionPlan::as(CompositeOrder::Insensitive)->of(
    VisualCheck::Leak, MechanicalCheck::Torque, VisualCheck::Surface,
);

assert($routineInspection->equals($reorderedRoutine));
assert(!$routineInspection->equalsExactly($reorderedRoutine));
assert($routineInspection->equalsIgnoringOrder($reorderedRoutine));
assert($spotInspection->assess() === InspectionResult::MissingChecks);
assert($spotInspection->assess(InspectionResult::Complete) === InspectionResult::UnexpectedChecks);

try {
    InspectionPlan::of(InspectionResult::Complete);
    throw new LogicException('Expected unsupported case rejection');
} catch (InvalidArgumentException) {
    // The domain vocabulary is narrower than UnitEnum.
}

try {
    InspectionPlan::of();
    throw new LogicException('Expected empty definition rejection');
} catch (InvalidArgumentException) {
    // This domain requires a nonempty definition.
}

try {
    InspectionPlan::as(duplicates: CompositeDuplicates::Reject)->of(MechanicalCheck::Pressure, MechanicalCheck::Pressure);
    throw new LogicException('Expected duplicate rejection');
} catch (InvalidArgumentException) {
    // Reject is a construction constraint, not a normalization step.
}
