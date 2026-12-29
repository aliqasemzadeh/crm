<?php

namespace Tests\Unit\Support;

use App\Support\ItemVat;
use Tests\TestCase;

class ItemVatTest extends TestCase
{
    public function test_taxable_item_gets_configured_purchase_vat(): void
    {
        config(['sepidar.TaxPercent' => 10]);

        $this->assertTrue(ItemVat::isPurchaseTaxable(['TaxExemptPurchase' => 0]));
        $this->assertSame(110.0, ItemVat::apply(100, ['TaxExemptPurchase' => 0]));
        $this->assertSame(110.0, ItemVat::apply(100, ['TaxExemptPurchase' => false]));
    }

    public function test_tax_exempt_purchase_item_keeps_sepidar_fee(): void
    {
        config(['sepidar.TaxPercent' => 10]);

        $this->assertFalse(ItemVat::isPurchaseTaxable(['TaxExemptPurchase' => 1]));
        $this->assertFalse(ItemVat::isPurchaseTaxable(['TaxExemptPurchase' => true]));
        $this->assertSame(100.0, ItemVat::apply(100, ['TaxExemptPurchase' => 1]));
    }

    public function test_stdclass_item_with_zero_exempt_flag_is_taxable(): void
    {
        config(['sepidar.TaxPercent' => 10]);

        $item = (object) ['TaxExemptPurchase' => 0];

        $this->assertTrue(ItemVat::isPurchaseTaxable($item));
        $this->assertSame(110.0, ItemVat::apply(100, $item));
    }

    public function test_sql_amount_applies_vat_only_when_item_is_not_purchase_exempt(): void
    {
        config(['sepidar.TaxPercent' => 10]);

        $sql = ItemVat::sqlAmount('ri.Fee', 'it.TaxExemptPurchase');

        $this->assertStringContainsString('ISNULL(it.TaxExemptPurchase, 0) = 0', $sql);
        $this->assertStringContainsString('(ri.Fee) * 1.1', $sql);
        $this->assertStringContainsString('ELSE (ri.Fee)', $sql);
    }

    public function test_breakdown_splits_tax_for_taxable_item(): void
    {
        config(['sepidar.TaxPercent' => 10]);

        $breakdown = ItemVat::breakdown(100, ['TaxExemptPurchase' => 0]);

        $this->assertSame(100.0, $breakdown['base']);
        $this->assertSame(10.0, $breakdown['tax']);
        $this->assertSame(110.0, $breakdown['total']);
        $this->assertTrue($breakdown['taxable']);
        $this->assertSame(10.0, ItemVat::taxAmount(100, ['TaxExemptPurchase' => 0]));
    }

    public function test_breakdown_keeps_zero_tax_for_exempt_item(): void
    {
        config(['sepidar.TaxPercent' => 10]);

        $breakdown = ItemVat::breakdown(100, ['TaxExemptPurchase' => 1]);

        $this->assertSame(100.0, $breakdown['base']);
        $this->assertSame(0.0, $breakdown['tax']);
        $this->assertSame(100.0, $breakdown['total']);
        $this->assertFalse($breakdown['taxable']);
        $this->assertSame(0.0, ItemVat::taxAmount(100, ['TaxExemptPurchase' => 1]));
    }
}
