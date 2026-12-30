<?php

namespace App\Services;

use App\Http\Controllers\PosController;
use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\Customer;
use App\Models\DemoSandbox;
use App\Models\Expense;
use App\Models\Organization;
use App\Models\PaymentMethod;
use App\Models\Prescription;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Supplier;
use App\Models\User;
use App\Support\PermissionCatalog;
use App\Support\Stock;
use App\Support\Tenancy;
use Database\Seeders\DemoProductsSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * صيدليات النسخة التجريبية: إنشاء، تسليم لزائر، وحذف.
 *
 * البيانات كلها وهمية، وتُنشأ عبر نفس خدمات النظام (البيع، الورديات، الموردون...)
 * حتى تتطابق التقارير والخزائن والمخزون كما في الاستخدام الفعلي.
 */
class DemoPharmacy
{
    private const DAYS = 14;

    /** تسليم صيدلية جاهزة لزائر، أو إنشاء واحدة إذا نفدت الجاهزة. null = الموقع ممتلئ حالياً */
    public static function claim(): ?DemoSandbox
    {
        if (DemoSandbox::whereNotNull('claimed_at')->where('expires_at', '>', now())->count() >= config('demo.max_active')) {
            return null;
        }

        $take = fn () => DB::transaction(function () {
            $box = DemoSandbox::whereNull('claimed_at')->oldest('id')->lockForUpdate()->first();
            if ($box) {
                self::refreshDates($box);
            }
            $box?->update(['claimed_at' => now(), 'expires_at' => now()->addHours(config('demo.hours'))]);

            return $box;
        });

        if ($box = $take()) {
            return $box;
        }

        self::create();

        return $take();
    }

    public static function create(): DemoSandbox
    {
        $previous = Auth::hasUser() ? Auth::user() : null;
        $clock = Carbon::getTestNow();

        try {
            return DB::transaction(fn () => self::build());
        } finally {
            mt_srand();
            Carbon::setTestNow($clock);
            Tenancy::flush();
            $previous ? Auth::setUser($previous) : Auth::guard()->forgetUser();
        }
    }

