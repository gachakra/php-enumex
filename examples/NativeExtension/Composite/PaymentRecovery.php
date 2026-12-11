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

enum PaymentResult {
    case Authorized;
    case Declined;
    case Timeout;
}

enum RecoveryAction {
    case Retry;
    case SwitchMethod;
}

enum RecoveryStatus {
    case AuthorizedInitially;
    case AuthorizedAfterRetry;
    case AuthorizedAfterSwitch;
    case AwaitingResult;
    case LastAttemptDeclined;
    case LastAttemptUnknown;
}

// One selected authorization history: result, action, result, and so on.
// It may end at an action or a result. An observed authorization ends the trace.
// A timeout leaves the actual transaction outcome unknown.
// This is not a payment executor, reconciliation process or retry policy.
final readonly class PaymentRecovery extends EnumComposite {
    use InheritedCompositeFactories;

    /** @param list<UnitEnum> $cases */
    protected static function createComposite(
        ?CompositeOrder      $order,
        ?CompositeDuplicates $duplicates,
        array                $cases,
    ): static {
        if (($order !== null && $order !== CompositeOrder::Sensitive)
            || ($duplicates !== null && $duplicates !== CompositeDuplicates::Preserve)) {
            throw new InvalidArgumentException('PaymentRecovery requires Sensitive + Preserve');
        }

        if ($cases === []) {
            throw new InvalidArgumentException('Expected an initial payment result');
        }

        $lastIndex = count($cases) - 1;

        foreach ($cases as $index => $case) {
            if ($index % 2 === 0 && !$case instanceof PaymentResult) {
                throw new InvalidArgumentException('Expected a payment result');
            }

            if ($index % 2 === 1 && !$case instanceof RecoveryAction) {
                throw new InvalidArgumentException('Expected a recovery action');
            }

            if ($case === PaymentResult::Authorized && $index !== $lastIndex) {
                throw new InvalidArgumentException('An observed authorization ends the trace');
            }
        }

        return new self(CompositeOrder::Sensitive, CompositeDuplicates::Preserve, ...$cases);
    }

    // Number of recorded results, not a count of financial transactions.
    public function resultCount(): int {
        $count = 0;

        foreach ($this as $event) {
            if ($event instanceof PaymentResult) {
                $count++;
            }
        }

        return $count;
    }

    public function recoveryStatus(): RecoveryStatus {
        $lastIndex = count($this) - 1;
        $last      = $this->at($lastIndex);

        if ($last instanceof RecoveryAction) {
            return RecoveryStatus::AwaitingResult;
        }

        return match ($last) {
            PaymentResult::Declined   => RecoveryStatus::LastAttemptDeclined,
            PaymentResult::Timeout    => RecoveryStatus::LastAttemptUnknown,
            PaymentResult::Authorized => $lastIndex === 0
                ? RecoveryStatus::AuthorizedInitially
                : match ($this->at($lastIndex - 1)) {
                    RecoveryAction::Retry        => RecoveryStatus::AuthorizedAfterRetry,
                    RecoveryAction::SwitchMethod => RecoveryStatus::AuthorizedAfterSwitch,
                },
        };
    }
}

$history = PaymentRecovery::as(
    CompositeOrder::Sensitive,
    CompositeDuplicates::Preserve,
);

$initialAuthorization = PaymentRecovery::of(PaymentResult::Authorized);

$retryAuthorization = $history->of(
    PaymentResult::Declined, RecoveryAction::Retry, PaymentResult::Authorized,
);

$alternativeAuthorization = $history->of(
    PaymentResult::Declined, RecoveryAction::SwitchMethod, PaymentResult::Authorized,
);

assert($initialAuthorization->recoveryStatus() === RecoveryStatus::AuthorizedInitially);
assert($retryAuthorization->recoveryStatus() === RecoveryStatus::AuthorizedAfterRetry);
assert($alternativeAuthorization->recoveryStatus() === RecoveryStatus::AuthorizedAfterSwitch);
assert($initialAuthorization->resultCount() === 1);
assert($retryAuthorization->resultCount() === 2);
assert(!$retryAuthorization->equals($alternativeAuthorization));

