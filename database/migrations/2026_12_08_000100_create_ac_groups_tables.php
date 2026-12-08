<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ac_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('description', 500)->nullable();
            $table->string('status', 20)->default('active');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['organization_id', 'name'], 'ac_groups_org_name_unique');
            $table->index(['organization_id', 'status']);
        });

        Schema::create('ac_group_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ac_group_id')->constrained('ac_groups')->cascadeOnDelete();
            $table->foreignId('ac_unit_id')->constrained('ac_units')->cascadeOnDelete();
            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['ac_group_id', 'ac_unit_id'], 'ac_group_members_unique');
            $table->index(['organization_id', 'ac_unit_id']);
        });

        Schema::create('ac_group_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ac_group_id')->constrained('ac_groups')->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('ac_unit_id')->nullable()->constrained('ac_units')->nullOnDelete();
            $table->string('event_type', 40);
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->string('reason', 255)->nullable();
            $table->timestamps();

            $table->index(['ac_group_id', 'created_at']);
            $table->index(['organization_id', 'event_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ac_group_events');
        Schema::dropIfExists('ac_group_members');
        Schema::dropIfExists('ac_groups');
    }
};
