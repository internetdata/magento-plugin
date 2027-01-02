<?php

declare(strict_types=1);

namespace InternetData\OrderCheck\Test\Unit;

use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Config;
use PHPUnit\Framework\TestCase;
use InternetData\OrderCheck\Model\Hold;

/** What becomes of a held order that something else has moved on to processing. */
class HoldTest extends TestCase
{
    public function testGivesBackTheStatusOfAPaidOrder(): void
    {
        // The status it was moved with, the state and status it was held from, and the status Unhold is to give back.
        $cases = [
            'with a status of its own' => ['paid_checked', 'new', 'pending', 'paid_checked'],
            'the state alone' => ['holded', 'new', 'pending', 'processing'],
            'the state alone, on a second on-hold status' => ['hold_review', 'new', 'pending', 'processing'],
            'the state alone, held as paid' => ['holded', 'processing', 'paid_checked', 'paid_checked'],
        ];
        foreach ($cases as $name => [$status, $state, $before, $expected]) {
            $order = $this->moved($status, $state, $before);
            (new Hold())->saved($order);
            $this->assertSame(
                ['holded', 'processing', $expected],
                [$order->getState(), $order->getHoldBeforeState(), $order->getHoldBeforeStatus()],
                $name,
            );
        }
    }

    public function testClosesARefundedOrderOnlyWithNothingLeftToShip(): void
    {
        foreach ([[false, 'closed'], [true, 'holded']] as [$ships, $expected]) {
            $order = $this->moved('processing', 'new', 'pending', $ships);
            $order->setData('base_total_refunded', 10.0);
            (new Hold())->saved($order);
            $this->assertSame($expected, $order->getState());
        }
    }

    public function testLeavesAnOrderThatHasShipped(): void
    {
        foreach ([[0, 'processing'], [1, 'holded']] as [$virtual, $expected]) {
            $order = $this->moved('processing', 'new', 'pending', false);
            $order->setData('is_virtual', $virtual);
            (new Hold())->saved($order);
            $this->assertSame($expected, $order->getState());
        }
    }

    /** A held order set to processing, with no more to invoice or refund. */
    private function moved(string $status, string $state, string $before, bool $ships = true): Order
    {
        $config = $this->createStub(Config::class);
        $config->method('getStateDefaultStatus')->willReturnArgument(0);
        $config->method('getStateStatuses')->willReturn(['processing', 'paid_checked']);
        $order = $this->createPartialMock(
            Order::class,
            ['getConfig', 'canCreditmemo', 'canInvoice', 'canShip', 'addCommentToStatusHistory'],
        );
        $order->method('getConfig')->willReturn($config);
        $order->method('canShip')->willReturn($ships);
        $order->setData([
            'state' => 'processing', 'status' => $status, 'hold_before_state' => $state,
            'hold_before_status' => $before, 'internetdata_check' => '{"hold":"done"}',
        ]);
        return $order;
    }
}
