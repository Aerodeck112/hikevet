<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cardurile fizice tiparite: carduri cadou (HKV-C-...) si carduri de abonament (HKV-A-...).
 * Primele 20 de serii din fiecare tip sunt cele din fisierele de tipar si se adauga aici ca disponibile.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gift_cards', function (Blueprint $table) {
            $table->id();
            $table->string('serial', 20)->unique();
            $table->string('status', 20)->default('disponibil')->index();
            $table->decimal('value', 10, 2)->nullable();
            $table->decimal('balance', 10, 2)->default(0);
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('activated_at')->nullable();
            $table->foreignId('activated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('gift_card_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gift_card_id')->constrained('gift_cards')->cascadeOnDelete();
            $table->string('type', 20); // activare, folosire, anulare
            $table->decimal('amount', 10, 2);
            $table->decimal('balance_after', 10, 2);
            $table->string('note', 255)->nullable();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('subscription_cards', function (Blueprint $table) {
            $table->id();
            $table->string('serial', 20)->unique();
            $table->string('status', 20)->default('disponibil')->index();
            $table->foreignId('contract_id')->nullable()->constrained('contracts')->nullOnDelete();
            $table->timestamp('assigned_at')->nullable();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        $now = now();
        foreach (['gift_cards' => 'HKV-C-', 'subscription_cards' => 'HKV-A-'] as $table => $prefix) {
            $rows = [];
            for ($i = 1; $i <= 20; $i++) {
                $rows[] = ['serial' => $prefix.str_pad((string) $i, 6, '0', STR_PAD_LEFT), 'status' => 'disponibil', 'created_at' => $now, 'updated_at' => $now];
            }
            DB::table($table)->insertOrIgnore($rows);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_cards');
        Schema::dropIfExists('gift_card_movements');
        Schema::dropIfExists('gift_cards');
    }
};
