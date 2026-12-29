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
}
