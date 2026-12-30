<?php

namespace Tests\Feature;

use App\Models\DemoSandbox;
use App\Models\Product;
use App\Models\Sale;
use App\Services\DemoPharmacy;
use App\Support\PermissionCatalog;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsPharmacy;
use Tests\TestCase;

/**
 * النسخة التجريبية: صيدلية مستقلة لكل زائر، وحذف كامل لا يمس غيرها.
 */
class DemoModeTest extends TestCase
{
    use RefreshDatabase;
    use BuildsPharmacy;

    protected function setUp(): void
    {
        $_SERVER['DEMO_MODE'] = $_ENV['DEMO_MODE'] = 'true';   // قبل تحميل المسارات
        parent::setUp();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        unset($_SERVER['DEMO_MODE'], $_ENV['DEMO_MODE']);
    }

    /** زائر جديد بجلسة جديدة */
    private function visit(string $role = 'owner'): DemoSandbox
    {
        Auth::guard()->forgetUser();
        $this->flushSession();
        Tenancy::flush();
        $this->post('/demo/start', ['role' => $role])->assertRedirect();
        Tenancy::flush();

        return DemoSandbox::findOrFail(session('demo_sandbox'));
    }

    private function rowCounts(): array
    {
        return collect(DB::select('SHOW TABLES'))->map(fn ($r) => array_values((array) $r)[0])
            ->mapWithKeys(fn ($t) => [$t => DB::table($t)->count()])->all();
    }

    public function test_every_visitor_gets_a_separate_pharmacy(): void
    {
        $a = $this->visit();
        $aSales = Sale::pluck('id')->all();
        $this->assertNotEmpty($aSales);

        $b = $this->visit();
        $this->assertNotSame($a->organization_id, $b->organization_id);
        $this->assertEmpty(array_intersect($aSales, Sale::pluck('id')->all()));
        $this->assertFalse(auth()->user()->hasRole(PermissionCatalog::ADMIN_ROLE));
        $this->get('/sales/' . $aSales[0])->assertNotFound();
    }

    public function test_same_visitor_returns_to_his_pharmacy_and_can_switch_role(): void
    {
        $box = $this->visit();
        $this->post('/demo/switch', ['role' => 'cashier'])->assertRedirect(route('pos.index'));
        Tenancy::flush();
        $this->assertSame((int) $box->organization_id, (int) auth()->user()->organization_id);
        $this->assertTrue(auth()->user()->hasRole(PermissionCatalog::CASHIER_ROLE));
        $this->get('/pos')->assertOk();
        $this->getJson('/users')->assertForbidden();
        $this->assertSame(1, DemoSandbox::count());
    }

    public function test_main_pages_open_for_the_owner(): void
    {
        $this->visit();
        foreach (['/dashboard', '/analytics', '/pos', '/sales', '/products', '/batches', '/purchases', '/suppliers', '/shifts', '/cash-registers', '/expenses', '/transfers', '/debts', '/reports/sales', '/reports/profit', '/reports/employees', '/reports/income-statement', '/users', '/branches'] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_books_balance_and_stock_matches_batches(): void
    {
        $this->visit();
        $sum = DB::table('journal_entry_lines')->selectRaw('SUM(debit) d, SUM(credit) c')->first();
        $this->assertEquals((float) $sum->d, (float) $sum->c);

        foreach (Product::withSum('batches', 'quantity')->get() as $p) {
            $this->assertSame((int) $p->stock_quantity, (int) $p->batches_sum_quantity, $p->name);
        }
    }

    public function test_expired_pharmacy_is_fully_deleted_and_nothing_else_is(): void
    {
        $real = $this->makeOrg('صيدلية أخرى');
        $this->stockIn($this->makeProduct($real), $this->makeBranch($real), 5);
        $other = DemoPharmacy::create();   // تنشئ أيضاً طرق الدفع المشتركة
        $before = $this->rowCounts();

        DemoSandbox::whereKey($other->id)->update(['claimed_at' => now(), 'expires_at' => now()->addHour()]);
        $box = $this->visit();
        $this->post('/customers', ['organization_id' => $box->organization_id, 'name' => 'زائر', 'balance' => 0, 'credit_limit' => 0]);

        DemoSandbox::whereKey($box->id)->update(['expires_at' => now()->subMinute()]);
        Auth::guard()->forgetUser();
        $this->assertSame(1, DemoPharmacy::pruneExpired());
        $this->assertEquals($before, $this->rowCounts());

        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_waiting_pharmacy_gets_fresh_dates_on_claim(): void
    {
        $built = DemoPharmacy::create();
        $this->travel(40)->days();

        $box = $this->visit();
        $this->assertSame($built->id, $box->id);
        $this->assertSame(4, Sale::whereDate('created_at', today())->count());
        $this->assertSame(0, Sale::where('created_at', '>', now())->count());
        $this->assertTrue(Sale::min('created_at') >= now()->subDays(15)->startOfDay()->toDateTimeString());
        foreach (Sale::all() as $sale) {
            $this->assertStringContainsString('-' . $sale->created_at->format('Ymd') . '-', $sale->invoice_number);
        }
        $this->assertTrue($box->expires_at->isFuture());
        $this->assertSame(0, DemoPharmacy::pruneExpired());
    }

    public function test_uploads_mail_and_account_changes_are_closed(): void
    {
        $this->visit();
        $this->from('/dashboard')->post('/products/import/preview', ['file' => UploadedFile::fake()->create('x.xlsx', 5)])
            ->assertRedirect('/dashboard')->assertSessionHas('error');
        $this->from('/profile')->put('/password', [])->assertSessionHas('error');
        $this->getJson('/backups')->assertForbidden();
        $this->getJson('/roles')->assertForbidden();

        Auth::guard()->forgetUser();
        $this->flushSession();
        $this->from('/login')->post('/forgot-password', ['email' => 'a@b.co'])->assertSessionHas('error');
    }

    public function test_full_demo_refuses_new_visitors(): void
    {
        config(['demo.max_active' => 0]);
        $this->post('/demo/start', ['role' => 'owner'])->assertRedirect('/login')->assertSessionHas('error');
        $this->assertGuest();
    }
}
