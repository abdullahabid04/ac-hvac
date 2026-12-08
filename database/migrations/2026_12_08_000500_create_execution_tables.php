<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('execution_runs', function (Blueprint $table) {
            $table->id();
            $table->uuid('run_uid')->unique();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('run_type', 20);
            $table->string('source', 30)->default('manual');
            $table->foreignId('action_definition_id')->nullable()->constrained('action_definitions')->nullOnDelete();
            $table->foreignId('workflow_id')->nullable()->constrained('workflows')->nullOnDelete();
            $table->foreignId('schedule_id')->nullable()->constrained('schedules')->nullOnDelete();
            $table->foreignId('schedule_occurrence_id')->nullable()->constrained('schedule_occurrences')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 30)->default('pending');
            $table->string('failure_policy', 30)->nullable();
            $table->string('step_completion', 20)->nullable();
            $table->json('retry_policy')->nullable();
            $table->json('config_snapshot');
            $table->json('target_snapshot')->nullable();
            $table->string('target_type', 20)->nullable();
            $table->json('target_config')->nullable();
            $table->unsignedInteger('targets_total')->default(0);
            $table->unsignedInteger('count_confirmed')->default(0);
            $table->unsignedInteger('count_failed')->default(0);
            $table->unsignedInteger('count_expired')->default(0);
            $table->unsignedInteger('count_skipped')->default(0);
            $table->unsignedInteger('count_cancelled')->default(0);
            $table->unsignedInteger('count_pending')->default(0);
            $table->unsignedInteger('count_awaiting_delivery')->default(0);
            $table->unsignedInteger('count_awaiting_confirmation')->default(0);
            $table->unsignedInteger('count_delivered')->default(0);
            $table->unsignedInteger('current_step')->default(0);
            $table->unsignedInteger('total_steps')->default(0);
            $table->timestamp('available_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('dispatch_completed_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->string('failure_reason', 255)->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'status', 'created_at'], 'execution_runs_org_status_idx');
            $table->index(['organization_id', 'run_type']);
            $table->index(['status', 'available_at']);
        });

        Schema::create('execution_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('execution_run_id')->constrained('execution_runs')->cascadeOnDelete();
            $table->foreignId('workflow_step_id')->nullable()->constrained('workflow_steps')->nullOnDelete();
            $table->unsignedInteger('step_position')->default(0);
            $table->foreignId('ac_unit_id')->constrained('ac_units')->cascadeOnDelete();
            $table->foreignId('device_id')->nullable()->constrained('devices')->nullOnDelete();
            $table->foreignUuid('ac_command_id')->nullable()->constrained('ac_commands')->nullOnDelete();
            $table->string('action_type', 40);
            $table->json('parameters')->nullable();
            $table->json('target_snapshot')->nullable();
            $table->string('status', 30)->default('pending');
            $table->unsignedInteger('attempt_count')->default(0);
            $table->timestamp('last_attempt_at')->nullable();
            $table->timestamp('next_retry_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->string('failure_code', 60)->nullable();
            $table->string('failure_message', 500)->nullable();
            $table->json('last_reported')->nullable();
            $table->timestamps();

            $table->unique(['execution_run_id', 'step_position', 'ac_unit_id'], 'execution_items_target_unique');
            $table->index(['organization_id', 'status']);
            $table->index(['execution_run_id', 'status']);
            $table->index(['ac_unit_id', 'status']);
            $table->index(['status', 'next_retry_at']);
        });

        Schema::create('execution_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('execution_item_id')->constrained('execution_items')->cascadeOnDelete();
            $table->unsignedInteger('attempt_no');
            $table->string('trigger', 20)->default('automatic');
            $table->string('status', 30)->default('started');
            $table->foreignUuid('ac_command_id')->nullable()->constrained('ac_commands')->nullOnDelete();
            $table->json('requested')->nullable();
            $table->string('failure_code', 60)->nullable();
            $table->string('failure_message', 500)->nullable();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->unique(['execution_item_id', 'attempt_no'], 'execution_attempts_unique');
        });

        Schema::create('execution_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('execution_run_id')->nullable()->constrained('execution_runs')->cascadeOnDelete();
            $table->foreignId('execution_item_id')->nullable()->constrained('execution_items')->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event_type', 50);
            $table->string('message', 500)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'created_at'], 'execution_events_org_created_idx');
            $table->index(['execution_run_id', 'created_at']);
        });

        // Deferred foreign key: schedule_occurrences was created before execution_runs.
        Schema::table('schedule_occurrences', function (Blueprint $table) {
            $table->foreign('execution_run_id', 'schedule_occurrences_run_foreign')
                ->references('id')
                ->on('execution_runs')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('schedule_occurrences', function (Blueprint $table) {
            $table->dropForeign('schedule_occurrences_run_foreign');
        });

        Schema::dropIfExists('execution_events');
        Schema::dropIfExists('execution_attempts');
        Schema::dropIfExists('execution_items');
        Schema::dropIfExists('execution_runs');
    }
};
