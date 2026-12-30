<?php

namespace App\Console\Commands;

use App\Models\DemoSandbox;
use App\Services\DemoPharmacy;
use Illuminate\Console\Command;

class DemoMaintain extends Command
{
    protected $signature = 'demo:maintain {--fill= : عدد الصيدليات الجاهزة المطلوب (الافتراضي من الإعدادات)}';
    protected $description = 'النسخة التجريبية: حذف الصيدليات المنتهية وتجهيز صيدليات جديدة';

    public function handle(): int
    {
        if (!config('demo.enabled')) {
            $this->error('النسخة التجريبية مغلقة (DEMO_MODE=false).');

            return self::FAILURE;
        }

        $pruned = DemoPharmacy::pruneExpired();
        $missing = max(0, (int) ($this->option('fill') ?? config('demo.pool')) - DemoSandbox::whereNull('claimed_at')->count());
        for ($i = 0; $i < $missing; $i++) {
            DemoPharmacy::create();
        }
        $this->info("حُذف {$pruned}، أُنشئ {$missing}.");

        return self::SUCCESS;
    }
}
