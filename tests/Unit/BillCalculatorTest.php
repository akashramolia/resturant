<?php

declare(strict_types=1);

use App\Domain\BillCalculator;
use App\Domain\DomainException;
use App\Domain\OrderService;
use Carbon\CarbonImmutable;

it('computes an exclusive GST bill with a percent discount (known answer)', function () {
    $t = (new BillCalculator)->calculate([
        ['price' => '200', 'quantity' => '2', 'gst_rate' => '5'],
        ['price' => '150', 'quantity' => '1', 'gst_rate' => '5'],
    ], false, 'percent', '10');

    expect($t['item_total'])->toBe('550.00')
        ->and($t['discount_amount'])->toBe('55.00')
        ->and($t['taxable_value'])->toBe('495.00')
        ->and($t['cgst'])->toBe('12.38')
        ->and($t['sgst'])->toBe('12.37')
        ->and($t['grand_total'])->toBe('520.00')
        ->and($t['round_off'])->toBe('0.25');
});

it('backs GST out of inclusive prices', function () {
    $t = (new BillCalculator)->calculate([['price' => '105', 'quantity' => '1', 'gst_rate' => '5']], true);

    expect($t['taxable_value'])->toBe('100.00')
        ->and($t['cgst'])->toBe('2.50')
        ->and($t['sgst'])->toBe('2.50')
        ->and($t['grand_total'])->toBe('105.00');
});

it('adds service charge taxed at the default rate and splits by GST rate', function () {
    $t = (new BillCalculator)->calculate([
        ['price' => '100', 'quantity' => '1', 'gst_rate' => '5'],
        ['price' => '100', 'quantity' => '1', 'gst_rate' => '18'],
    ], false, null, 0, '10', '5');

    // Food taxable 200, service charge 20 at 5%.
    expect($t['service_charge'])->toBe('20.00')
        ->and($t['taxable_value'])->toBe('220.00')
        ->and($t['tax_breakup'])->toHaveCount(2)
        ->and($t['tax_breakup'][0])->toBe(['rate' => '5.00', 'taxable' => '120.00', 'cgst' => '3.00', 'sgst' => '3.00'])
        ->and($t['tax_breakup'][1])->toBe(['rate' => '18.00', 'taxable' => '100.00', 'cgst' => '9.00', 'sgst' => '9.00'])
        ->and($t['grand_total'])->toBe('244.00');
});

it('caps an amount discount at the item total and rejects bad discounts', function () {
    $t = (new BillCalculator)->calculate([['price' => '50', 'quantity' => '1', 'gst_rate' => '5']], false, 'amount', '80');
    expect($t['discount_amount'])->toBe('50.00')->and($t['grand_total'])->toBe('0.00');

    expect(fn () => (new BillCalculator)->calculate([['price' => '50', 'quantity' => '1', 'gst_rate' => '5']], false, 'percent', '120'))
        ->toThrow(DomainException::class);
});

it('names the Indian financial year', function () {
    expect(OrderService::financialYear(CarbonImmutable::parse('2026-12-20')))->toBe('2026-27')
        ->and(OrderService::financialYear(CarbonImmutable::parse('2027-03-31')))->toBe('2026-27')
        ->and(OrderService::financialYear(CarbonImmutable::parse('2027-04-01')))->toBe('2027-28');
});

it('applies a percent coupon like a bill discount (known answer)', function () {
    $t = (new BillCalculator)->calculate([
        ['price' => '200', 'quantity' => '2', 'gst_rate' => '5'],
        ['price' => '150', 'quantity' => '1', 'gst_rate' => '5'],
    ], coupon: ['type' => 'percent', 'value' => '10']);

    expect($t['coupon_discount'])->toBe('55.00')
        ->and($t['discount_amount'])->toBe('55.00')
        ->and($t['taxable_value'])->toBe('495.00')
        ->and($t['grand_total'])->toBe('520.00');
});

it('caps a percent coupon at its maximum discount', function () {
    $t = (new BillCalculator)->calculate([['price' => '550', 'quantity' => '1', 'gst_rate' => '5']], coupon: ['type' => 'percent', 'value' => '20', 'max_discount' => '50']);

    expect($t['coupon_discount'])->toBe('50.00')->and($t['taxable_value'])->toBe('500.00')->and($t['grand_total'])->toBe('525.00');
});

it('takes a flat coupon after the bill discount and charges GST on what is left', function () {
    $t = (new BillCalculator)->calculate([
        ['price' => '200', 'quantity' => '2', 'gst_rate' => '5'],
        ['price' => '150', 'quantity' => '1', 'gst_rate' => '5'],
    ], false, 'percent', '10', coupon: ['type' => 'flat', 'value' => '100']);

    // 550 - 55 (10%) - 100 (coupon) = 395 taxable; 5% GST = 19.75; 414.75 rounds to 415.
    expect($t['discount_amount'])->toBe('155.00')
        ->and($t['coupon_discount'])->toBe('100.00')
        ->and($t['taxable_value'])->toBe('395.00')
        ->and($t['cgst'])->toBe('9.88')
        ->and($t['sgst'])->toBe('9.87')
        ->and($t['grand_total'])->toBe('415.00');
});

it('never lets a flat coupon take more than the bill', function () {
    $t = (new BillCalculator)->calculate([['price' => '80', 'quantity' => '1', 'gst_rate' => '5']], coupon: ['type' => 'flat', 'value' => '100']);

    expect($t['coupon_discount'])->toBe('80.00')->and($t['taxable_value'])->toBe('0.00')->and($t['grand_total'])->toBe('0.00');
});

it('backs GST out of inclusive prices after a coupon', function () {
    $t = (new BillCalculator)->calculate([['price' => '210', 'quantity' => '1', 'gst_rate' => '5']], true, coupon: ['type' => 'flat', 'value' => '105']);

    expect($t['taxable_value'])->toBe('100.00')->and($t['cgst'])->toBe('2.50')->and($t['grand_total'])->toBe('105.00');
});
