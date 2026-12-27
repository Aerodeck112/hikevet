<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;

/** Cache-ul vechi al setarilor tinea cheile secrete decriptate; de la 0.9.7 se pastreaza criptate (settings.all.v2). */
return new class extends Migration
{
    public function up(): void
    {
        try {
            Cache::forget('settings.all');
        } catch (Throwable) {
            // fara cache configurat nu e nimic de sters
        }
    }

    public function down(): void {}
};
