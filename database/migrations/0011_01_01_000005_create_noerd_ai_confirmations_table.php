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
        if (Schema::hasTable('noerd_ai_confirmations')) {
            (new Info(new ConsoleOutput()))->render('The table [noerd_ai_confirmations] exists already and is left as it is.');

            return;
        }

        Schema::create('noerd_ai_confirmations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('type');
            $table->string('scope');
            $table->foreignId('depends_on_id')->nullable()->constrained('noerd_ai_confirmations')->nullOnDelete();
            $table->string('status')->default('pending');
            $table->string('subject_type')->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('result_type')->nullable();
            $table->unsignedBigInteger('result_id')->nullable();
            $table->json('payload')->nullable();
            $table->string('summary')->nullable();
            $table->boolean('auto_applied')->default(false);
            $table->foreignId('decided_by')->nullable()->constrained('noerd_users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('noerd_tenants')->cascadeOnDelete();
            $table->index(['tenant_id', 'status']);
            $table->index(['tenant_id', 'type']);
            $table->index(['tenant_id', 'scope', 'status']);
            $table->index(['subject_type', 'subject_id']);
            $table->index(['result_type', 'result_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('noerd_ai_confirmations');
    }
};
