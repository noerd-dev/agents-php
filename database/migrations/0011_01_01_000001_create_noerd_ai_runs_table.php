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
        if (Schema::hasTable('noerd_ai_runs')) {
            (new Info(new ConsoleOutput()))->render('The table [noerd_ai_runs] exists already and is left as it is.');

            return;
        }

        Schema::create('noerd_ai_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('noerd_tenants')->cascadeOnDelete();
            $table->foreignId('noerd_user_id')->nullable()->constrained('noerd_users')->nullOnDelete();
            $table->string('agent')->nullable();
            $table->string('status', 16)->default('running');
            $table->string('provider')->nullable();
            $table->string('model')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status']);
            $table->index(['tenant_id', 'started_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('noerd_ai_runs');
    }
};
