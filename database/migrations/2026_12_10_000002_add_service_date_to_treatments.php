<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Data la care s-a facut efectiv serviciul (poate fi inainte de ziua inregistrarii, cand se trece mai tarziu) si,
 * pentru produsele sau exceptiile scazute din punctele de abonament, motivul scris de cel care le-a aprobat.
 * Momentul inregistrarii ramane created_at; registrul de solduri nu se dateaza retroactiv.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('treatments', function (Blueprint $table) {
            $table->date('performed_on')->nullable()->after('notes');
            $table->string('exception_reason', 500)->nullable()->after('performed_on');
        });
    }

    public function down(): void
    {
        Schema::table('treatments', function (Blueprint $table) {
            $table->dropColumn(['performed_on', 'exception_reason']);
        });
    }
};
