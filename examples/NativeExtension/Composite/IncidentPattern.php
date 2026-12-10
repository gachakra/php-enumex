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

enum ApplicationSignal {
    case Timeout;
    case Error;
    case Healthy;
}

enum InfrastructureSignal {
    case HighLoad;
    case Restart;
}

enum IncidentObservation {
    case HealthyAfterRestart;
    case RepeatedTimeoutThenHealthy;
    case TimeoutRecurrence;
    case ErrorDuringHighLoadThenHealthy;
    case Unclassified;
}

// A selected observation trace, not an incident diagnosis or a causal model.
final readonly class IncidentPattern extends EnumComposite {
    use InheritedCompositeFactories;

    /** @param list<UnitEnum> $cases */
    protected static function createComposite(
        ?CompositeOrder      $order,
        ?CompositeDuplicates $duplicates,
        array                $cases,
    ): static {
        if (($order !== null && $order !== CompositeOrder::Sensitive)
            || ($duplicates !== null && $duplicates !== CompositeDuplicates::Preserve)) {
            throw new InvalidArgumentException('IncidentPattern requires Sensitive + Preserve');
        }

        foreach ($cases as $case) {
            if (!$case instanceof ApplicationSignal && !$case instanceof InfrastructureSignal) {
                throw new InvalidArgumentException('Unsupported incident signal');
            }
        }

        return new self(CompositeOrder::Sensitive, CompositeDuplicates::Preserve, ...$cases);
    }

    public function observation(): IncidentObservation {
        return match ($this->unwrap()) {
            [ApplicationSignal::Timeout, InfrastructureSignal::Restart, ApplicationSignal::Healthy]
                => IncidentObservation::HealthyAfterRestart,

            [ApplicationSignal::Timeout, ApplicationSignal::Timeout,
                InfrastructureSignal::Restart, ApplicationSignal::Healthy]
                => IncidentObservation::RepeatedTimeoutThenHealthy,

            [ApplicationSignal::Timeout, InfrastructureSignal::Restart,
                ApplicationSignal::Healthy, ApplicationSignal::Timeout]
                => IncidentObservation::TimeoutRecurrence,

            [InfrastructureSignal::HighLoad, ApplicationSignal::Error, ApplicationSignal::Healthy]
                => IncidentObservation::ErrorDuringHighLoadThenHealthy,

            default => IncidentObservation::Unclassified,
        };
    }

    // These projections intentionally lose temporal meaning.
    // They are ordinary composites, not IncidentPattern instances.
    public function signalProfile(): EnumComposite {
        return EnumComposite::as(
            CompositeOrder::Insensitive,
            CompositeDuplicates::Preserve,
        )->of(...$this->unwrap());
    }

    public function signalCoverage(): EnumComposite {
        return EnumComposite::as(
            CompositeOrder::Insensitive,
            CompositeDuplicates::Remove,
        )->of(...$this->unwrap());
    }
}

$recoveryTrace = IncidentPattern::of(
    ApplicationSignal::Timeout,
    InfrastructureSignal::Restart,
    ApplicationSignal::Healthy,
);

$observations = IncidentPattern::as(
    CompositeOrder::Sensitive,
    CompositeDuplicates::Preserve,
);

$repeatedTimeoutTrace = $observations->of(
    ApplicationSignal::Timeout,
    ApplicationSignal::Timeout,
    InfrastructureSignal::Restart,
    ApplicationSignal::Healthy,
);

$recurrenceTrace = $observations->of(
    ApplicationSignal::Timeout,
    InfrastructureSignal::Restart,
    ApplicationSignal::Healthy,
    ApplicationSignal::Timeout,
);

assert($recoveryTrace->observation() === IncidentObservation::HealthyAfterRestart);
assert($repeatedTimeoutTrace->observation() === IncidentObservation::RepeatedTimeoutThenHealthy);
assert($recurrenceTrace->observation() === IncidentObservation::TimeoutRecurrence);

assert(!$repeatedTimeoutTrace->equals($recurrenceTrace));
assert($repeatedTimeoutTrace->equalsIgnoringOrder($recurrenceTrace));

$repeatedTimeoutProfile = $repeatedTimeoutTrace->signalProfile();
$recurrenceProfile      = $recurrenceTrace->signalProfile();

assert($repeatedTimeoutProfile->equals($recurrenceProfile));
assert(!$repeatedTimeoutProfile->equalsExactly($recurrenceProfile));
assert(!$recurrenceTrace->equals($recurrenceProfile));
assert($recurrenceTrace->equalsExactly($recurrenceProfile));
assert($recurrenceProfile::class === EnumComposite::class);
assert($recurrenceProfile->hasAll(ApplicationSignal::Timeout, ApplicationSignal::Timeout));
assert(!$recurrenceProfile->hasAll(
    ApplicationSignal::Timeout, ApplicationSignal::Timeout, ApplicationSignal::Timeout,
));

$recoveryCoverage   = $recoveryTrace->signalCoverage();
$recurrenceCoverage = $recurrenceTrace->signalCoverage();

assert(!$recoveryTrace->signalProfile()->equals($recurrenceProfile));
assert($recoveryCoverage->equals($recurrenceCoverage));
assert($recurrenceCoverage->unwrap() === [
    ApplicationSignal::Timeout, InfrastructureSignal::Restart, ApplicationSignal::Healthy,
]);
assert(!$recurrenceCoverage->hasAll(ApplicationSignal::Timeout, ApplicationSignal::Timeout));
assert(count($recurrenceTrace) === 4);

// Exact classification does not silently interpret longer traces as known patterns.
$extendedTrace = $observations->of(
    InfrastructureSignal::HighLoad,
    ...$recoveryTrace->unwrap(),
);

assert($extendedTrace->observation() === IncidentObservation::Unclassified);
assert($extendedTrace->hasAll(...$recoveryTrace->unwrap()));
assert(IncidentPattern::of(
    InfrastructureSignal::HighLoad, ApplicationSignal::Error, ApplicationSignal::Healthy,
)->observation() === IncidentObservation::ErrorDuringHighLoadThenHealthy);

$emptyTrace = IncidentPattern::of();

assert($emptyTrace->observation() === IncidentObservation::Unclassified);
assert($emptyTrace->signalProfile()->isEmpty());
assert($emptyTrace->signalCoverage()->isEmpty());

foreach ([
    IncidentPattern::as(CompositeOrder::Insensitive),
    IncidentPattern::as(duplicates: CompositeDuplicates::Remove),
    IncidentPattern::as(duplicates: CompositeDuplicates::Reject),
] as $factory) {
    try {
        $factory->of(ApplicationSignal::Timeout);
        throw new LogicException('Expected incompatible trace policy rejection');
    } catch (InvalidArgumentException) {
        // Only explicit projections may discard temporal or multiplicity information.
    }
}

try {
    IncidentPattern::of(IncidentObservation::TimeoutRecurrence);
    throw new LogicException('Expected unsupported signal rejection');
} catch (InvalidArgumentException) {
    // A derived observation is not a source signal.
}
