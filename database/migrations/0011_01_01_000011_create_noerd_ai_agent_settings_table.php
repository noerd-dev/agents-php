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
        if (Schema::hasTable('noerd_ai_agent_settings')) {
            (new Info(new ConsoleOutput()))->render('The table [noerd_ai_agent_settings] exists already and is left as it is.');

            return;
        }

        Schema::create('noerd_ai_agent_settings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('noerd_tenants')->cascadeOnDelete();
            $table->string('agent');
            $table->foreignId('noerd_user_id')->nullable()->constrained('noerd_users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['tenant_id', 'agent']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('noerd_ai_agent_settings');
    }
};
