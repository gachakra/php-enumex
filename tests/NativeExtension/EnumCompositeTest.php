<?php

declare(strict_types=1);

namespace Tests\NativeExtension;

use InvalidArgumentException;
use LogicException;
use Notonza\PhpEnumEx\Extension\Composite\CompositeDuplicates;
use Notonza\PhpEnumEx\Extension\Composite\CompositeOrder;
use Notonza\PhpEnumEx\Extension\Composite\EnumComposite;
use OutOfBoundsException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TypeError;

enum CompositeCountry {
    case Japan;
    case France;
}

enum CompositeStatus: string {
    case Paid = 'paid';
}

enum CompositeOtherStatus: string {
    case Paid = 'paid';
}

enum CompositeNumber: int {
    case Paid = 1;
}

final readonly class CompositeRoute extends EnumComposite {

    public function __construct(
        public CompositeCountry $origin,
        public CompositeCountry $destination,
    ) {
        parent::__construct(
            CompositeOrder::Sensitive,
            CompositeDuplicates::Preserve,
            $origin,
            $destination,
        );
    }
}

final class EnumCompositeTest extends TestCase {

    public function testDefaultAndAccess(): void {
        $cases = [CompositeCountry::Japan, CompositeCountry::France, CompositeCountry::Japan];
        $composite = EnumComposite::of(...$cases);

        $this->assertSame($cases, $composite->unwrap());
        $this->assertSame($cases, iterator_to_array($composite));
        $this->assertCount(3, $composite);
        $this->assertSame(CompositeCountry::France, $composite->at(1));
        $this->assertSame(CompositeOrder::Sensitive, $composite->orderPolicy());
        $this->assertSame(CompositeDuplicates::Preserve, $composite->duplicatesPolicy());
        $this->assertSame($composite->orderPolicy(), $composite->order());
        $this->assertTrue($composite->equals(EnumComposite::as()->of(...$cases)));
        $this->assertNotSame($composite, EnumComposite::of(...$cases));
        $copy = $composite->unwrap();
        $copy[0] = CompositeCountry::France;
        $this->assertSame($cases, $composite->unwrap());
    }

    #[DataProvider('policies')]
    public function testAllConstructionPolicies(CompositeOrder $order, CompositeDuplicates $duplicates): void {
        $builder = EnumComposite::as($order, $duplicates);
        $a = CompositeCountry::Japan;
        $b = CompositeCountry::France;

        $unique = $builder->of($a, $b);
        $reverse = $builder->of($b, $a);
        $this->assertSame([$a, $b], $unique->unwrap());
        $this->assertSame([$b, $a], $reverse->unwrap());
        $this->assertSame($order, $unique->orderPolicy());
        $this->assertSame($duplicates, $unique->duplicatesPolicy());
        $this->assertSame($duplicates, $reverse->duplicatesPolicy());
        $this->assertSame($order, $builder->of()->orderPolicy());
        $this->assertSame($duplicates, $builder->of()->duplicatesPolicy());
        $this->assertFalse($unique->equalsExactly($reverse));
        $this->assertTrue($unique->equalsIgnoringOrder($reverse));
        $this->assertSame($order === CompositeOrder::Insensitive, $unique->equals($reverse));
        $this->assertSame($unique->equals($reverse), $reverse->equals($unique));

        if ($duplicates === CompositeDuplicates::Reject) {
            $this->expectException(InvalidArgumentException::class);
            $this->expectExceptionMessage('Duplicate native enum case: ' . CompositeCountry::class . '::Japan');
        }

        $actual = $builder->of(...[$a, $b], ...[$a]);
        $expected = $duplicates === CompositeDuplicates::Remove ? [$a, $b] : [$a, $b, $a];
        $this->assertSame($expected, $actual->unwrap());
        $this->assertSame($duplicates, $actual->duplicatesPolicy());
        $this->assertSame([$a, $b], $unique->unwrap());
    }

    public static function policies(): iterable {
        foreach (CompositeOrder::cases() as $order) {
            foreach (CompositeDuplicates::cases() as $duplicates) {
                yield $order->name . ' ' . $duplicates->name => [$order, $duplicates];
            }
        }
    }

