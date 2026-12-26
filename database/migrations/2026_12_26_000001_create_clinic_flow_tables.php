<?php

use Database\Seeders\RolesSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * HiKeVet Flow, etapa 1: vizita ca episod unic, incaperi, sarcini cu istoric, alerte repetate, telefoanele echipei si
 * PIN-ul fiecarui angajat. Coloanele softvet_* raman goale acum; sunt locul legaturii cu SoftVet in etapa ERP.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('pin_hash')->nullable();
            $table->timestamp('pin_set_at')->nullable();
            $table->unsignedTinyInteger('pin_failures')->default(0);
            $table->timestamp('pin_locked_until')->nullable();
        });

        Schema::create('rooms', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('kind', 20)->default('cabinet');
            $table->string('status', 20)->default('disponibil');
            $table->timestamp('status_changed_at')->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->boolean('auto_cleaning')->default(true);
            $table->timestamps();
        });

        Schema::create('visits', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->foreignId('appointment_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->foreignId('pet_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('client_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('team_member_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('room_id')->nullable()->constrained()->nullOnDelete();
            $table->string('pet_name', 120)->nullable();
            $table->string('pet_species', 30)->nullable();
            $table->string('client_name', 190)->nullable();
            $table->string('client_phone', 60)->nullable();
            $table->string('reason', 500)->nullable();
            $table->string('priority', 20)->default('normala');
            $table->string('status', 30)->default('asteptare')->index();
            $table->string('financial_status', 20)->default('deschis')->index();
            $table->string('finance_exception', 30)->nullable();
            $table->string('finance_note', 500)->nullable();
            $table->boolean('walk_in')->default(false);
            $table->timestamp('arrived_at')->nullable()->index();
            $table->timestamp('called_at')->nullable();
            $table->timestamp('clinical_closed_at')->nullable();
            $table->foreignId('clinical_closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('clinical_override', 500)->nullable();
            $table->timestamp('closed_at')->nullable()->index();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('softvet_ref', 60)->nullable()->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('visit_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('visit_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 30);
            $table->string('from_value', 60)->nullable();
            $table->string('to_value', 60)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('user_name', 120)->nullable();
            $table->string('note', 500)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['visit_id', 'created_at']);
        });

        Schema::create('task_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('kind', 20)->default('medical');
            $table->string('priority', 20)->default('normala');
            $table->string('eligible_role', 30)->nullable();
            $table->string('room_kind', 20)->nullable();
            $table->foreignId('service_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('requires_validation')->default(false);
            $table->boolean('mandatory')->default(true);
            $table->text('instructions')->nullable();
            $table->json('checklist')->nullable();
            $table->unsignedSmallInteger('claim_minutes')->nullable();
            $table->unsignedSmallInteger('start_minutes')->nullable();
            $table->unsignedSmallInteger('done_minutes')->nullable();
            $table->unsignedSmallInteger('repeat_every_minutes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('clinic_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('visit_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('template_id')->nullable()->constrained('task_templates')->nullOnDelete();
            $table->foreignId('service_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('room_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('series_id')->nullable()->index();
            $table->string('kind', 20)->default('medical');
            $table->string('title', 160);
            $table->string('priority', 20)->default('normala')->index();
            $table->string('status', 20)->default('deschisa')->index();
            $table->string('eligible_role', 30)->nullable();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('doctor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('requires_validation')->default(false);
            $table->boolean('mandatory')->default(true);
            $table->text('instructions')->nullable();
            $table->json('checklist')->nullable();
            $table->json('results')->nullable();
            $table->text('notes')->nullable();
            $table->string('status_note', 500)->nullable();
            $table->timestamp('scheduled_at')->nullable()->index();
            $table->timestamp('due_claim_at')->nullable();
            $table->timestamp('due_start_at')->nullable();
            $table->timestamp('due_done_at')->nullable();
            $table->unsignedSmallInteger('repeat_every_minutes')->nullable();
            $table->timestamp('repeat_until')->nullable();
            $table->timestamp('claimed_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('done_at')->nullable();
            $table->timestamp('validated_at')->nullable();
            $table->foreignId('validated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_alert_at')->nullable();
            $table->unsignedInteger('alert_count')->default(0);
            $table->timestamp('escalated_at')->nullable();
            $table->string('overdue_alerted', 20)->nullable();
            $table->unsignedSmallInteger('version')->default(1);
            $table->string('softvet_ref', 60)->nullable()->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'priority']);
        });

        Schema::create('clinic_task_participants', function (Blueprint $table) {
            $table->foreignId('clinic_task_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->primary(['clinic_task_id', 'user_id']);
        });

        Schema::create('clinic_task_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_task_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 30);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('user_name', 120)->nullable();
            $table->string('note', 500)->nullable();
            $table->json('data')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['clinic_task_id', 'created_at']);
        });

        Schema::create('staff_devices', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60);
            $table->string('token_hash', 64)->unique();
            $table->foreignId('current_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('user_since')->nullable();
            $table->timestamp('last_activity_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->string('last_ip', 45)->nullable();
            $table->string('user_agent', 250)->nullable();
            $table->string('push_token', 255)->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('staff_alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('audience', 30)->nullable()->index();
            $table->foreignId('clinic_task_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('visit_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('kind', 30);
            $table->string('priority', 20)->default('normala');
            $table->string('title', 160);
            $table->string('body', 300)->nullable();
            $table->unsignedInteger('round')->default(1);
            $table->timestamp('seen_at')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });

        (new RolesSeeder)->run();
    }

    public function down(): void
    {
        foreach (['staff_alerts', 'staff_devices', 'clinic_task_events', 'clinic_task_participants', 'clinic_tasks', 'task_templates', 'visit_events', 'visits', 'rooms'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['pin_hash', 'pin_set_at', 'pin_failures', 'pin_locked_until']));
    }
};
