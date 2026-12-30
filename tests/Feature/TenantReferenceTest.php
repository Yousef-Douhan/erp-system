<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\BuildsPharmacy;
use Tests\TestCase;

/** أرقام سجلات صيدلية أخرى مرفوضة في النماذج، والمسارات التجريبية غير موجودة افتراضياً */
class TenantReferenceTest extends TestCase
{
    use RefreshDatabase;
    use BuildsPharmacy;

    public function test_purchase_cannot_receive_another_pharmacys_product(): void
    {
        $orgA = $this->makeOrg();
        $branchA = $this->makeBranch($orgA);
        $orgB = $this->makeOrg();
        $productB = $this->makeProduct($orgB);
        $this->stockIn($productB, $this->makeBranch($orgB), 5);
        $supplier = \App\Models\Supplier::create(['organization_id' => $orgA->id, 'name' => 'مورد', 'balance' => 0, 'credit_limit' => 0]);

        $this->actingAs($this->makeOwner($orgA));
        $this->post('/purchases', ['branch_id' => $branchA->id, 'supplier_id' => $supplier->id, 'invoice_number' => 'X1'])->assertSessionHasNoErrors();
        $purchase = \App\Models\Purchase::firstOrFail();

        $this->post("/purchases/{$purchase->id}/items", ['product_id' => $productB->id, 'quantity' => 100, 'unit_cost' => 1])
            ->assertSessionHasErrors('product_id');
        $this->assertSame(5, (int) Tenancy::bypass(fn () => Product::find($productB->id)->stock_quantity));
    }

    public function test_demo_routes_do_not_exist_by_default(): void
    {
        $this->assertFalse(Route::has('demo.start'));
        $this->post('/demo/start', ['role' => 'owner'])->assertNotFound();
        $this->get('/login')->assertOk()->assertSee('name="password"', false);
    }
}