    public function testStrictIdentityAndMultiplicity(): void {
        $a = CompositeCountry::Japan;
        $b = CompositeStatus::Paid;
        $c = CompositeOtherStatus::Paid;
        $d = CompositeNumber::Paid;
        $composite = EnumComposite::of($a, $b, $a, $d);

        $this->assertTrue($composite->has($b));
        $this->assertFalse($composite->has($c));
        $this->assertTrue($composite->hasAll($a, $a, $b));
        $this->assertFalse($composite->hasAll($b, $b));
        $this->assertFalse($composite->hasAll($a, $c));
        $this->assertTrue($composite->hasAny($c, $a));
        $this->assertFalse($composite->hasAny($c));
        $this->assertTrue($composite->equalsIgnoringOrder(EnumComposite::of($d, $a, $b, $a)));
        $this->assertFalse($composite->equalsIgnoringOrder(EnumComposite::of($d, $a, $b)));
        $this->assertFalse($composite->equalsIgnoringOrder(EnumComposite::of($d, $a, $c, $a)));

        foreach (CompositeDuplicates::cases() as $duplicates) {
            $distinct = EnumComposite::as(duplicates: $duplicates)->of($a, $b, $c, $d);
            $this->assertSame([$a, $b, $c, $d], $distinct->unwrap());
        }
    }

    public function testPoliciesAndConstructionHistory(): void {
        $a = CompositeCountry::Japan;
        $b = CompositeCountry::France;
        $removed = EnumComposite::as(CompositeOrder::Insensitive, CompositeDuplicates::Remove)->of($a, $b, $a);
        $rejected = EnumComposite::as(CompositeOrder::Insensitive, CompositeDuplicates::Reject)->of($a, $b);
        $preserved = EnumComposite::as(CompositeOrder::Insensitive)->of($b, $a);
        $sensitive = EnumComposite::of($a, $b);

        $this->assertSame(CompositeDuplicates::Remove, $removed->duplicatesPolicy());
        $this->assertSame(CompositeDuplicates::Reject, $rejected->duplicatesPolicy());
        $this->assertSame(CompositeDuplicates::Preserve, $preserved->duplicatesPolicy());
        $this->assertNotEquals($removed, $rejected); // PHP object comparison includes stored policy.
        $this->assertTrue($removed->equals($rejected));
        $this->assertTrue($rejected->equals($preserved));
        $this->assertTrue($removed->equals($preserved));
        $this->assertTrue($removed->equals($removed));
        $this->assertTrue($removed->equalsExactly($sensitive));
        $this->assertTrue($sensitive->equalsIgnoringOrder($removed));
        $this->assertFalse($removed->equals($sensitive));
        $this->assertFalse($sensitive->equals($removed));
    }

    public function testEmptySingletonAndNamedVariadicKeys(): void {
        $empty = EnumComposite::of();
        $a = CompositeCountry::Japan;

        $this->assertSame([], $empty->unwrap());
        $this->assertCount(0, $empty);
        $this->assertTrue($empty->isEmpty());
        $this->assertFalse($empty->isNotEmpty());
        $this->assertFalse($empty->hasAny($a));
        $this->assertTrue($empty->hasAll());
        $this->assertFalse($empty->hasAny());
        $this->assertFalse($empty->has($a));
        $this->assertFalse($empty->hasAll($a));
        $this->assertTrue($empty->equals(EnumComposite::of()));
        $this->assertFalse($empty->equalsIgnoringOrder(EnumComposite::of($a)));
        $singleton = EnumComposite::of($a);
        $this->assertSame([$a], $singleton->unwrap());
        $this->assertFalse($singleton->isEmpty());
        $this->assertTrue($singleton->isNotEmpty());
        $this->assertFalse($singleton->hasAny());
        $this->assertTrue($singleton->hasAll());
        $this->assertSame([$a], EnumComposite::of(order: $a)->unwrap());
        $this->assertSame([$a], EnumComposite::as()->of(duplicates: $a)->unwrap());
    }

    #[DataProvider('invalidIndexes')]
    public function testMissingIndex(int $index): void {
        $this->expectException(OutOfBoundsException::class);

        EnumComposite::of(CompositeCountry::Japan)->at($index);
    }

