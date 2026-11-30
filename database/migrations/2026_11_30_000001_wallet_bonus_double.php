<?php

use Illuminate\Database\Migrations\Migration;

/**
 * Versiunea 0.7.1 aplica aici o regula de bonus gresita (bonus dublu). Regula corecta si recalcularea soldurilor
 * sunt in migrarea 2026_11_30_000002_wallet_rule_sync, care corecteaza si soldurile scrise de 0.7.1, daca a rulat.
 * Fisierul ramane, gol, ca instalarile care au rulat deja 0.7.1 sa nu vada o migrare lipsa.
 */
return new class extends Migration
{
    public function up(): void {}

    public function down(): void {}
};
