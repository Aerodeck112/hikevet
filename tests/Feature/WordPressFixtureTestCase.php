<?php

namespace Tests\Feature;

use App\Enums\BalanceType;
use App\Enums\ConsentStatus;
use App\Enums\ContractStatus;
use App\Enums\Role;
use App\Models\Consent;
use App\Models\Contract;
use App\Models\ContractStatusHistory;
use App\Models\ImportBatch;
use App\Models\LegacyFile;
use App\Models\SterilizationAppointment;
use App\Models\SterilizationCase;
use App\Models\User;
use App\Services\Campaign\CampaignCases;
use App\Services\Import\SterilizationImporter;
use App\Services\Import\WordPressCoreImporter;
use App\Services\Import\WordPressSource;
use App\Services\Sterilization\ArchiveExporter;
use App\Services\Subscriptions\SubscriptionActivation;
use App\Services\Wallet\WalletLedger;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use LogicException;
use Tests\TestCase;

/**
 * Baza sursa WordPress SINTETICA, construita dupa schemele reale din pluginuri (database/import-spec/wp-tables.json).
 * Niciun rand de aici nu provine din date reale. Folosita de testele de import si de mutarea fara terminal.
 */
abstract class WordPressFixtureTestCase extends TestCase
{
    use RefreshDatabase;

    protected const P = 'wpx7_';