    private static function build(): DemoSandbox
    {
        // بذرة ثابتة: كل الزوار يرون نفس البيانات
        mt_srand(2026);
        $now = now();
        $start = $now->copy()->subDays(self::DAYS)->setTime(8, 0);
        Carbon::setTestNow($start);

        self::paymentMethods();

        $code = Str::lower(Str::random(10));
        [$org, $main, $second] = Tenancy::bypass(function () {
            $org = Organization::create(['name' => 'صيدلية تجريبية', 'currency' => 'ILS', 'timezone' => config('app.timezone'), 'status' => 'active']);

            return [
                $org,
                Branch::create(['organization_id' => $org->id, 'name' => 'الفرع الرئيسي', 'status' => 'active']),
                Branch::create(['organization_id' => $org->id, 'name' => 'فرع السوق', 'status' => 'active']),
            ];
        });
        $sandbox = DemoSandbox::create(['organization_id' => $org->id]);

        $user = fn (string $key, string $name, string $role, ?Branch $branch = null) => tap(User::create([
            'organization_id' => $org->id,
            'branch_id'       => $branch?->id,
            'username'        => "{$key}-{$code}",
            'email'           => "{$key}-{$code}@demo.invalid",
            'full_name'       => $name,
            'password'        => Str::random(40),   // لا أحد يعرفها: الدخول من زر التجربة فقط
            'is_active'       => true,
        ]))->assignRole($role);

        $owner = $user('owner', 'صاحب الصيدلية', PermissionCatalog::OWNER_ROLE);
        $cashier = $user('cashier', 'كاشير الفرع الرئيسي', PermissionCatalog::CASHIER_ROLE, $main);
        $user('manager', 'مدير فرع السوق', PermissionCatalog::BRANCH_MANAGER_ROLE, $second);

        $as = function (User $u) {
            Tenancy::flush();
            Auth::setUser($u);
        };

        // ---------- الأصناف والمخزون ----------
        $as($owner);
        (new DemoProductsSeeder)->run();
        $mainWarehouse = Stock::warehouseFor($main->id);
        $secondWarehouse = Stock::warehouseFor($second->id);
        foreach (Product::orderBy('id')->limit(20)->get() as $p) {
            $batch = ProductBatch::create([
                'product_id' => $p->id, 'warehouse_id' => $secondWarehouse, 'batch_number' => 'S-' . $p->sku,
                'expiry_date' => $start->copy()->addMonths(16)->toDateString(),
                'cost_price' => $p->purchase_price, 'selling_price' => $p->selling_price, 'quantity' => 40,
            ]);
            \App\Models\InventoryTransaction::create([
                'warehouse_id' => $secondWarehouse, 'product_id' => $p->id, 'batch_id' => $batch->id,
                'type' => 'opening_stock', 'qty_in' => 40, 'qty_out' => 0,
            ]);
        }

        // ---------- الخزائن والعملاء والموردون ----------
        $register = CashRegister::create(['branch_id' => $main->id, 'name' => 'خزينة الفرع الرئيسي', 'opening_balance' => 500, 'current_balance' => 500, 'status' => 'active']);
        CashRegister::create(['branch_id' => $second->id, 'name' => 'خزينة فرع السوق', 'opening_balance' => 300, 'current_balance' => 300, 'status' => 'active']);

        $customers = collect([['سامر (عميل وهمي)', 400], ['هدى (عميلة وهمية)', 300], ['أبو كريم (عميل وهمي)', 600], ['لينا (عميلة وهمية)', 250]])
            ->map(fn ($c) => Customer::create(['organization_id' => $org->id, 'branch_id' => $main->id, 'name' => $c[0], 'balance' => 0, 'credit_limit' => $c[1]]));
        Prescription::create(['customer_id' => $customers[0]->id, 'doctor_name' => 'طبيب وهمي', 'diagnosis' => 'وصفة تجريبية لدواء خاضع للرقابة', 'is_filled' => false]);

        $suppliers = collect(['مستودع أدوية تجريبي', 'شركة توريد تجريبية'])
            ->map(fn ($n) => Supplier::create(['organization_id' => $org->id, 'name' => $n, 'balance' => 0, 'credit_limit' => 5000]));

        // ---------- أسبوعان من العمل ----------
        $sellable = Product::where('is_controlled', false)->where('stock_quantity', '>=', 60)->with('productUnits')->orderBy('id')->get();
        $pos = app(PosController::class);

        for ($d = 0; $d <= self::DAYS; $d++) {
            $day = $start->copy()->addDays($d);
            $today = $d === self::DAYS;
            // اليوم: الفواتير تنتهي قبل لحظة الإنشاء مهما كانت الساعة
            $count = $today ? 4 : mt_rand(2, 4);

            Carbon::setTestNow($today ? $now->copy()->subMinutes(50) : $day->copy()->setTime(9, 0));
            $as($cashier);
            $shift = ShiftService::open($register->fresh(), $cashier);

            for ($s = 0; $s < $count; $s++) {
                Carbon::setTestNow($today ? $now->copy()->subMinutes(40 - $s * 10) : $day->copy()->setTime(10 + $s * 2, mt_rand(0, 59)));
                self::sell($pos, $sellable, $customers, $d * 10 + $s);
            }

            if (!$today) {
                Carbon::setTestNow($day->copy()->setTime(20, 0));
                // يوم واحد فيه عجز بسيط حتى يظهر كيف يكشفه النظام
                ShiftService::close($shift, (float) $register->fresh()->current_balance - ($d === 9 ? 5 : 0), $cashier);
            }

            if (in_array($d, [2, 8], true)) {
                $as($owner);
                Carbon::setTestNow($day->copy()->setTime(21, 0));
                self::purchase($org, $main, $owner, $suppliers[$d === 2 ? 0 : 1], $sellable->slice($d, 4), $register, $d === 2 ? 40 : 0);
                self::expense($main, $register, $d === 2 ? 60 : 35, $d === 2 ? 'فاتورة كهرباء (وهمية)' : 'قرطاسية وأكياس (وهمية)');
            }
        }

        // الحوالات القديمة مؤكدة، ويبقى الحديث منها بانتظار المطابقة
        DB::table('transfer_checks')->where('organization_id', $org->id)->where('created_at', '<', $now->copy()->subDays(2))
            ->update(['status' => 'confirmed', 'checked_by' => $owner->id, 'checked_at' => DB::raw('created_at'), 'received_on' => DB::raw('DATE(created_at)')]);

        // وقت البناء = مرجع إزاحة التواريخ عند التسليم
        Carbon::setTestNow($now);
        $sandbox->forceFill(['created_at' => $now, 'updated_at' => $now])->save();

        // سجل التدقيق لا يظهر لصاحب الصيدلية، فلا داعي لآلاف السطور من بناء البيانات
        DB::table('audit_logs')->where('organization_id', $org->id)->delete();
        DB::table('notifications')->whereIn('user_id', DB::table('users')->where('organization_id', $org->id)->select('id'))->delete();

        return $sandbox;
    }

