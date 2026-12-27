<?php

use Database\Seeders\RolesSeeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Completeaza rolul „assistant” si drepturile fluxului clinic pe instalarile unde migrarea din 0.9.0 a rulat cu lista
 * veche de roluri. Nu schimba drepturile date deja.
 */
return new class extends Migration
{
    public function up(): void
    {
        RolesSeeder::ensure();
    }

    public function down(): void {}
};
