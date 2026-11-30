<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Filament\Pages\ClinicSettings;
use App\Support\MailSender;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

/** Emailurile pleaca de pe domeniul site-ului; raspunsurile merg la adresa clinicii. */
class MailSenderTest extends TestCase
{
    use RefreshDatabase;

    public function test_sender_on_another_domain_is_flagged_and_a_site_address_is_suggested(): void
    {
        config(['app.url' => 'https://hikevet.ro', 'mail.from.address' => 'contact@hikevet.com', 'mail.mailers.smtp.username' => 'notificari@hikevet.ro']);
        $this->assertStringContainsString('hikevet.ro', (string) MailSender::warning());
        $this->assertSame('notificari@hikevet.ro', MailSender::suggested());

        config(['mail.mailers.smtp.username' => 'altcineva@gmail.com']);
        $this->assertSame('site@hikevet.ro', MailSender::suggested());

        config(['mail.from.address' => 'site@hikevet.ro']);
        $this->assertNull(MailSender::warning());

        // Trimis direct prin Titan, cu contul contact@hikevet.com: nu e nevoie de schimbare.
        config(['mail.default' => 'smtp', 'mail.from.address' => 'contact@hikevet.com', 'mail.mailers.smtp.username' => 'contact@hikevet.com', 'mail.mailers.smtp.host' => 'smtp.titan.email']);
        $this->assertNull(MailSender::warning());
        config(['mail.mailers.smtp.host' => 'mail.hikevet.ro']);
        $this->assertNotNull(MailSender::warning());
    }

    public function test_admin_settings_change_the_sender_and_reply_to_of_every_email(): void
    {
        Settings::set('mail.from_address', 'site@hikevet.ro');
        Settings::set('mail.reply_to', 'contact@hikevet.com');
        MailSender::apply();

        $sent = null;
        Event::listen(MessageSending::class, function (MessageSending $e) use (&$sent) { $sent = $e->message; });
        Mail::raw('Test', fn ($m) => $m->to('client@example.com')->subject('Test'));

        $this->assertSame('site@hikevet.ro', $sent->getFrom()[0]->getAddress());
        $this->assertSame('contact@hikevet.com', $sent->getReplyTo()[0]->getAddress());
    }

    public function test_settings_page_shows_the_section_and_sends_a_test_email(): void
    {
        $this->seedBusiness();
        $admin = $this->staff(Role::SuperAdmin);
        $this->actingAs($admin)->get(ClinicSettings::getUrl())->assertOk()->assertSee('Emailuri trimise de site');
        Mail::fake();
        Livewire::test(ClinicSettings::class)->callAction('testMail', ['to' => 'test@example.com'])->assertHasNoActionErrors();
    }
}
