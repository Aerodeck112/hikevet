<?php

use App\Support\MailSender;
use App\Support\Settings;
use Illuminate\Database\Migrations\Migration;

/**
 * Emailurile site-ului plecau cu expeditorul contact@hikevet.com de pe serverul hikevet.ro. Titan (care gazduieste
 * hikevet.com) le respingea: „sender domain does not pass spf requirements”. La actualizare, daca expeditorul nu este
 * pe domeniul site-ului si nu a fost ales din admin, se trece pe o adresa a domeniului site-ului (de exemplu
 * site@hikevet.ro), iar raspunsurile clientilor merg in continuare la contact@hikevet.com.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (trim((string) Settings::get('mail.from_address', '')) !== '' || MailSender::warning() === null) {
            return;
        }
        Settings::set('mail.from_address', MailSender::suggested());
        if (trim((string) Settings::get('mail.reply_to', '')) === '') {
            Settings::set('mail.reply_to', 'contact@hikevet.com');
        }
    }

    public function down(): void {}
};
