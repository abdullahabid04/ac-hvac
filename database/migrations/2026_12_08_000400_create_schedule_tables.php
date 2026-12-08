<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('description', 500)->nullable();
            $table->string('run_type', 20);
            $table->foreignId('action_definition_id')->nullable()->constrained('action_definitions')->nullOnDelete();
            $table->foreignId('workflow_id')->nullable()->constrained('workflows')->nullOnDelete();
            $table->string('target_type', 20)->nullable();
            $table->json('target_config')->nullable();
            $table->json('action_parameters')->nullable();
            $table->string('recurrence', 20)->default('once');
            $table->string('time_of_day', 5)->default('09:00');
            $table->unsignedTinyInteger('day_of_week')->nullable();
            $table->unsignedTinyInteger('day_of_month')->nullable();
            $table->date('run_date')->nullable();
            $table->string('timezone', 64);
            $table->string('status', 20)->default('active');
            $table->string('misfire_policy', 30)->default('run_once');
            $table->unsignedInteger('misfire_grace_minutes')->default(60);
            $table->string('overlap_policy', 20)->default('skip');
            $table->timestamp('next_run_at')->nullable();
            $table->timestamp('last_run_at')->nullable();
            $table->timestamp('last_dispatched_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['organization_id', 'status']);
            $table->index(['status', 'next_run_at']);
        });

        Schema::create('schedule_occurrences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('schedule_id')->constrained('schedules')->cascadeOnDelete();
            $table->string('occurrence_key', 64);
            $table->timestamp('scheduled_for');
            $table->string('status', 30)->default('pending');
            // The foreign key is added by the execution-table migration, which
            // runs after execution_runs exists (circular reference avoidance).
            $table->unsignedBigInteger('execution_run_id')->nullable();
            $table->string('note', 255)->nullable();
            $table->timestamp('dispatched_at')->nullable();
            $table->timestamps();

            $table->unique(['schedule_id', 'occurrence_key'], 'schedule_occurrences_unique');
            $table->index(['organization_id', 'status']);
            $table->index('execution_run_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('schedule_occurrences');
        Schema::dropIfExists('schedules');
    }
};
