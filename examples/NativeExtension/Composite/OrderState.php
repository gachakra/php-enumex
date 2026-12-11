<?php

declare(strict_types=1);

namespace Examples\NativeExtension\Composite\OrderState;

require_once __DIR__ . '/../../../vendor/autoload.php';

use Notonza\PhpEnumEx\Extension\Composite\CompositeDuplicates;
use Notonza\PhpEnumEx\Extension\Composite\CompositeOrder;
use Notonza\PhpEnumEx\Extension\Composite\EnumComposite;

enum PaymentStatus {
    case Pending;
    case Paid;
}

enum StockStatus {
    case Unavailable;
    case Reserved;
    case Deducted;
}

enum ShipmentStatus {
    case Pending;
    case Shipped;
}

final readonly class OrderState extends EnumComposite {

    public function __construct(
        public PaymentStatus  $payment,
        public StockStatus    $stock,
        public ShipmentStatus $shipment,
    ) {
        parent::__construct(
            CompositeOrder::Insensitive,
            CompositeDuplicates::Reject,
            $payment,
            $stock,
            $shipment,
        );
    }

    public function label(): string {
        return match ([$this->payment, $this->stock, $this->shipment]) {
            [PaymentStatus::Pending, StockStatus::Reserved,    ShipmentStatus::Pending] => 'Awaiting payment',
            [PaymentStatus::Paid,    StockStatus::Unavailable, ShipmentStatus::Pending] => 'Awaiting stock',
            [PaymentStatus::Paid,    StockStatus::Reserved,    ShipmentStatus::Pending] => 'Ready to ship',
            [PaymentStatus::Paid,    StockStatus::Deducted,    ShipmentStatus::Shipped] => 'Shipped',
            default                                                                     => 'Requires attention',
        };
    }
}

$order = new OrderState(
    PaymentStatus::Paid,
    StockStatus::Reserved,
    ShipmentStatus::Pending,
);

$another = new OrderState(
    PaymentStatus::Paid,
    StockStatus::Reserved,
    ShipmentStatus::Pending,
);

assert($order->label() === 'Ready to ship');
assert($order->has(PaymentStatus::Paid));
assert(!$order->has(ShipmentStatus::Shipped));
assert($order !== $another);
assert($order->equals($another));

$shipped = new OrderState(
    PaymentStatus::Paid,
    StockStatus::Deducted,
    ShipmentStatus::Shipped,
);

assert($shipped->label() === 'Shipped');
assert(!$order->equals($shipped));

$reversed = EnumComposite::as(CompositeOrder::Insensitive)->of(
    ShipmentStatus::Pending,
    StockStatus::Reserved,
    PaymentStatus::Paid,
);

assert($order->equals($reversed));
assert(!$order->equalsExactly($reversed));

// Exercise every combination in this simplified example.
$expected = [
    ['Requires attention', 'Requires attention'],
    ['Awaiting payment',   'Requires attention'],
    ['Requires attention', 'Requires attention'],
    ['Awaiting stock',     'Requires attention'],
    ['Ready to ship',      'Requires attention'],
    ['Requires attention', 'Shipped'],
];

$index = 0;
foreach (PaymentStatus::cases() as $payment) {
    foreach (StockStatus::cases() as $stock) {
        foreach (ShipmentStatus::cases() as $shipment) {
            $state = new OrderState($payment, $stock, $shipment);
            assert($state->label() === $expected[intdiv($index, 2)][$index % 2]);
            ++$index;
        }
    }
}
assert($index === 12);