    private static function sell(PosController $pos, $products, $customers, int $n): void
    {
        $items = [];
        $total = 0;
        foreach ($products->random(mt_rand(1, 3)) as $p) {
            $strip = $p->productUnits->sortBy('conversion_factor')->first();
            $qty = $strip ? 1 : 1 + $n % 2;
            $items[] = ['product_id' => $p->id, 'product_unit_id' => $strip?->id, 'quantity' => $qty];
            $total += $qty * (float) ($strip->selling_price ?? $p->selling_price);
        }

        $sale = ['items' => $items, 'payment_method' => 'cash', 'paid_amount' => $total];
        if ($n % 10 === 1) {
            $sale = ['payment_method' => 'demo_wallet', 'payer_name' => 'محوِّل وهمي', 'wallet_phone' => '0000000000'] + $sale;
        } elseif ($n % 30 === 2) {
            $sale = ['payment_method' => 'debt', 'customer_id' => $customers[intdiv($n, 30) % $customers->count()]->id, 'paid_amount' => 0] + $sale;
        }

        $pos->createSale($sale);
    }

    private static function purchase(Organization $org, Branch $branch, User $owner, Supplier $supplier, $products, CashRegister $register, float $pay): void
    {
        $purchase = Purchase::create([
            'organization_id' => $org->id, 'branch_id' => $branch->id, 'supplier_id' => $supplier->id, 'employee_id' => $owner->id,
            'invoice_number' => 'DEMO-' . $supplier->id, 'total' => 0, 'paid_amount' => 0, 'status' => 'unpaid',
        ]);

        $items = app(\App\Http\Controllers\PurchaseItemController::class);
        foreach ($products as $p) {
            $items->addItem($purchase, [
                'product_id' => $p->id, 'batch_number' => 'D-' . $purchase->id . '-' . $p->id,
                'expiry_date' => now()->addMonths(18)->toDateString(), 'quantity' => 30, 'unit_cost' => (float) $p->purchase_price,
            ]);
        }

        if ($pay > 0) {
            SupplierPaymentService::payInvoice($purchase->fresh(), $pay, 'cash', $register->fresh(), $owner);
        }
    }

    private static function expense(Branch $branch, CashRegister $register, float $amount, string $description): void
    {
        app(\App\Http\Controllers\ExpenseController::class)->record([
            'branch_id' => $branch->id, 'cash_register_id' => $register->id, 'amount' => $amount,
            'expense_date' => today()->toDateString(), 'description' => $description,
        ]);
    }