    protected string $uploads;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBusiness();
        config(['database.connections.wp' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => false]]);
        DB::purge('wp');
        $this->buildSource();
    }

    protected function tearDown(): void
    {
        if (isset($this->uploads) && is_dir($this->uploads)) {
            array_map('unlink', glob($this->uploads.'/2026/08/*') ?: []);
            array_map('unlink', glob($this->uploads.'/hikevet-contracte/*') ?: []);
            @rmdir($this->uploads.'/hikevet-contracte');
            @rmdir($this->uploads.'/2026/08');
            @rmdir($this->uploads.'/2026');
            @rmdir($this->uploads);
        }
        parent::tearDown();
    }

    protected function buildSource(): void
    {
        $schema = Schema::connection('wp');
        foreach (json_decode(file_get_contents(database_path('import-spec/wp-tables.json')), true) as $table => $spec) {
            $schema->create(self::P.$table, function (Blueprint $t) use ($spec) {
                foreach ($spec['columns'] as $column) {
                    $column['name'] === 'id' ? $t->unsignedBigInteger('id')->primary() : $t->text($column['name'])->nullable();
                }
            });
        }
        $schema->create(self::P.'users', fn (Blueprint $t) => [$t->unsignedBigInteger('ID')->primary(), $t->string('user_email'), $t->string('user_pass'), $t->string('display_name'), $t->string('user_registered')]);
        $schema->create(self::P.'usermeta', fn (Blueprint $t) => [$t->id('umeta_id'), $t->unsignedBigInteger('user_id'), $t->string('meta_key'), $t->text('meta_value')->nullable()]);
        $schema->create(self::P.'posts', fn (Blueprint $t) => [$t->unsignedBigInteger('ID')->primary(), $t->string('post_type'), $t->string('post_title')->nullable(), $t->string('post_date'), $t->string('post_modified')->nullable()]);
        $schema->create(self::P.'postmeta', fn (Blueprint $t) => [$t->id('meta_id'), $t->unsignedBigInteger('post_id'), $t->string('meta_key'), $t->text('meta_value')->nullable()]);
        $schema->create(self::P.'options', fn (Blueprint $t) => [$t->id('option_id'), $t->string('option_name'), $t->text('option_value')->nullable()]);

        $wp = DB::connection('wp');

        // Client cu doua animale (unul arhivat), parola phpass ("parola-test-123" nu este stocata nicaieri in clar).
        $wp->table(self::P.'users')->insert(['ID' => 41, 'user_email' => 'Client.Import@Example.com', 'user_pass' => '$wp'.password_hash(base64_encode(hash_hmac('sha384', 'parola-test-123', 'wp-sha384', true)), PASSWORD_BCRYPT),
            'display_name' => 'Client Import', 'user_registered' => '2026-03-02 10:00:00']);
        $meta = fn ($user, $key, $value) => $wp->table(self::P.'usermeta')->insert(['user_id' => $user, 'meta_key' => $key, 'meta_value' => $value]);
        $meta(41, self::P.'capabilities', serialize(['hikevet_client' => true]));
        $meta(41, 'billing_phone', '0700000041');
        $meta(41, 'hv_pets', serialize([
            ['id' => 1, 'pet_name' => 'Azor', 'species' => 'dog', 'sex' => 'male', 'weight' => '12,5', 'tier_label' => '10-20 kg', 'dob' => '2021-01-01', 'archived_at' => ''],
            ['id' => 2, 'pet_name' => 'Fifi', 'species' => 'cat', 'weight' => '3', 'tier_label' => '2-4 kg', 'archived_at' => '2026-06-01 09:00:00', 'archive_reason' => 'donat'],
        ]));

        // Contract platit + registru wallet.
        $wp->table(self::P.'posts')->insert(['ID' => 900, 'post_type' => 'hv_abon_sub', 'post_title' => 'Client Import - Azor', 'post_date' => '2026-03-02 10:05:00', 'post_modified' => '2026-03-03 11:00:00']);
        $pm = fn ($post, $key, $value) => $wp->table(self::P.'postmeta')->insert(['post_id' => $post, 'meta_key' => $key, 'meta_value' => $value]);
        $pm(900, 'hv_payload', json_encode(['pet_name' => 'Azor', 'species' => 'dog', 'tier_label' => '10-20 kg', 'owner_email' => 'client.import@example.com', 'owner_cnp' => '1900101000000',
            'price_monthly' => 248, 'price_6m' => 1335, 'price_12m' => 2376, 'discount_percent' => 0, 'pet_ordinal' => 1, 'signature' => 'data:image/png;base64,AAAA']));
        foreach (['hv_client_user_id' => 41, 'hv_payment_status' => 'paid', 'hv_payment_period_months' => 12, 'hv_payment_amount' => 2376, 'hv_payment_paid_at' => now()->subMonth()->format('Y-m-d H:i:s'),
            'hv_submission_token' => 'tok-900', 'hv_pdf' => '/var/www/wp-content/uploads/hikevet-contracte/contract_x.pdf', 'hv_total_normal' => 4110, 'hv_total_abon' => 2438] as $k => $v) {
            $pm(900, $k, $v);
        }
        $tx = fn (int $id, string $type, string $balance, float $amount, int $points) => $wp->table(self::P.'hv_wallet_tx')->insert(['id' => $id, 'user_id' => 41, 'type' => $type, 'balance_type' => $balance,
            'amount_delta' => $amount, 'points_delta' => $points, 'note' => 'sintetic', 'created_at' => '2026-03-03 11:00:00', 'actor_user_id' => 7]);
        $tx(1, 'subscription_validated', 'subscription', 2376, 2976);
        $tx(2, 'treatment_consume', 'subscription', 0, -50);
        $tx(3, 'wallet_deposit_principal', 'wallet_principal', 100, 0);
        $tx(4, 'wallet_bonus_services', 'wallet_service_bonus', 100, 0);
        $wp->table(self::P.'hv_wallet_tx')->insert(['id' => 5, 'user_id' => 999, 'type' => 'x', 'balance_type' => 'subscription', 'amount_delta' => 0, 'points_delta' => 10, 'created_at' => '2026-03-03 11:00:00']);
        $wp->table(self::P.'hv_treatments')->insert(['id' => 1, 'user_id' => 41, 'pet_name' => 'Azor', 'treatment_name' => 'Consultatie generala', 'price_standard' => 50, 'points_used' => 50, 'payment_category' => 'subscription', 'created_at' => '2026-04-01 12:00:00']);

        // Consimtamant semnat, legat de dosarul 2.
        $wp->table(self::P.'posts')->insert(['ID' => 950, 'post_type' => 'hv_consent', 'post_date' => '2026-08-04 08:00:00', 'post_modified' => '2026-08-04 09:00:00']);
        $pm(950, 'hv_consent_payload', serialize(['owner_name' => 'Proprietar Sintetic', 'pet_name' => 'Mura', 'procedure' => 'Ovariohisterectomie pisica', 'vet_name' => 'Dr. Test', 'consent_date' => '0000-00-00', 'owner_final_gdpr' => 1]));
        $pm(950, 'hv_consent_status', 'signed');
        $pm(950, 'hv_consent_owner_signature', $this->signature());
        $pm(950, 'hv_consent_signed_at', '2026-08-04 08:40:12');
        $pm(950, 'hv_st_case_id', 2);

        // Trei dosare: finalizat complet, finalizat cu lipsuri si data invalida, programat.
        $this->uploads = sys_get_temp_dir().'/hv-uploads-'.uniqid();
        mkdir($this->uploads.'/2026/08', 0777, true);
        file_put_contents($this->uploads.'/2026/08/pacient-2.jpg', 'continut-sintetic-fotografie');
        $case = fn (array $row) => $wp->table(self::P.'hv_st_cases')->insert($row);
        $case(['id' => 1, 'cod_caz' => 'HV-ST-2026-001', 'nume_proprietar' => 'Proprietar Unu', 'nume_pacient' => 'Rex', 'specie' => 'Caine', 'sex' => 'Mascul', 'localitate' => 'Targu Mures',
            'data_programare' => '2026-07-10', 'status_caz' => 'Programat', 'status_interventie' => '', 'timestamp_creat' => '2026-07-01 09:00:00']);
        $case(['id' => 2, 'cod_caz' => 'HV-ST-2026-002', 'nume_proprietar' => 'Proprietar Sintetic', 'nume_pacient' => 'Mura', 'specie' => 'Pisica', 'sex' => 'Femela', 'localitate' => 'Targu Mures',
            'data_interventie' => '2026-08-04', 'status_caz' => 'Externat', 'status_interventie' => 'Finalizat', 'procedura_efectuata' => 'Ovariohisterectomie', 'medic_operator' => 'Dr. Test',
            'numar_pacient' => '17', 'poza_pacient' => 'https://hikevet.com/wp-content/uploads/2026/08/pacient-2.jpg', 'consent_id' => 950, 'visit_group_id' => 2, 'validat_pentru_primarie' => 'Da',
            'mentiuni_intra_postoperatorii' => 'Fără observații', 'timestamp_creat' => '2026-08-01 10:00:00', 'timestamp_actualizat' => '2026-08-04 12:00:00']);
        $case(['id' => 3, 'cod_caz' => 'HV-ST-2026-003', 'nume_proprietar' => 'Proprietar Trei', 'nume_pacient' => 'Tom', 'specie' => 'Pisica', 'sex' => 'Mascul',
            'data_interventie' => '0000-00-00', 'status_caz' => 'Operat', 'status_interventie' => 'Operat', 'poza_pacient' => 'https://hikevet.com/wp-content/uploads/2026/08/lipsa.jpg']);
        $wp->table(self::P.'hv_st_appointments')->insert(['id' => 1, 'appointment_code' => 'HV-AP-1', 'case_id' => 2, 'appointment_date' => '2026-08-04', 'start_time' => '09:00', 'status' => 'Programat', 'owner_name' => 'Proprietar Sintetic']);
        $wp->table(self::P.'hv_st_email_log')->insert(['id' => 1, 'case_id' => 2, 'to_email' => 'x@example.com', 'email_type' => 'postop_instant', 'status' => 'sent', 'created_at' => '2026-08-04 13:00:00']);
        $wp->table(self::P.'options')->insert(['option_name' => 'hv_st_reported_through_september_2026', 'option_value' => serialize(['HV-ST-2026-002' => '2026-08'])]);

        // Angajat (nu se importa ca utilizator), istoric de notificari, emailuri, audit si notite.
        $wp->table(self::P.'users')->insert(['ID' => 7, 'user_email' => 'medic.sintetic@example.com', 'user_pass' => 'x', 'display_name' => 'Dr. Medic Sintetic', 'user_registered' => '2025-01-01 08:00:00']);
        $wp->table(self::P.'hv_notifications')->insert(['id' => 11, 'user_id' => 41, 'subject' => 'Abonament validat', 'message' => '<p>Mesaj sintetic</p>', 'channel' => 'email', 'related_type' => 'contract', 'related_id' => 900, 'created_at' => '2026-03-03 11:01:00']);
        $wp->table(self::P.'hv_notifications')->insert(['id' => 12, 'user_id' => 999, 'subject' => 'Fara client', 'message' => 'x', 'created_at' => '2026-03-03 11:01:00']);
        $wp->table(self::P.'hv_email_log')->insert(['id' => 21, 'user_id' => 41, 'to_email' => 'client.import@example.com', 'subject' => 'Abonament validat', 'context' => 'subscription_validated', 'status' => 'sent', 'created_at' => '2026-03-03 11:01:00']);
        $wp->table(self::P.'hv_email_log')->insert(['id' => 22, 'user_id' => 0, 'to_email' => 'clinica@example.com', 'subject' => 'Contract nou', 'context' => 'contract', 'status' => 'failed', 'error_message' => 'SMTP indisponibil', 'created_at' => '2026-03-02 10:06:00']);
        $wp->table(self::P.'hv_audit_log')->insert(['id' => 31, 'user_id' => 41, 'entity_type' => 'wallet', 'entity_id' => 3, 'action' => 'manual_balance_adjust', 'summary' => 'Corectie sintetica',
            'before_value' => json_encode(['puncte' => 10]), 'after_value' => serialize(['puncte' => 20]), 'actor_user_id' => 7, 'created_at' => '2026-03-05 09:00:00']);
        $wp->table(self::P.'hv_doctor_notes')->insert(['id' => 41, 'user_id' => 41, 'pet_id' => 1, 'note_text' => 'Alergie sintetica la puiul de test', 'priority' => 'high', 'note_status' => 'open', 'actor_user_id' => 7, 'created_at' => '2026-03-06 10:00:00', 'updated_at' => '2026-03-06 10:00:00']);
        $wp->table(self::P.'hv_doctor_notes')->insert(['id' => 42, 'user_id' => 41, 'pet_id' => 0, 'note_text' => 'Notita stearsa', 'priority' => 'normal', 'note_status' => 'resolved', 'actor_user_id' => 7, 'created_at' => '2026-03-06 10:00:00', 'deleted_at' => '2026-03-07 10:00:00', 'deleted_by' => 7]);

        // PDF-ul vechi al contractului si semnatura lui, in structura din uploads.
        mkdir($this->uploads.'/hikevet-contracte', 0777, true);
        file_put_contents($this->uploads.'/hikevet-contracte/contract_20260302_100500_abc123.pdf', '%PDF-1.4 contract sintetic');
        file_put_contents($this->uploads.'/hikevet-contracte/semnatura_20260302_100500_abc123.jpg', 'jpeg-sintetic');
        $wp->table(self::P.'postmeta')->where('post_id', 900)->where('meta_key', 'hv_pdf')->update(['meta_value' => '/home/cont/public_html/wp-content/uploads/hikevet-contracte/contract_20260302_100500_abc123.pdf']);
    }

}
