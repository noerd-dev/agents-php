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
        if (Schema::hasTable('noerd_ai_agent_users')) {
            (new Info(new ConsoleOutput()))->render('The table [noerd_ai_agent_users] exists already and is left as it is.');

            return;
        }

        Schema::create('noerd_ai_agent_users', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('noerd_user_id')->unique()->constrained('noerd_users')->cascadeOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('noerd_ai_agent_users');
    }
};