    /** طرق الدفع مشتركة بين كل الصيدليات */
    private static function paymentMethods(): void
    {
        PaymentMethod::firstOrCreate(['code' => 'cash'], ['name' => 'نقدي', 'kind' => 'cash', 'color' => 'emerald', 'requires_wallet' => false, 'is_active' => true]);
        PaymentMethod::firstOrCreate(['code' => 'demo_wallet'], ['name' => 'محفظة إلكترونية', 'kind' => 'wallet', 'color' => 'orange', 'requires_wallet' => true, 'is_active' => true]);
        PaymentMethod::firstOrCreate(['code' => 'demo_bank'], ['name' => 'تحويل بنكي', 'kind' => 'bank', 'color' => 'cyan', 'requires_wallet' => true, 'is_active' => true]);
    }

    // ===================== الحذف =====================

    /**
     * كل جداول الصيدلية: [الجدول، العمود، القيم]. الأبناء قبل الآباء لأن كل سطر يعتمد على وجود الأب.
     */
    private static function tables(DemoSandbox $sandbox): array
    {
        $org = (int) $sandbox->organization_id;
        $of = fn (string $table) => DB::table($table)->where('organization_id', $org)->select('id');
        $branches = $of('branches');
        $products = $of('products');
        $users = $of('users');
        $warehouses = DB::table('warehouses')->whereIn('branch_id', $branches)->select('id');
        $registers = DB::table('cash_registers')->whereIn('branch_id', $branches)->select('id');
        $units = DB::table('product_units')->whereIn('product_id', $products)->select('id');
        $transfers = DB::table('stock_transfers')->whereIn('from_warehouse_id', $warehouses)->select('id');

        return [
            ['journal_entry_lines', 'journal_entry_id', $of('journal_entries')],
            ['journal_entries', 'organization_id', [$org]],
            ['accounts', 'organization_id', [$org]],
            ['transfer_checks', 'organization_id', [$org]],
            ['transfer_statements', 'organization_id', [$org]],
            ['sale_return_items', 'sale_return_id', $of('sale_returns')],
            ['sale_returns', 'organization_id', [$org]],
            ['purchase_return_items', 'purchase_return_id', $of('purchase_returns')],
            ['purchase_returns', 'organization_id', [$org]],
            ['stock_count_items', 'stock_count_id', $of('stock_counts')],
            ['stock_counts', 'organization_id', [$org]],
            ['stock_transfer_items', 'stock_transfer_id', $transfers],
            ['stock_transfers', 'from_warehouse_id', $warehouses],
            ['stock_disposals', 'organization_id', [$org]],
            ['sale_items', 'sale_id', $of('sales')],
            ['sales', 'organization_id', [$org]],
            ['purchase_payments', 'purchase_id', $of('purchases')],
            ['purchase_items', 'purchase_id', $of('purchases')],
            ['purchases', 'organization_id', [$org]],
            ['supplier_accounts', 'supplier_id', $of('suppliers')],
            ['suppliers', 'organization_id', [$org]],
            ['prescriptions', 'customer_id', $of('customers')],
            ['customer_transactions', 'customer_id', $of('customers')],
            ['customers', 'organization_id', [$org]],
            ['cash_movements', 'branch_id', $branches],
            ['cash_shifts', 'cash_register_id', $registers],
            ['expenses', 'branch_id', $branches],
            ['cash_registers', 'branch_id', $branches],
            ['drug_alerts', 'product_id', $products],
            ['inventory_transactions', 'product_id', $products],
            ['branch_stocks', 'product_id', $products],
            ['product_barcodes', 'product_unit_id', $units],
            ['product_units', 'product_id', $products],
            ['product_batches', 'product_id', $products],
            ['products', 'organization_id', [$org]],
            ['categories', 'organization_id', [$org]],
            ['brands', 'organization_id', [$org]],
            ['units', 'organization_id', [$org]],
            ['notifications', 'user_id', $users],
            ['audit_logs', 'user_id', $users],
            ['audit_logs', 'organization_id', [$org]],
            ['model_has_roles', 'model_id', $users],
            ['model_has_permissions', 'model_id', $users],
            ['warehouses', 'branch_id', $branches],
            ['users', 'organization_id', [$org]],
            ['branches', 'organization_id', [$org]],
            ['demo_sandboxes', 'organization_id', [$org]],
            ['organizations', 'id', [$org]],
        ];
    }

