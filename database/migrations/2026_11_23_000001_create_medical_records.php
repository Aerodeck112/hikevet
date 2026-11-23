<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ERP, modulul 1: fisa pacientului, consultatii, atasamente si fluxul de receptie.
 * Coloanele softvet_* pastreaza legatura cu inregistrarile mutate din SoftVet (import repetabil, fara dubluri).
 */
return new class extends Migration
{
    public function up(): void
    {
        // Proprietarii adusi din SoftVet nu au toti email; fara email doar nu se pot autentifica in cont.
        Schema::table('users', function (Blueprint $table) {
            $table->string('email')->nullable()->change();
            $table->string('company_name', 190)->nullable()->after('name');
            $table->string('softvet_uid', 36)->nullable()->unique();
        });

        Schema::table('pets', function (Blueprint $table) {
            $table->unsignedInteger('record_number')->nullable()->unique()->after('id');
            $table->string('color', 60)->nullable();
            $table->string('blood_type', 30)->nullable();
            $table->string('carnet_number', 40)->nullable();
            $table->string('passport_number', 40)->nullable();
            $table->date('sterilized_at')->nullable();
            $table->boolean('annual_vaccination')->default(false);
            $table->unsignedTinyInteger('vaccination_month')->nullable();
            $table->boolean('rabies_vaccinated')->default(false);
            $table->string('allergies')->nullable();
            $table->string('chronic_conditions')->nullable();
            $table->boolean('special_diet')->default(false);
            $table->boolean('aggressive')->default(false);
            $table->date('deceased_at')->nullable();
            $table->boolean('is_deceased')->default(false);
            $table->boolean('euthanized')->default(false);
            $table->text('internal_notes')->nullable();
            $table->string('softvet_uid', 36)->nullable()->unique();
        });

        Schema::create('consultations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pet_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('team_member_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('appointment_id')->nullable()->constrained()->nullOnDelete();
            $table->string('doctor_name', 120)->nullable();
            $table->dateTime('occurred_at')->index();
            $table->string('status', 20)->default('open')->index();
            $table->text('reason')->nullable();
            $table->text('history')->nullable();
            $table->decimal('temperature', 4, 1)->nullable();
            $table->decimal('weight_kg', 6, 2)->nullable();
            $table->decimal('body_condition', 3, 1)->nullable();
            $table->string('skin', 250)->nullable();
            $table->string('mucous', 120)->nullable();
            $table->string('lymph_nodes', 160)->nullable();
            $table->string('pulse', 120)->nullable();
            $table->string('respiration', 120)->nullable();
            $table->text('exam')->nullable();
            $table->text('assessment')->nullable();
            $table->text('diagnosis')->nullable();
            $table->text('diagnosis_confirmed')->nullable();
            $table->string('anesthesia', 250)->nullable();
            $table->text('treatment')->nullable();
            $table->text('plan')->nullable();
            $table->text('recommendations')->nullable();
            $table->string('services_text', 500)->nullable();
            $table->text('internal_notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->unsignedBigInteger('softvet_id')->nullable()->unique();
            $table->timestamps();
            $table->index(['pet_id', 'occurred_at']);
        });

        Schema::create('consultation_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pet_id')->constrained()->cascadeOnDelete();
            $table->foreignId('consultation_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 20)->default('document');
            $table->string('title', 190)->nullable();
            $table->string('path');
            $table->string('original_name')->nullable();
            $table->string('mime', 100)->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Fluxul de receptie: programat -> asteptare -> cabinet -> de incasat -> finalizat (sau anulat).
        Schema::table('appointments', function (Blueprint $table) {
            $table->foreignId('pet_id')->nullable()->constrained()->nullOnDelete();
            $table->string('flow_status', 20)->default('programat')->index();
            $table->timestamp('flow_changed_at')->nullable();
            $table->string('softvet_uid', 36)->nullable()->unique();
        });

        Schema::create('appointment_flow_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('appointment_id')->constrained()->cascadeOnDelete();
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('user_name', 120)->nullable();
            $table->string('note', 190)->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appointment_flow_events');
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropUnique(['softvet_uid']);
            $table->dropConstrainedForeignId('pet_id');
            $table->dropColumn(['flow_status', 'flow_changed_at', 'softvet_uid']);
        });
        Schema::dropIfExists('consultation_attachments');
        Schema::dropIfExists('consultations');
        Schema::table('pets', function (Blueprint $table) {
            $table->dropUnique(['record_number']);
            $table->dropUnique(['softvet_uid']);
            $table->dropColumn(['record_number', 'color', 'blood_type', 'carnet_number', 'passport_number', 'sterilized_at',
                'annual_vaccination', 'vaccination_month', 'rabies_vaccinated', 'allergies', 'chronic_conditions', 'special_diet',
                'aggressive', 'deceased_at', 'is_deceased', 'euthanized', 'internal_notes', 'softvet_uid']);
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['softvet_uid']);
            $table->dropColumn(['company_name', 'softvet_uid']);
        });
    }
};
