@extends('layouts.auth')

@section('title', 'النسخة التجريبية')

@section('content')
    <h2>جرّب النظام بنفسك</h2>
    <p class="lead">ندخلك إلى صيدلية وهمية خاصة بك، فيها أصناف ومبيعات أسبوعين. بِع، واشترِ، وعدّل كما تريد: لا أحد غيرك يرى ما تفعله.</p>

    @if (session('error') || $errors->any())
        <div class="alert bad" role="alert"><span>{{ session('error') ?: $errors->first() }}</span></div>
    @endif

    <form method="POST" action="{{ route('demo.start') }}" data-once>
        @csrf
        <input type="hidden" name="role" value="owner">
        <button type="submit" class="btn"><span class="spinner" aria-hidden="true"></span>ادخل كصاحب صيدلية</button>
        <p class="demo-note">كل شيء: التقارير والمخزون والخزائن والفروع.</p>
    </form>

    <form method="POST" action="{{ route('demo.start') }}" data-once>
        @csrf
        <input type="hidden" name="role" value="cashier">
        <button type="submit" class="btn demo-alt"><span class="spinner" aria-hidden="true"></span>ادخل ككاشير</button>
        <p class="demo-note">نقطة البيع والوردية فقط، كما يراها الموظف.</p>
    </form>

    <div class="divider"></div>
    <div class="help">
        <span>كل البيانات وهمية. نسختك تُحذف تلقائياً بعد {{ config('demo.hours') }} ساعات، فلا تدخل بيانات حقيقية.</span>
    </div>

    <style>
        .demo-note { margin: 8px 0 22px; color: var(--muted); font-size: 14px; }
        .btn.demo-alt { background: #fff; color: var(--teal); border: 1.5px solid var(--teal); box-shadow: none; }
        .btn.demo-alt:hover { background: var(--teal-soft); }
        .btn.demo-alt .spinner { border-color: var(--teal-soft); border-top-color: var(--teal); }
    </style>
@endsection
