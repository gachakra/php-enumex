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
use Notonza\PhpEnumEx\Extension\Composite\EnumCompositeBuilder;
use Notonza\PhpEnumEx\Extension\Composite\InheritedCompositeFactories;
use UnitEnum;

enum IdentityCheck {
    case Email;
    case Phone;
    case Document;
}

enum AccountCheck {
    case Ownership;
    case Eligibility;
}

enum VerificationStatus {
    case NotStarted;
    case InProgress;
    case Completed;
    case InvalidSequence;
    case UnexpectedCheck;
}

// A plan of required check events, not evidence of identity or authorization.
// Ordered progress is a prefix; independent progress is multiset containment.
final readonly class VerificationPlan extends EnumComposite {
    use InheritedCompositeFactories;

    /** @return EnumCompositeBuilder<static> */
    public static function as(
        CompositeOrder      $order = CompositeOrder::Sensitive,
        CompositeDuplicates $duplicates = CompositeDuplicates::Reject,
    ): EnumCompositeBuilder {
        return self::createCompositeBuilder($order, $duplicates);
    }

    /** @param list<UnitEnum> $cases */
    protected static function createComposite(
        CompositeOrder      $order,
        CompositeDuplicates $duplicates,
        array               $cases,
    ): static {
        if ($cases === []) {
            throw new InvalidArgumentException('A VerificationPlan requires at least one case');
        }

        foreach ($cases as $case) {
            if (!$case instanceof IdentityCheck && !$case instanceof AccountCheck) {
                throw new InvalidArgumentException('Unsupported VerificationPlan case');
            }
        }

        return new self(
            $order,
            $duplicates,
            ...$cases,
        );
    }

    public function status(UnitEnum ...$verified): VerificationStatus {
        $actual = EnumComposite::as($this->orderPolicy())->of(...$verified);

        return match (true) {
            !$this->hasAll(...$actual->unwrap())
                => VerificationStatus::UnexpectedCheck,

            $this->orderPolicy() === CompositeOrder::Sensitive
                && array_slice($this->unwrap(), 0, count($actual)) !== $actual->unwrap()
                => VerificationStatus::InvalidSequence,

            $this->equals($actual) => VerificationStatus::Completed,
            $actual->isEmpty()     => VerificationStatus::NotStarted,
            default                => VerificationStatus::InProgress,
        };
    }

    /** @return list<UnitEnum> */
    public function remaining(UnitEnum ...$verified): array {
        $status = $this->status(...$verified);

        if ($status === VerificationStatus::InvalidSequence || $status === VerificationStatus::UnexpectedCheck) {
            throw new DomainException('Cannot calculate progress for invalid verification history');
        }

        $remaining = $this->unwrap();

        foreach ($verified as $check) {
            $index = array_search($check, $remaining, true);

            if ($index === false) {
                throw new LogicException('Unexpected missing occurrence after history validation');
            }

            unset($remaining[$index]);
        }

        return array_values($remaining);
    }

    /** @return list<UnitEnum> */
    public function nextChecks(UnitEnum ...$verified): array {
        $remaining = $this->remaining(...$verified);

        return match ($this->orderPolicy()) {
            CompositeOrder::Sensitive   => array_slice($remaining, 0, 1),
            CompositeOrder::Insensitive => EnumComposite::as(
                duplicates: CompositeDuplicates::Remove,
            )->of(...$remaining)->unwrap(),
        };
    }

    public function progress(UnitEnum ...$verified): float {
        return 1.0 - count($this->remaining(...$verified)) / count($this);
    }
}

$requiredChecks = [IdentityCheck::Email, IdentityCheck::Document, AccountCheck::Ownership];

$newCustomerVerification = VerificationPlan::of(...$requiredChecks);

$existingCustomerVerification = VerificationPlan::as(
    CompositeOrder::Insensitive,
    CompositeDuplicates::Reject,
)->of(...$requiredChecks);

$accountTransferVerification = VerificationPlan::as(
    CompositeOrder::Sensitive,
    CompositeDuplicates::Preserve,
)->of(AccountCheck::Ownership, IdentityCheck::Document, AccountCheck::Ownership);

