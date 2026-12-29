<?php

namespace Tests\Unit\Support;

use App\Support\ItemVat;
use Tests\TestCase;

class ItemVatTest extends TestCase
{
    public function test_receipt_line_with_tax_adds_recorded_vat(): void
    {
        $line = ['Fee' => 100, 'Price' => 200, 'Quantity' => 2, 'Tax' => 20];

        $this->assertTrue(ItemVat::isPurchaseTaxable($line));
        $this->assertSame(110.0, ItemVat::apply(100, $line));
        $this->assertSame(220.0, ItemVat::apply(200, $line));
    }

    public function test_receipt_line_without_tax_keeps_sepidar_fee(): void
    {
        $this->assertFalse(ItemVat::isPurchaseTaxable(['Fee' => 100, 'Price' => 100, 'Quantity' => 1, 'Tax' => 0]));
        $this->assertFalse(ItemVat::isPurchaseTaxable(['Fee' => 100, 'Price' => 100, 'Quantity' => 1, 'Tax' => null]));
        $this->assertSame(100.0, ItemVat::apply(100, ['Fee' => 100, 'Price' => 100, 'Quantity' => 1, 'Tax' => 0]));
        $this->assertSame(100.0, ItemVat::apply(100, ['Fee' => 100, 'Price' => 100, 'Quantity' => 1, 'Tax' => null]));
    }

    public function test_item_flag_does_not_make_receipt_taxable(): void
    {
        $this->assertFalse(ItemVat::isPurchaseTaxable(['TaxExemptPurchase' => 0]));
        $this->assertSame(100.0, ItemVat::apply(100, ['TaxExemptPurchase' => 0]));
    }

    public function test_sql_amount_applies_vat_only_when_receipt_tax_is_recorded(): void
    {
        $sql = ItemVat::sqlAmount('ri.Fee');

        $this->assertStringContainsString('ISNULL(ri.[Tax], 0) <= 0', $sql);
        $this->assertStringContainsString('ISNULL(ri.[Tax], 0) / ri.[Quantity]', $sql);
        $this->assertStringNotContainsString('TaxExemptPurchase', $sql);
    }

    public function test_breakdown_splits_recorded_receipt_tax(): void
    {
        $breakdown = ItemVat::breakdown(100, ['Fee' => 100, 'Price' => 100, 'Quantity' => 1, 'Tax' => 9]);

        $this->assertSame(100.0, $breakdown['base']);
        $this->assertSame(9.0, $breakdown['tax']);
        $this->assertSame(109.0, $breakdown['total']);
        $this->assertTrue($breakdown['taxable']);
        $this->assertSame(9.0, ItemVat::taxAmount(100, ['Fee' => 100, 'Price' => 100, 'Quantity' => 1, 'Tax' => 9]));
    }

    public function test_breakdown_keeps_zero_tax_for_untaxed_receipt(): void
    {
        $breakdown = ItemVat::breakdown(100, ['Fee' => 100, 'Price' => 100, 'Quantity' => 1, 'Tax' => 0]);

        $this->assertSame(100.0, $breakdown['base']);
        $this->assertSame(0.0, $breakdown['tax']);
        $this->assertSame(100.0, $breakdown['total']);
        $this->assertFalse($breakdown['taxable']);
        $this->assertSame(0.0, ItemVat::taxAmount(100, ['Fee' => 100, 'Price' => 100, 'Quantity' => 1, 'Tax' => 0]));
    }

    public function test_site_amount_uses_last_receipt_tax_ratio(): void
    {
        $line = ['Fee' => 100, 'Price' => 200, 'Quantity' => 2, 'Tax' => 20];

        $this->assertSame(165.0, ItemVat::apply(150, $line));
    }
}
