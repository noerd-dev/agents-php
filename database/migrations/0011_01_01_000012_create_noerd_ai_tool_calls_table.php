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
        if (Schema::hasTable('noerd_ai_tool_calls')) {
            (new Info(new ConsoleOutput()))->render('The table [noerd_ai_tool_calls] exists already and is left as it is.');

            return;
        }

        Schema::create('noerd_ai_tool_calls', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('noerd_tenants')->cascadeOnDelete();
            $table->foreignId('ai_run_id')->nullable()->constrained('noerd_ai_runs')->nullOnDelete();
            $table->unsignedBigInteger('noerd_user_id')->nullable();
            $table->string('agent');
            $table->string('tool');
            $table->json('arguments')->nullable();
            $table->string('status', 16);
            $table->text('message')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['tenant_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('noerd_ai_tool_calls');
    }
};
