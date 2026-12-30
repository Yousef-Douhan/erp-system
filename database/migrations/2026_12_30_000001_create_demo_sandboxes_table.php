<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * صيدليات النسخة التجريبية. الحذف التلقائي يشمل الصيدليات المسجلة هنا فقط،
 * فلا يمكن أن يصل إلى صيدلية حقيقية.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('demo_sandboxes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->unique()->constrained()->cascadeOnDelete();
            $table->timestamp('claimed_at')->nullable()->index();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('demo_sandboxes');
    }
};
