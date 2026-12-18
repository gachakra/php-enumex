<?php

declare(strict_types=1);

namespace Tests\NativeExtension;

use InvalidArgumentException;
use LogicException;
use Notonza\PhpEnumEx\Extension\Composite\CompositeDuplicates;
use Notonza\PhpEnumEx\Extension\Composite\CompositeOrder;
use Notonza\PhpEnumEx\Extension\Composite\EnumComposite;
use Notonza\PhpEnumEx\Extension\Composite\EnumCompositeBuilder;
use Notonza\PhpEnumEx\Extension\Composite\InheritedCompositeFactories;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TypeError;
use UnitEnum;

enum DispatchPayment {
    case Paid;
    case Pending;
}

enum DispatchStock {
    case Reserved;
    case Pending;
}

enum DispatchShipment {
    case Pending;
    case Shipped;
}

final readonly class DispatchState extends EnumComposite {
    use InheritedCompositeFactories;

    public function __construct(
        public DispatchPayment  $payment,
        public DispatchStock    $stock,
        public DispatchShipment $shipment,
    ) {
        parent::__construct(
            CompositeOrder::Insensitive,
            CompositeDuplicates::Reject,
            $payment,
            $stock,
            $shipment,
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
            throw new InvalidArgumentException('DispatchState requires Insensitive + Reject');
        }

        if (count($cases) !== 3) {
            throw new InvalidArgumentException('DispatchState requires exactly three cases');
        }

        [$payment, $stock, $shipment] = $cases;

        if (!$payment instanceof DispatchPayment
            || !$stock instanceof DispatchStock
            || !$shipment instanceof DispatchShipment) {
            throw new InvalidArgumentException('DispatchState requires payment, stock and shipment in that order');
        }

        return new self($payment, $stock, $shipment);
    }

    public function label(): string {
        return match ([$this->payment, $this->stock, $this->shipment]) {
            [DispatchPayment::Paid, DispatchStock::Reserved, DispatchShipment::Pending] => 'Ready to ship',
            default                                                                     => 'Requires attention',
        };
    }
}

readonly class ConfigurableComposite extends EnumComposite {
    use InheritedCompositeFactories;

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

final readonly class SpecializedComposite extends ConfigurableComposite {}

final readonly class PaymentComposite extends ConfigurableComposite {

    public function __construct(public DispatchPayment $payment) {
        parent::__construct(CompositeOrder::Sensitive, CompositeDuplicates::Reject, $payment);
    }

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
        if ($order !== CompositeOrder::Sensitive || $duplicates !== CompositeDuplicates::Reject) {
            throw new InvalidArgumentException('PaymentComposite requires Sensitive + Reject');
        }

        if (count($cases) !== 1 || !$cases[0] instanceof DispatchPayment) {
            throw new InvalidArgumentException('Expected one payment case');
        }

        return new self($cases[0]);
    }
}

final readonly class UninitializedComposite extends EnumComposite {
    use InheritedCompositeFactories;

    public function __construct() {}

    /** @param list<UnitEnum> $cases */
    protected static function createComposite(
        CompositeOrder      $order,
        CompositeDuplicates $duplicates,
        array               $cases,
    ): static {
        return new self();
    }
}

final class InheritedCompositeFactoriesTest extends TestCase {

