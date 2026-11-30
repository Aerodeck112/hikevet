<?php

namespace App\Support;

/**
 * Expeditorul emailurilor trimise de site, setat din admin (Setări clinică → Emailuri trimise de site).
 *
 * Emailurile pleaca de pe serverul site-ului (hikevet.ro). Daca expeditorul este o adresa de pe alt domeniu
 * (de exemplu contact@hikevet.com, gazduit la Titan), serverele de email le resping: domeniul acela nu autorizeaza
 * serverul site-ului in inregistrarea SPF. De aceea expeditorul trebuie sa fie pe domeniul site-ului, iar raspunsurile
 * clientilor merg la adresa clinicii prin „Reply-To”.
 */
class MailSender
{
    /** Aplica setarile din admin peste cele din .env; ruleaza la fiecare pornire a aplicatiei (site, cron, coada). */
    public static function apply(): void
    {
        $from = trim((string) Settings::get('mail.from_address', ''));
        if (filter_var($from, FILTER_VALIDATE_EMAIL)) {
            config(['mail.from.address' => $from]);
        }
        $name = trim((string) Settings::get('mail.from_name', ''));
        if ($name !== '') {
            config(['mail.from.name' => $name]);
        }
        $reply = trim((string) Settings::get('mail.reply_to', ''));
        if (filter_var($reply, FILTER_VALIDATE_EMAIL) && strcasecmp($reply, (string) config('mail.from.address')) !== 0) {
            config(['mail.reply_to' => ['address' => $reply, 'name' => $name !== '' ? $name : config('mail.from.name')]]);
        }
    }

    /** Domeniul site-ului (fara www), de exemplu hikevet.ro. */
    public static function siteDomain(): string
    {
        return preg_replace('/^www\./', '', (string) parse_url((string) config('app.url'), PHP_URL_HOST));
    }

    public static function domainOf(string $email): string
    {
        return strtolower((string) substr(strrchr($email, '@') ?: '', 1));
    }

    /** Expeditorul potrivit: contul SMTP, daca e pe domeniul site-ului; altfel site@domeniul-site-ului. */
    public static function suggested(): string
    {
        $domain = self::siteDomain();
        $smtpUser = (string) config('mail.mailers.smtp.username');
        if (filter_var($smtpUser, FILTER_VALIDATE_EMAIL) && self::domainOf($smtpUser) === $domain) {
            return $smtpUser;
        }

        return 'site@'.$domain;
    }

    /** Avertisment de afisat in admin, daca expeditorul nu e pe domeniul site-ului. */
    public static function warning(): ?string
    {
        $from = (string) config('mail.from.address');
        $domain = self::siteDomain();
        if ($domain === '' || str_contains($domain, 'localhost') || filter_var($domain, FILTER_VALIDATE_IP) || self::domainOf($from) === $domain) {
            return null;
        }
        // Trimis prin serverul SMTP al domeniului expeditorului (de exemplu contul Titan contact@hikevet.com): e in regula.
        $user = (string) config('mail.mailers.smtp.username');
        if (config('mail.default') === 'smtp' && filter_var($user, FILTER_VALIDATE_EMAIL) && self::domainOf($user) === self::domainOf($from)
            && ! in_array(strtolower((string) config('mail.mailers.smtp.host')), ['localhost', '127.0.0.1', $domain, 'mail.'.$domain], true)) {
            return null;
        }

        return 'Emailurile pleacă acum de pe '.$from.', dar serverul site-ului este '.$domain.'. Serverele de email (de exemplu Titan, pentru '
            .self::domainOf($from).') le pot respinge. Pune ca expeditor o adresă @'.$domain.', de exemplu '.self::suggested().'.';
    }
}