    public static function invalidIndexes(): iterable {
        yield [-1];
        yield [1];
    }

    public function testSubclassAndStandardFactories(): void {
        $a = CompositeCountry::Japan;
        $b = CompositeCountry::France;
        $route = new CompositeRoute($a, $b);
        $standard = EnumComposite::of($a, $b);

        $this->assertSame($a, $route->origin);
        $this->assertSame($b, $route->destination);
        $this->assertTrue($route->equals($standard));
        $this->assertTrue($standard->equals($route));
        $this->assertSame(EnumComposite::class, CompositeRoute::of($a, $b)::class);
        $this->assertSame(EnumComposite::class, CompositeRoute::as()->of($a, $b)::class);
    }

    #[DataProvider('serializationTargets')]
    public function testSerializationIsNotSupported(EnumComposite $composite): void {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Serialization of EnumComposite is not supported YET');

        serialize($composite);
    }

    public static function serializationTargets(): iterable {
        yield 'standard' => [EnumComposite::of(CompositeCountry::Japan)];
        yield 'empty' => [EnumComposite::of()];
        yield 'subclass' => [new CompositeRoute(CompositeCountry::Japan, CompositeCountry::France)];
    }

    #[DataProvider('restorationPayloads')]
    public function testDeserializationIsNotSupported(string $payload): void {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Deserialization of EnumComposite is not supported YET');

        unserialize($payload);
    }

    public static function restorationPayloads(): iterable {
        $class = EnumComposite::class;
        $orderKey = "\0" . $class . "\0order";
        $casesKey = "\0" . $class . "\0cases";
        $duplicatesKey = "\0" . $class . "\0duplicates";

        $payload = static fn (string $type, array $properties): string
            => sprintf('O:%d:"%s":%s', strlen($type), $type, substr(serialize($properties), 2));

        yield 'empty properties' => [$payload($class, [])];
        yield 'valid legacy state' => [$payload($class, [
            $orderKey => CompositeOrder::Sensitive,
            $casesKey => [CompositeCountry::Japan],
        ])];
        yield 'current state' => [$payload($class, [
            $orderKey      => CompositeOrder::Sensitive,
            $duplicatesKey => CompositeDuplicates::Remove,
            $casesKey      => [CompositeCountry::Japan],
        ])];
        yield 'sparse list' => [$payload($class, [
            $orderKey => CompositeOrder::Sensitive,
            $casesKey => [1 => CompositeCountry::Japan],
        ])];
        yield 'invalid element' => [$payload($class, [
            $orderKey => CompositeOrder::Sensitive,
            $casesKey => ['Japan'],
        ])];

        $shared = CompositeCountry::Japan;
        yield 'referenced elements' => [$payload($class, [
            $orderKey => CompositeOrder::Sensitive,
            $casesKey => [&$shared, &$shared],
        ])];
        yield 'subclass' => [$payload(CompositeRoute::class, [
            $orderKey     => CompositeOrder::Sensitive,
            $casesKey     => [CompositeCountry::Japan, CompositeCountry::France],
            'origin'      => CompositeCountry::Japan,
            'destination' => CompositeCountry::France,
        ])];
    }

    public function testInvalidCaseType(): void {
        $this->expectException(TypeError::class);

        EnumComposite::of('Japan');
    }

    #[DataProvider('operations')]
    public function testMissingParentConstructor(string $method, array $arguments): void {
        $broken = new readonly class extends EnumComposite {
            public function __construct() {}
        };

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('must call parent::__construct()');

        $broken->$method(...$arguments);
    }

    public static function operations(): iterable {
        $valid = EnumComposite::of();
        yield ['unwrap', []];
        yield ['order', []];
        yield ['orderPolicy', []];
        yield ['duplicatesPolicy', []];
        yield ['count', []];
        yield ['isEmpty', []];
        yield ['isNotEmpty', []];
        yield ['getIterator', []];
        yield ['at', [0]];
        yield ['has', [CompositeCountry::Japan]];
        yield ['hasAll', []];
        yield ['hasAny', []];
        yield ['equals', [$valid]];
        yield ['equalsExactly', [$valid]];
        yield ['equalsIgnoringOrder', [$valid]];
    }
}