    /** حذف نهائي لصيدلية تجريبية وكل ما يتبعها. لا يعمل إلا على صيدلية مسجلة في demo_sandboxes */
    public static function destroy(DemoSandbox $sandbox): void
    {
        $steps = self::tables($sandbox);

        DB::transaction(function () use ($steps, $sandbox) {
            if (!DemoSandbox::whereKey($sandbox->id)->lockForUpdate()->exists()) {
                return;
            }
            // بعض المراجع متبادلة (وحدات/دفعات/تصنيف أب)، والترتيب أعلاه يغطي كل الجداول
            DB::statement('SET FOREIGN_KEY_CHECKS=0');
            try {
                foreach ($steps as [$table, $column, $values]) {
                    DB::table($table)->whereIn($column, $values)->delete();
                }
            } finally {
                DB::statement('SET FOREIGN_KEY_CHECKS=1');
            }
        });
        Tenancy::flush();
    }

    public static function pruneExpired(): int
    {
        $expired = DemoSandbox::whereNotNull('claimed_at')->where('expires_at', '<=', now())->get();
        $expired->each(fn ($box) => self::destroy($box));

        return $expired->count();
    }

    /**
     * الصيدليات الجاهزة قد تُبنى قبل أيام من دخول الزائر (عند بناء الحاوية)،
     * فتُزاح تواريخها عند التسليم حتى تبقى «اليوم» و«آخر أسبوعين» صحيحة.
     * الأيام السابقة تُزاح بأيام كاملة (تبقى ساعاتها منطقية)، ويوم البناء بالدقائق (تبقى فواتير اليوم قبل الآن).
     */
    private static function refreshDates(DemoSandbox $sandbox): void
    {
        $built = $sandbox->updated_at;
        $minutes = (int) $built->diffInMinutes(now(), false);
        if ($minutes < 30) {
            return;
        }
        $days = (int) $built->copy()->startOfDay()->diffInDays(today());
        $dayStart = $built->copy()->startOfDay()->toDateTimeString();

        // أرقام الفواتير والقيود تحوي التاريخ (INV-20261230-...). من الأحدث للأقدم حتى لا يُستبدل الرقم مرتين
        $renumber = function (string $column) use ($built, $days) {
            $sql = "`{$column}`";
            for ($d = 0; $d <= self::DAYS + 1; $d++) {
                $old = $built->copy()->subDays($d);
                $sql = "REPLACE({$sql}, '-{$old->format('Ymd')}-', '-{$old->copy()->addDays($days)->format('Ymd')}-')";
            }

            return $sql;
        };
        $texts = [
            'sales' => ['invoice_number'], 'journal_entries' => ['entry_number', 'description'],
            'cash_movements' => ['description'], 'customer_transactions' => ['notes'],
        ];

        $columns = collect(DB::select(
            "SELECT TABLE_NAME AS t, COLUMN_NAME AS c, DATA_TYPE AS d FROM information_schema.columns
             WHERE TABLE_SCHEMA = DATABASE() AND DATA_TYPE IN ('date', 'datetime', 'timestamp')"
        ))->groupBy('t');

        foreach (self::tables($sandbox) as [$table, $column, $values]) {
            if ($table === 'audit_logs') {
                continue;   // فارغ قبل التسليم
            }
            $set = [];
            foreach ($columns[$table] ?? [] as $c) {
                $set[$c->c] = DB::raw($c->d === 'date'
                    ? "`{$c->c}` + INTERVAL {$days} DAY"
                    : "CASE WHEN `{$c->c}` >= '{$dayStart}' THEN `{$c->c}` + INTERVAL {$minutes} MINUTE ELSE `{$c->c}` + INTERVAL {$days} DAY END");
            }
            if ($days > 0) {
                foreach ($texts[$table] ?? [] as $c) {
                    $set[$c] = DB::raw($renumber($c));
                }
            }
            if ($set) {
                DB::table($table)->whereIn($column, $values)->update($set);
            }
        }
        $sandbox->refresh();
    }
}
