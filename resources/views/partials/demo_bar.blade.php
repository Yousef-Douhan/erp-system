{{-- شريط النسخة التجريبية (يظهر فقط عندما DEMO_MODE=true) --}}
@php($demoCashier = auth()->user()?->hasRole(\App\Support\PermissionCatalog::CASHIER_ROLE))
<div class="demo-bar" role="note">
    <span><strong>نسخة تجريبية</strong> ببيانات وهمية، خاصة بك وتُحذف بعد {{ config('demo.hours') }} ساعات من دخولك.</span>
    <form method="POST" action="{{ route('demo.switch') }}">
        @csrf
        <input type="hidden" name="role" value="{{ $demoCashier ? 'owner' : 'cashier' }}">
        <button type="submit">{{ $demoCashier ? 'شاهدها كصاحب صيدلية' : 'شاهدها ككاشير' }}</button>
    </form>
</div>
<style>
    .demo-bar { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px 16px; padding: 10px 16px; margin-bottom: 16px; border-radius: 12px; background: #FCF1DF; color: #6B3F04; font-size: 14px; }
    .demo-bar button { padding: 6px 14px; border-radius: 8px; border: 1px solid #9A5A06; background: #fff; color: #6B3F04; font-weight: 600; cursor: pointer; }
    @media print { .demo-bar { display: none; } }
</style>
