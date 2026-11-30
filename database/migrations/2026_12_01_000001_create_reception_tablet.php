<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Tableta de receptie: dispozitivele asociate, comenzile trimise din admin si slide-urile din pauza. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tablet_devices', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('token_hash', 64)->unique();
            $table->string('screen', 30)->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->string('last_ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });

        Schema::create('tablet_commands', function (Blueprint $table) {
            $table->id();
            $table->string('type', 30); // consent, contract, idle, reload
            $table->json('payload')->nullable();
            $table->foreignId('device_id')->nullable()->constrained('tablet_devices')->cascadeOnDelete();
            $table->foreignId('claimed_by')->nullable()->constrained('tablet_devices')->nullOnDelete();
            $table->timestamp('claimed_at')->nullable();
            $table->timestamp('expires_at')->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('tablet_slides', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 20)->default('reclama'); // certificare, reclama, anunt
            $table->string('title', 160);
            $table->string('caption', 300)->nullable();
            $table->string('media_path')->nullable();
            $table->string('media_type', 10)->default('image'); // image, video
            $table->unsignedSmallInteger('duration_seconds')->nullable();
            $table->unsignedInteger('sort')->default(0);
            $table->boolean('active')->default(true);
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tablet_slides');
        Schema::dropIfExists('tablet_commands');
        Schema::dropIfExists('tablet_devices');
    }
};
