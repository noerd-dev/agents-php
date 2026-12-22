<?php

declare(strict_types=1);

use Illuminate\Console\View\Components\Info;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Console\Output\ConsoleOutput;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('noerd_ai_usage_limits')) {
            (new Info(new ConsoleOutput()))->render('The table [noerd_ai_usage_limits] exists already and is left as it is.');

            return;
        }

        Schema::create('noerd_ai_usage_limits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->unique()->constrained('noerd_tenants')->cascadeOnDelete();
            $table->decimal('monthly_limit_usd', 10, 2)->nullable();
            $table->boolean('unlimited')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('noerd_ai_usage_limits');
    }
};
