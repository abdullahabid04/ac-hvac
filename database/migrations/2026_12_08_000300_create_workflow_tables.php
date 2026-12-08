<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workflows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('description', 500)->nullable();
            $table->string('status', 20)->default('active');
            $table->string('failure_policy', 30)->default('continue_and_report');
            $table->string('step_completion', 20)->default('dispatched');
            $table->json('retry_policy')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['organization_id', 'name'], 'workflows_org_name_unique');
            $table->index(['organization_id', 'status']);
        });

        Schema::create('workflow_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('workflow_id')->constrained('workflows')->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->string('step_type', 20)->default('action');
            $table->foreignId('action_definition_id')->nullable()->constrained('action_definitions')->nullOnDelete();
            $table->string('action_type', 40)->nullable();
            $table->json('parameters')->nullable();
            $table->string('target_type', 20)->nullable();
            $table->json('target_config')->nullable();
            $table->unsignedInteger('delay_seconds')->nullable();
            $table->string('name', 120)->nullable();
            $table->timestamps();

            $table->unique(['workflow_id', 'position'], 'workflow_steps_position_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workflow_steps');
        Schema::dropIfExists('workflows');
    }
};
