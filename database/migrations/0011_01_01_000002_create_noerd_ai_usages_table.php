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
        if (Schema::hasTable('noerd_ai_usages')) {
            (new Info(new ConsoleOutput()))->render('The table [noerd_ai_usages] exists already and is left as it is.');

            return;
        }

        Schema::create('noerd_ai_usages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ai_run_id')->constrained('noerd_ai_runs')->cascadeOnDelete();
            $table->unsignedInteger('prompt_tokens')->default(0);
            $table->unsignedInteger('completion_tokens')->default(0);
            $table->unsignedInteger('total_tokens')->default(0);
            $table->decimal('cost_usd', 12, 6)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('noerd_ai_usages');
    }
};
