<?php

namespace Tests\Feature;

use Symfony\Component\Process\Process;
use Tests\TestCase;

/** Modulul care trimite site-ul vechi (hikevet.com) catre hikevet.ro, rulat intr-un WordPress simulat. */
class WordPressRedirectPluginTest extends TestCase
{
    private function visit(string $uri, string $mode = ''): array
    {
        $process = new Process([PHP_BINARY, base_path('tests/fixtures/wp-redirect-harness.php'), resource_path('wordpress/hikevet-redirect/hikevet-redirect.php'), $uri, $mode]);
        $process->mustRun();

        return json_decode($process->getOutput(), true);
    }

    public function test_public_pages_go_to_the_same_address_on_hikevet_ro(): void
    {
        $this->assertSame(['to' => 'https://hikevet.ro/', 'status' => 301], $this->visit('/'));
        $this->assertSame('https://hikevet.ro/servicii/ecografie/', $this->visit('/servicii/ecografie/')['to']);
        $this->assertSame('https://hikevet.ro/abonamente/?utm_source=facebook', $this->visit('/abonamente/?utm_source=facebook')['to']);
        // „//alt-site” nu poate trimite in alta parte: gazda ramane hikevet.ro.
        $this->assertSame('https://hikevet.ro/evil.example/x', $this->visit('//evil.example/x')['to']);
    }

    public function test_admin_login_cron_api_and_ssl_checks_stay_on_the_old_site(): void
    {
        foreach (['/wp-admin/', '/wp-admin/admin-ajax.php', '/wp-login.php', '/wp-cron.php?doing_wp_cron=1', '/wp-json/wp/v2/posts', '/?rest_route=/wp/v2/posts',
            '/xmlrpc.php', '/.well-known/acme-challenge/abc', '/WP-ADMIN/'] as $uri) {
            $this->assertNull($this->visit($uri)['to'], $uri);
        }
        $this->assertNull($this->visit('/', 'ajax')['to']);
        $this->assertNull($this->visit('/', 'cron')['to']);
    }
}