assert($newCustomerVerification->status() === VerificationStatus::NotStarted);
assert($newCustomerVerification->progress() === 0.0);
assert($newCustomerVerification->nextChecks() === [IdentityCheck::Email]);
assert($newCustomerVerification->status(IdentityCheck::Email) === VerificationStatus::InProgress);
assert($newCustomerVerification->remaining(IdentityCheck::Email) === [
    IdentityCheck::Document, AccountCheck::Ownership,
]);
assert($newCustomerVerification->nextChecks(IdentityCheck::Email) === [IdentityCheck::Document]);
assert(abs($newCustomerVerification->progress(IdentityCheck::Email) - 1 / 3) < 0.000001);
assert($newCustomerVerification->status(IdentityCheck::Document) === VerificationStatus::InvalidSequence);
assert($newCustomerVerification->status(IdentityCheck::Email, IdentityCheck::Email) === VerificationStatus::UnexpectedCheck);
assert($newCustomerVerification->status(IdentityCheck::Phone) === VerificationStatus::UnexpectedCheck);
assert($newCustomerVerification->status(...$requiredChecks) === VerificationStatus::Completed);
assert($newCustomerVerification->progress(...$requiredChecks) === 1.0);
assert($newCustomerVerification->nextChecks(...$requiredChecks) === []);

assert($existingCustomerVerification->nextChecks() === $requiredChecks);
assert($existingCustomerVerification->status(AccountCheck::Ownership) === VerificationStatus::InProgress);
assert($existingCustomerVerification->remaining(AccountCheck::Ownership) === [
    IdentityCheck::Email, IdentityCheck::Document,
]);
assert($existingCustomerVerification->status(...array_reverse($requiredChecks)) === VerificationStatus::Completed);
assert($existingCustomerVerification->progress(...array_reverse($requiredChecks)) === 1.0);

assert(!$newCustomerVerification->equals($existingCustomerVerification));
assert($newCustomerVerification->equalsExactly($existingCustomerVerification));
assert($newCustomerVerification->equalsIgnoringOrder($existingCustomerVerification));

assert($accountTransferVerification->status(AccountCheck::Ownership, IdentityCheck::Document) === VerificationStatus::InProgress);
assert($accountTransferVerification->nextChecks(AccountCheck::Ownership, IdentityCheck::Document) === [AccountCheck::Ownership]);
assert($accountTransferVerification->status(
    AccountCheck::Ownership, IdentityCheck::Document, AccountCheck::Ownership,
) === VerificationStatus::Completed);

// For independent repeated checks, return each available check type only once.
$independentTransfer = VerificationPlan::as(
    CompositeOrder::Insensitive,
    CompositeDuplicates::Preserve,
)->of(...$accountTransferVerification->unwrap());

assert($independentTransfer->nextChecks() === [AccountCheck::Ownership, IdentityCheck::Document]);
assert($independentTransfer->remaining(AccountCheck::Ownership) === [IdentityCheck::Document, AccountCheck::Ownership]);
assert($independentTransfer->status(
    AccountCheck::Ownership, AccountCheck::Ownership, AccountCheck::Ownership,
) === VerificationStatus::UnexpectedCheck);

foreach ([[IdentityCheck::Document], [IdentityCheck::Phone]] as $invalidHistory) {
    try {
        $newCustomerVerification->progress(...$invalidHistory);
        throw new LogicException('Expected invalid history rejection');
    } catch (DomainException) {
        // An invalid history has no meaningful progress.
    }
}

assert($newCustomerVerification->status(VerificationStatus::Completed) === VerificationStatus::UnexpectedCheck);

try {
    VerificationPlan::of(VerificationStatus::Completed);
    throw new LogicException('Expected unsupported case rejection');
} catch (InvalidArgumentException) {
    // The domain vocabulary is narrower than UnitEnum.
}

try {
    VerificationPlan::of();
    throw new LogicException('Expected empty definition rejection');
} catch (InvalidArgumentException) {
    // This domain requires a nonempty definition.
}

try {
    VerificationPlan::as(duplicates: CompositeDuplicates::Reject)->of(AccountCheck::Ownership, AccountCheck::Ownership);
    throw new LogicException('Expected duplicate rejection');
} catch (InvalidArgumentException) {
    // Reject is a construction constraint, not a normalization step.
}