    public function testDirectAndBuilderConstruction(): void {
        $payment  = DispatchPayment::Paid;
        $stock    = DispatchStock::Reserved;
        $shipment = DispatchShipment::Pending;

        $direct = DispatchState::of($payment, $stock, $shipment);
        $builder = DispatchState::as(CompositeOrder::Insensitive, CompositeDuplicates::Reject);
        $built = $builder->of($payment, $stock, $shipment);
        $other = $builder->of($payment, $stock, DispatchShipment::Shipped);

        $this->assertSame(DispatchState::class, $direct::class);
        $this->assertSame(DispatchState::class, $built::class);
        $this->assertSame(DispatchState::class, $other::class);
        $this->assertSame('Ready to ship', $direct->label());
        $this->assertSame($payment, $direct->payment);
        $this->assertSame($stock, $direct->stock);
        $this->assertSame($shipment, $direct->shipment);
        $this->assertSame([$payment, $stock, $shipment], $direct->unwrap());
        $this->assertSame(CompositeOrder::Insensitive, $direct->orderPolicy());
        $this->assertNotSame($direct, $built);
        $this->assertTrue($direct->equals($built));
        $this->assertTrue($built->equals($direct));
        $this->assertFalse($direct->equals($other));
        $this->assertSame([$payment, $stock, $shipment], $built->unwrap());
        $this->assertTrue($direct->equals(DispatchState::as()->of($payment, $stock, $shipment)));
        $this->assertTrue($direct->equals(DispatchState::as(duplicates: CompositeDuplicates::Reject)->of($payment, $stock, $shipment)));
        $this->assertTrue($direct->equals(DispatchState::as(order: CompositeOrder::Insensitive)->of($payment, $stock, $shipment)));
        $this->assertSame(CompositeDuplicates::Reject, $direct->duplicatesPolicy());
        $this->assertSame(CompositeDuplicates::Reject, $built->duplicatesPolicy());

        $standard = EnumComposite::as(CompositeOrder::Insensitive)->of($shipment, $stock, $payment);
        $this->assertSame(EnumComposite::class, $standard::class);
        $this->assertTrue($direct->equals($standard));
        $this->assertFalse($direct->equalsExactly($standard));
    }

    public function testFurtherDerivedFactoryAndBuilderBinding(): void {
        $a = DispatchPayment::Paid;
        $b = DispatchStock::Reserved;

        $parentBuilder = ConfigurableComposite::as(CompositeOrder::Sensitive, CompositeDuplicates::Preserve);
        $childBuilder  = SpecializedComposite::as(CompositeOrder::Insensitive, CompositeDuplicates::Remove);
        $direct        = SpecializedComposite::of($a, $b, $a);
        $first         = $childBuilder->of($a, $b, $a);
        $parent        = $parentBuilder->of($a, $b, $a);
        $second        = $childBuilder->of($b, $a, $b);

        $this->assertSame(SpecializedComposite::class, $direct::class);
        $this->assertSame(SpecializedComposite::class, $first::class);
        $this->assertSame(ConfigurableComposite::class, $parent::class);
        $this->assertSame(SpecializedComposite::class, $second::class);
        $this->assertTrue($direct->equals($first));
        $this->assertSame(CompositeDuplicates::Remove, $direct->duplicatesPolicy());
        $this->assertSame(CompositeDuplicates::Preserve, $parent->duplicatesPolicy());
        $this->assertSame(CompositeDuplicates::Remove, $second->duplicatesPolicy());
        $this->assertSame([$a, $b], $first->unwrap());
        $this->assertSame([$a, $b, $a], $parent->unwrap());
        $this->assertSame([$b, $a], $second->unwrap());
        $this->assertSame(CompositeOrder::Sensitive, $parent->orderPolicy());
        $this->assertSame(CompositeOrder::Insensitive, $second->orderPolicy());
        $this->assertNotSame($first, $second);
    }

    public function testFurtherDerivedClassWithOwnConstructionHook(): void {
        $direct  = PaymentComposite::of(DispatchPayment::Paid);
        $builder = PaymentComposite::as(CompositeOrder::Sensitive, CompositeDuplicates::Reject);
        $built   = $builder->of(DispatchPayment::Pending);

        $this->assertSame(PaymentComposite::class, $direct::class);
        $this->assertSame(PaymentComposite::class, $built::class);
        $this->assertSame(DispatchPayment::Paid, $direct->payment);
        $this->assertSame(DispatchPayment::Pending, $built->payment);
        $this->assertSame([DispatchPayment::Pending], $built->unwrap());
        $this->assertSame(CompositeOrder::Sensitive, $built->orderPolicy());
        $this->assertSame(CompositeDuplicates::Reject, $built->duplicatesPolicy());
        $this->assertTrue($direct->equals(PaymentComposite::as()->of(DispatchPayment::Paid)));

        $this->expectException(InvalidArgumentException::class);
        $builder->of(DispatchStock::Reserved);
    }

    #[DataProvider('factoryEntryPoints')]
    public function testRejectsUninitializedHookResult(bool $builder): void {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('must call parent::__construct()');

        if ($builder) {
            UninitializedComposite::as()->of(DispatchPayment::Paid);
        } else {
            UninitializedComposite::of(DispatchPayment::Paid);
        }
    }

