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

enum Authority {
    case Manager;
    case Director;
    case Executive;
}

enum Department {
    case Finance;
    case Legal;
    case Security;
}

enum ApprovalResult {
    case Approved;
    case MissingApprovals;
    case WrongSequence;
    case UnexpectedApproval;
}

// A definition of required approval events, not an authorization system.
// Actor identity, evidence and phase-specific permissions are external.
final readonly class ApprovalFlow extends EnumComposite {
    use InheritedCompositeFactories;

    /** @param list<UnitEnum> $cases */
    protected static function createComposite(
        ?CompositeOrder      $order,
        ?CompositeDuplicates $duplicates,
        array                $cases,
    ): static {
        if ($cases === []) {
            throw new InvalidArgumentException('A ApprovalFlow requires at least one case');
        }

        foreach ($cases as $case) {
            if (!$case instanceof Authority && !$case instanceof Department) {
                throw new InvalidArgumentException('Unsupported ApprovalFlow case');
            }
        }

        return new self(
            $order      ?? CompositeOrder::Sensitive,
            $duplicates ?? CompositeDuplicates::Preserve,
            ...$cases,
        );
    }

    public function assess(UnitEnum ...$approved): ApprovalResult {
        // Actual events are never deduplicated, even for merged requirements.
        $actual = EnumComposite::as($this->order())->of(...$approved);

        return match (true) {
            !$this->hasAll(...$actual->unwrap()) => ApprovalResult::UnexpectedApproval,
            $this->equals($actual)               => ApprovalResult::Approved,
            $this->equalsIgnoringOrder($actual)  => ApprovalResult::WrongSequence,
            default                             => ApprovalResult::MissingApprovals,
        };
    }

    public function isApproved(UnitEnum ...$approved): bool {
        return $this->assess(...$approved) === ApprovalResult::Approved;
    }
}

$contractApproval = ApprovalFlow::of(
    Authority::Director,
    Department::Legal,
    Department::Finance,
    Authority::Director,
);

$departmentalApproval = ApprovalFlow::as(
    CompositeOrder::Insensitive,
    CompositeDuplicates::Remove,
)->of(
    Department::Legal,
    Department::Finance,
    Department::Finance,
    Department::Security,
);

$expenseApproval = ApprovalFlow::as(
    CompositeOrder::Sensitive,
    CompositeDuplicates::Reject,
)->of(
    Authority::Manager,
    Department::Finance,
);

// The contract requires director approval both before and after review.
assert($contractApproval->isApproved(
    Authority::Director, Department::Legal, Department::Finance, Authority::Director,
));
assert($contractApproval->assess(
    Authority::Director, Department::Legal, Department::Finance,
) === ApprovalResult::MissingApprovals);
assert($contractApproval->assess(
    Department::Legal, Authority::Director, Department::Finance, Authority::Director,
) === ApprovalResult::WrongSequence);
assert($contractApproval->assess(
    Authority::Director, Department::Legal, Department::Finance, Authority::Director, Authority::Director,
) === ApprovalResult::UnexpectedApproval);

// Duplicate requirements from independent sources merge into one obligation.
assert(count($departmentalApproval) === 3);
assert($departmentalApproval->isApproved(
    Department::Security, Department::Finance, Department::Legal,
));
assert($departmentalApproval->assess(
    Department::Security, Department::Finance, Department::Legal, Department::Finance,
) === ApprovalResult::UnexpectedApproval);

$otherDepartmental = ApprovalFlow::as(CompositeOrder::Insensitive)->of(
    Department::Finance, Department::Security, Department::Legal,
);

assert($departmentalApproval !== $otherDepartmental);
assert($departmentalApproval->equals($otherDepartmental));
assert(!$departmentalApproval->equalsExactly($otherDepartmental));
assert($expenseApproval->isApproved(Authority::Manager, Department::Finance));
assert($expenseApproval->assess(Department::Finance, Authority::Manager) === ApprovalResult::WrongSequence);
assert($expenseApproval->assess() === ApprovalResult::MissingApprovals);
assert($expenseApproval->assess(CompositeOrder::Sensitive) === ApprovalResult::UnexpectedApproval);

// Compare the same definition under another comparison policy.
$independentContract = ApprovalFlow::as(CompositeOrder::Insensitive)->of(...$contractApproval->unwrap());

assert(!$contractApproval->equals($independentContract));
assert($contractApproval->equalsExactly($independentContract));
assert($independentContract->isApproved(
    Department::Finance, Authority::Director, Authority::Director, Department::Legal,
));

try {
    ApprovalFlow::of(ApprovalResult::Approved);
    throw new LogicException('Expected unsupported case rejection');
} catch (InvalidArgumentException) {
    // The domain vocabulary is narrower than UnitEnum.
}

try {
    ApprovalFlow::of();
    throw new LogicException('Expected empty definition rejection');
} catch (InvalidArgumentException) {
    // This domain requires a nonempty definition.
}

try {
    ApprovalFlow::as(duplicates: CompositeDuplicates::Reject)->of(Authority::Manager, Authority::Manager);
    throw new LogicException('Expected duplicate rejection');
} catch (InvalidArgumentException) {
    // Reject is a construction constraint, not a normalization step.
}
