<?php

declare(strict_types=1);

namespace EnumExStaticAnalysisComposite;

use InvalidArgumentException;
use Notonza\PhpEnumEx\Extension\Composite\CompositeDuplicates;
use Notonza\PhpEnumEx\Extension\Composite\CompositeOrder;
use Notonza\PhpEnumEx\Extension\Composite\EnumComposite;
use Notonza\PhpEnumEx\Extension\Composite\EnumCompositeBuilder;
use Notonza\PhpEnumEx\Extension\Composite\InheritedCompositeFactories;
use UnitEnum;
use function PHPStan\Testing\assertType;

enum Status {
    case Paid;
}

enum Role {
    case Admin;
}

final readonly class Policy extends EnumComposite {

    public function __construct(
        public Status $status,
        public Role   $role,
    ) {
        parent::__construct(
            CompositeOrder::Insensitive,
            CompositeDuplicates::Reject,
            $status,
            $role,
        );
    }
}

final readonly class InheritedPolicy extends EnumComposite {
    use InheritedCompositeFactories;

    public function __construct(
        public Status $status,
        public Role   $role,
    ) {
        parent::__construct(
            CompositeOrder::Insensitive,
            CompositeDuplicates::Reject,
            $status,
            $role,
        );
    }

    /** @return EnumCompositeBuilder<static> */
    public static function as(
        CompositeOrder      $order = CompositeOrder::Insensitive,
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
        if ($order !== CompositeOrder::Insensitive || $duplicates !== CompositeDuplicates::Reject) {
            throw new InvalidArgumentException('Incompatible policies');
        }

        if (count($cases) !== 2) {
            throw new InvalidArgumentException('Expected two cases');
        }

        [$status, $role] = $cases;

        if (!$status instanceof Status || !$role instanceof Role) {
            throw new InvalidArgumentException('Expected status and role');
        }

        return new self($status, $role);
    }
}

/** @phpstan-consistent-constructor */
readonly class CompositeFamily extends EnumComposite {
    use InheritedCompositeFactories;

    public function __construct(
        CompositeOrder      $order,
        CompositeDuplicates $duplicates,
        UnitEnum         ...$cases,
    ) {
        parent::__construct($order, $duplicates, ...$cases);
    }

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
        return new static(
            $order,
            $duplicates,
            ...$cases,
        );
    }
}

final readonly class FamilyChild extends CompositeFamily {}

$standard = EnumComposite::of(Status::Paid, Role::Admin);
$builder = EnumComposite::as(CompositeOrder::Insensitive);
$custom = new Policy(Status::Paid, Role::Admin);

assertType('Notonza\PhpEnumEx\Extension\Composite\EnumComposite', $standard);
assertType('Notonza\PhpEnumEx\Extension\Composite\EnumCompositeBuilder<Notonza\PhpEnumEx\Extension\Composite\EnumComposite>', $builder);
assertType('Notonza\PhpEnumEx\Extension\Composite\EnumComposite', $builder->of(Status::Paid, Role::Admin));
assertType('Notonza\PhpEnumEx\Extension\Composite\EnumComposite', Policy::of(Status::Paid, Role::Admin));
assertType('Notonza\PhpEnumEx\Extension\Composite\EnumComposite', Policy::as()->of(Status::Paid, Role::Admin));

assertType('list<UnitEnum>', $standard->unwrap());
assertType('UnitEnum', $standard->at(0));
assertType('ArrayIterator<int, UnitEnum>', $standard->getIterator());
assertType('Notonza\PhpEnumEx\Extension\Composite\CompositeOrder', $standard->orderPolicy());
assertType('Notonza\PhpEnumEx\Extension\Composite\CompositeDuplicates', $standard->duplicatesPolicy());

foreach ($standard as $index => $case) {
    assertType('int', $index);
    assertType('UnitEnum', $case);
}

assertType('EnumExStaticAnalysisComposite\Status', $custom->status);
assertType('EnumExStaticAnalysisComposite\Role', $custom->role);
assertType('bool', $custom->equals($standard));

$inherited = InheritedPolicy::of(Status::Paid, Role::Admin);
$inheritedBuilder = InheritedPolicy::as(CompositeOrder::Insensitive, CompositeDuplicates::Reject);
$inheritedBuilt = $inheritedBuilder->of(Status::Paid, Role::Admin);

assertType('EnumExStaticAnalysisComposite\InheritedPolicy', $inherited);
assertType('Notonza\PhpEnumEx\Extension\Composite\EnumCompositeBuilder<EnumExStaticAnalysisComposite\InheritedPolicy>', $inheritedBuilder);
assertType('EnumExStaticAnalysisComposite\InheritedPolicy', $inheritedBuilt);
assertType('EnumExStaticAnalysisComposite\Status', $inheritedBuilt->status);
assertType('EnumExStaticAnalysisComposite\Role', $inherited->role);

$familyBuilder = CompositeFamily::as();
$childBuilder  = FamilyChild::as();

assertType('EnumExStaticAnalysisComposite\CompositeFamily', CompositeFamily::of(Status::Paid));
assertType('Notonza\PhpEnumEx\Extension\Composite\EnumCompositeBuilder<EnumExStaticAnalysisComposite\CompositeFamily>', $familyBuilder);
assertType('EnumExStaticAnalysisComposite\CompositeFamily', $familyBuilder->of(Status::Paid));
assertType('EnumExStaticAnalysisComposite\FamilyChild', FamilyChild::of(Status::Paid));
assertType('Notonza\PhpEnumEx\Extension\Composite\EnumCompositeBuilder<EnumExStaticAnalysisComposite\FamilyChild>', $childBuilder);
assertType('EnumExStaticAnalysisComposite\FamilyChild', $childBuilder->of(Status::Paid));