    public static function factoryEntryPoints(): iterable {
        yield 'direct' => [false];
        yield 'builder' => [true];
    }

    public function testNamedVariadicKeysAreNotDomainRoles(): void {
        $direct = DispatchState::of(
            arbitrary: DispatchPayment::Paid,
            names: DispatchStock::Reserved,
            here: DispatchShipment::Pending,
        );

        $built = DispatchState::as()->of(
            payment: DispatchPayment::Paid,
            stock: DispatchStock::Reserved,
            shipment: DispatchShipment::Pending,
        );

        $this->assertTrue($direct->equalsExactly($built));
    }

    #[DataProvider('invalidCases')]
    public function testInvalidCases(array $cases, bool $builder): void {
        $this->expectException(InvalidArgumentException::class);

        if ($builder) {
            DispatchState::as()->of(...$cases);
        } else {
            DispatchState::of(...$cases);
        }
    }

    public static function invalidCases(): iterable {
        $invalid = [
            'empty' => [],
            'too few' => [DispatchPayment::Paid, DispatchStock::Reserved],
            'too many' => [DispatchPayment::Paid, DispatchStock::Reserved, DispatchShipment::Pending, DispatchShipment::Shipped],
            'wrong order' => [DispatchShipment::Pending, DispatchStock::Reserved, DispatchPayment::Paid],
            'same case name, wrong enum' => [DispatchStock::Pending, DispatchStock::Reserved, DispatchShipment::Pending],
            'repeated case' => [DispatchPayment::Paid, DispatchStock::Reserved, DispatchStock::Reserved],
        ];

        foreach ($invalid as $label => $cases) {
            yield $label . ' direct' => [$cases, false];
            yield $label . ' builder' => [$cases, true];
        }
    }

    #[DataProvider('conflictingPolicies')]
    public function testExplicitPolicyConflict(CompositeOrder $order, CompositeDuplicates $duplicates): void {
        $builder = DispatchState::as($order, $duplicates);
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('DispatchState requires Insensitive + Reject');

        $builder->of(DispatchPayment::Paid, DispatchStock::Reserved, DispatchShipment::Pending);
    }

    public static function conflictingPolicies(): iterable {
        yield 'explicit standard order default' => [CompositeOrder::Sensitive, CompositeDuplicates::Reject];
        yield 'explicit standard duplicate default' => [CompositeOrder::Insensitive, CompositeDuplicates::Preserve];
        yield 'remove rather than reject' => [CompositeOrder::Insensitive, CompositeDuplicates::Remove];
    }

    public function testDefaultPoliciesAreNonNullable(): void {
        $this->expectException(TypeError::class);
        ConfigurableComposite::as(null);
    }

    public function testDuplicatePolicyIsNonNullable(): void {
        $this->expectException(TypeError::class);
        ConfigurableComposite::as(duplicates: null);
    }

    public function testConfigurablePoliciesAndSubclassDefaults(): void {
        $a = DispatchPayment::Paid;
        $b = DispatchStock::Reserved;

        $default = ConfigurableComposite::of($a, $b, $a);
        $this->assertSame(ConfigurableComposite::class, $default::class);
        $this->assertSame(CompositeOrder::Insensitive, $default->orderPolicy());
        $this->assertSame(CompositeDuplicates::Remove, $default->duplicatesPolicy());
        $this->assertTrue($default->equals(ConfigurableComposite::as()->of($a, $b, $a)));
        $this->assertSame([$a, $b], $default->unwrap());

        $preserved = ConfigurableComposite::as(
            CompositeOrder::Sensitive,
            CompositeDuplicates::Preserve,
        )->of($a, $b, $a);
        $this->assertSame(ConfigurableComposite::class, $preserved::class);
        $this->assertSame(CompositeOrder::Sensitive, $preserved->orderPolicy());
        $this->assertSame([$a, $b, $a], $preserved->unwrap());

        $removed = ConfigurableComposite::as(duplicates: CompositeDuplicates::Remove)->of($a, $b, $a);
        $this->assertTrue($default->equals($removed));

        $this->expectException(InvalidArgumentException::class);
        ConfigurableComposite::as(duplicates: CompositeDuplicates::Reject)->of($a, $b, $a);
    }
}