$retryThenSwitch = $history->of(
    PaymentResult::Declined, RecoveryAction::Retry,
    PaymentResult::Declined, RecoveryAction::SwitchMethod,
    PaymentResult::Authorized,
);

$switchThenRetry = $history->of(
    PaymentResult::Declined, RecoveryAction::SwitchMethod,
    PaymentResult::Declined, RecoveryAction::Retry,
    PaymentResult::Authorized,
);

assert($retryThenSwitch->recoveryStatus() === RecoveryStatus::AuthorizedAfterSwitch);
assert($switchThenRetry->recoveryStatus() === RecoveryStatus::AuthorizedAfterRetry);
assert(!$retryThenSwitch->equals($switchThenRetry));
assert($retryThenSwitch->equalsIgnoringOrder($switchThenRetry));
assert($retryThenSwitch->resultCount() === 3);
assert($retryThenSwitch->hasAll(PaymentResult::Declined, PaymentResult::Declined));
assert(!$retryThenSwitch->hasAll(
    PaymentResult::Declined, PaymentResult::Declined, PaymentResult::Declined,
));

$repeatedRetry = $history->of(
    PaymentResult::Declined, RecoveryAction::Retry,
    PaymentResult::Declined, RecoveryAction::Retry,
    PaymentResult::Declined,
);

assert($repeatedRetry->recoveryStatus() === RecoveryStatus::LastAttemptDeclined);
assert($repeatedRetry->hasAll(RecoveryAction::Retry, RecoveryAction::Retry));
assert($repeatedRetry->resultCount() === 3);

$pendingResult = $history->of(
    PaymentResult::Declined, RecoveryAction::SwitchMethod,
);

assert($pendingResult->recoveryStatus() === RecoveryStatus::AwaitingResult);
assert($pendingResult->resultCount() === 1);
assert(PaymentRecovery::of(PaymentResult::Timeout)->recoveryStatus() === RecoveryStatus::LastAttemptUnknown);

// This records an observed history; it does not recommend retrying after a timeout.
// Authorization of a later attempt does not resolve the earlier unknown outcome.
$observedAfterTimeout = $history->of(
    PaymentResult::Timeout, RecoveryAction::Retry, PaymentResult::Authorized,
);

assert($observedAfterTimeout->recoveryStatus() === RecoveryStatus::AuthorizedAfterRetry);
assert($observedAfterTimeout->has(PaymentResult::Timeout));
assert($observedAfterTimeout->resultCount() === 2);

foreach ([
    [],
    [RecoveryAction::Retry],
    [PaymentResult::Declined, PaymentResult::Authorized],
    [PaymentResult::Declined, RecoveryAction::Retry, RecoveryAction::SwitchMethod],
    [PaymentResult::Authorized, RecoveryAction::Retry],
    [PaymentResult::Declined, RecoveryAction::Retry, PaymentResult::Authorized, RecoveryAction::SwitchMethod],
    [RecoveryStatus::AwaitingResult],
] as $invalidHistory) {
    try {
        $history->of(...$invalidHistory);
        throw new LogicException('Expected malformed authorization history rejection');
    } catch (InvalidArgumentException) {
        // Invalid roles, adjacency, terminal result or vocabulary.
    }
}

foreach ([
    PaymentRecovery::as(CompositeOrder::Insensitive),
    PaymentRecovery::as(duplicates: CompositeDuplicates::Remove),
    PaymentRecovery::as(duplicates: CompositeDuplicates::Reject),
] as $factory) {
    try {
        $factory->of(PaymentResult::Declined);
        throw new LogicException('Expected incompatible history policy rejection');
    } catch (InvalidArgumentException) {
        // Repeated results and actions are meaningful observations.
    }
}
