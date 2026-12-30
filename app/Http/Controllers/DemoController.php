<?php

namespace App\Http\Controllers;

use App\Models\DemoSandbox;
use App\Services\DemoPharmacy;
use App\Support\PermissionCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** دخول زائر النسخة التجريبية (المسارات غير موجودة عندما DEMO_MODE=false) */
class DemoController extends Controller
{
    private const ROLES = [
        'owner'   => PermissionCatalog::OWNER_ROLE,
        'cashier' => PermissionCatalog::CASHIER_ROLE,
    ];

    /** صيدلية جديدة خاصة بالزائر */
    public function start(Request $request): RedirectResponse
    {
        $role = $request->validate(['role' => 'required|in:owner,cashier'])['role'];

        // من عاد إلى صفحة الدخول ومعه صيدلية ما زالت صالحة يرجع إليها
        $box = $this->mine($request) ?? DemoPharmacy::claim();
        if (!$box) {
            return redirect()->route('login')->with('error', 'كل النسخ التجريبية مشغولة الآن. جرّب بعد قليل.');
        }

        return $this->enter($request, $box, $role);
    }

    /** التبديل بين صاحب الصيدلية والكاشير داخل نفس الصيدلية */
    public function switch(Request $request): RedirectResponse
    {
        $role = $request->validate(['role' => 'required|in:owner,cashier'])['role'];
        $box = $this->mine($request);

        return $box ? $this->enter($request, $box, $role) : redirect()->route('login');
    }

    /** رقم الصيدلية محفوظ في جلسة الزائر على الخادم، ولا يُقرأ من الطلب */
    private function mine(Request $request): ?DemoSandbox
    {
        return DemoSandbox::whereKey($request->session()->get('demo_sandbox'))->where('expires_at', '>', now())->first();
    }

    private function enter(Request $request, DemoSandbox $box, string $role): RedirectResponse
    {
        // الزائر قد يكون أوقف حساب الكاشير أثناء التجربة
        $user = $box->user(self::ROLES[$role]) ?? $box->user(self::ROLES['owner']);
        if (!$user) {
            $request->session()->forget('demo_sandbox');

            return redirect()->route('login')->with('error', 'انتهت هذه النسخة. ابدأ نسخة جديدة.');
        }

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put('demo_sandbox', $box->id);

        return redirect()->route($role === 'cashier' ? 'pos.index' : 'dashboard');
    }
}
