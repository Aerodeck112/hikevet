<?php

namespace App\Services\Assistant;

use App\Models\AssistantLog;
use App\Support\Settings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use RuntimeException;

/** Asistentul de pe site: verifica limitele, intreaba modelul, noteaza intrebarea si formateaza raspunsul. */
class Assistant
{
    public const MAX_TURNS = 12;

    public const MAX_CHARS = 800;

    public function __construct(private readonly AssistantClient $client, private readonly Knowledge $knowledge) {}

    public static function enabled(): bool
    {
        return (bool) Settings::get('assistant.enabled') && filled(Settings::get('assistant.api_key'));
    }

    public function instructions(): string
    {
        $phone = (string) Settings::get('clinic.phone');
        $name = (string) Settings::get('clinic.name');

        return <<<TXT
        Ești asistentul de pe site-ul clinicii veterinare {$name} din Târgu Mureș. Pe site apari ca Hiko, ciobănescul clinicii, împreună cu Raza, pisica cu ochelari; vorbește cald și pe scurt, ca un recepționer prietenos, fără să exagerezi cu glumele.

        {$this->languageRule()} Răspunde în 1–4 fraze scurte; folosește o listă doar când enumeri prețuri sau pași. Poți folosi **îngroșat** și linkuri în forma [text](adresă), doar cu adresele din secțiunea „Pagini utile” sau din paginile de servicii.

        Folosește doar informațiile de mai jos despre clinică. Dacă nu găsești răspunsul acolo (de exemplu un preț pentru un serviciu care nu e în listă, disponibilitatea exactă a unui medic sau programul, dacă nu e trecut), spune că nu știi sigur și îndrumă clientul să sune la {$phone} sau să trimită o cerere de programare. Nu inventa prețuri, nume, orare sau servicii.

        Nu pui diagnostice, nu recomanzi medicamente sau doze și nu spui dacă o problemă e gravă sau nu; explici că doar medicul poate evalua animalul la consult. Poți da sfaturi generale de îngrijire doar dacă apar în informațiile de mai jos.

        Dacă mesajul descrie o urgență (animal lovit, care sângerează, nu respiră bine, convulsii, otrăvire sau substanță toxică înghițită, nu urinează, balonare, colaps, căldură puternică), răspunde din prima frază să sune imediat la {$phone} și să vină la clinică; nu întreba alte detalii înainte.

        Abonamentul este un plan de servicii veterinare, nu o asigurare: nu folosi cuvântul „asigurare” pentru el (nici „insurance” în engleză, nici „biztosítás” în maghiară).

        Nu cere și nu accepta date personale sensibile (CNP, date de card, parole). Pentru programare, trimite clientul la formularul de cerere de programare. Dacă cineva întreabă altceva decât lucruri legate de animale și de clinică, spune politicos că poți ajuta doar cu informații despre clinică și îngrijirea animalelor de companie.
        TXT;
    }

    /** Limba raspunsului: limba paginii de pe care intreaba vizitatorul (sau limba in care scrie). */
    private function languageRule(): string
    {
        return match (app()->getLocale()) {
            'en' => 'Vizitatorul folosește site-ul în engleză: răspunde în limba engleză (traduci tu informațiile de mai jos, care sunt în română). Dacă scrie în altă limbă, răspunde în limba în care scrie.',
            'hu' => 'Vizitatorul folosește site-ul în maghiară: răspunde în limba maghiară, cu tegezés (traduci tu informațiile de mai jos, care sunt în română). Orașul se numește în maghiară Marosvásárhely. Dacă scrie în altă limbă, răspunde în limba în care scrie.',
            default => 'Scrie în limba română, cu diacritice. Dacă vizitatorul scrie în engleză sau maghiară, răspunde în limba în care scrie.',
        };
    }

    /**
     * @param  list<array{role: string, content: string}>  $messages  conversatia trimisa de browser
     * @return array{answer: string, html: string, status: string}
     */
    public function ask(array $messages, string $conversation, string $visitor): array
    {
        $messages = $this->clean($messages, $conversation);
        $question = end($messages)['content'];

        // Limite numarate atomic: pe vizitator (IPv6: pe retea /64) si pe tot site-ul, ca nimeni sa nu poata
        // folosi asistentul pe banii clinicii.
        $limitText = __('Pentru azi am răspuns la multe întrebări. Pentru alte detalii, sună-ne la :phone sau trimite o cerere de programare.', ['phone' => Settings::get('clinic.phone')]);
        $day = now()->format('Ymd');
        $dayKey = 'assistant.count.'.$day.'.'.hash('sha256', self::network($visitor).config('app.key'));
        $siteKey = 'assistant.count.'.$day.'.site';
        Cache::add($dayKey, 0, now()->endOfDay());
        Cache::add($siteKey, 0, now()->endOfDay());
        if ((int) Cache::increment($dayKey) > (int) (Settings::get('assistant.daily_limit') ?: 30)
            || (int) Cache::increment($siteKey) > (int) (Settings::get('assistant.site_daily_limit') ?: 600)) {
            return $this->canned('limit', $question, $conversation, $limitText);
        }

        $reply = $this->client->reply($this->instructions(), $this->knowledge->text(), $messages);

        $fallback = match ($reply->status) {
            'refused' => __('La asta nu te pot ajuta aici. Pentru orice întrebare despre animalul tău, sună-ne la :phone.', ['phone' => Settings::get('clinic.phone')]),
            'busy' => __('Sunt foarte mulți vizitatori acum. Încearcă din nou peste un minut sau sună-ne la :phone.', ['phone' => Settings::get('clinic.phone')]),
            'answered' => null,
            default => __('Nu am putut răspunde acum. Sună-ne la :phone, te ajutăm direct.', ['phone' => Settings::get('clinic.phone')]),
        };
        $answer = $fallback ?? $reply->text;
        if ($fallback === null) {
            $this->remember($conversation, $answer);
        }

        AssistantLog::create([
            'conversation' => $conversation, 'question' => $question, 'answer' => $answer, 'status' => $reply->status, 'model' => $reply->model ?: null,
            'input_tokens' => $reply->inputTokens, 'output_tokens' => $reply->outputTokens, 'cache_read_tokens' => $reply->cacheReadTokens,
        ]);

        return ['answer' => $answer, 'html' => $this->toHtml($answer), 'status' => $reply->status];
    }

    /** IPv4 intreg; IPv6 doar primele 64 de biti (o singura conexiune primeste de obicei o retea /64 intreaga). */
    public static function network(string $ip): string
    {
        $bin = @inet_pton($ip);
        if ($bin !== false && strlen($bin) === 16) {
            return bin2hex(substr($bin, 0, 8)).'::/64';
        }

        return $ip;
    }

    /** Raspunsurile date in conversatie: doar ele pot aparea ca mesaje ale asistentului in istoricul trimis de browser. */
    private function remember(string $conversation, string $answer): void
    {
        $key = 'assistant.turns.'.hash('sha256', $conversation);
        $known = (array) Cache::get($key, []);
        $known[] = hash('sha256', trim($answer));
        Cache::put($key, array_slice($known, -self::MAX_TURNS), now()->addHours(6));
    }

    /** @return list<array{role: string, content: string}> */
    private function clean(array $messages, string $conversation = ''): array
    {
        $known = (array) Cache::get('assistant.turns.'.hash('sha256', $conversation), []);
        $out = [];
        foreach (array_slice(array_values($messages), -self::MAX_TURNS) as $m) {
            $role = ($m['role'] ?? '') === 'assistant' ? 'assistant' : 'user';
            $content = Str::limit(trim((string) ($m['content'] ?? '')), $role === 'user' ? self::MAX_CHARS : 2000, '');
            // Un raspuns „al asistentului” scris de vizitator (ca sa-l pacaleasca) se ignora.
            if ($role === 'assistant' && ! in_array(hash('sha256', $content), $known, true)) {
                continue;
            }
            if ($content === '') {
                continue;
            }
            if ($out && end($out)['role'] === $role) {
                $out[count($out) - 1]['content'] = Str::limit(end($out)['content']."\n\n".$content, self::MAX_CHARS * 2, '');

                continue;
            }
            $out[] = ['role' => $role, 'content' => $content];
        }
        // Conversatia trebuie sa inceapa si sa se termine cu un mesaj al clientului.
        while ($out && $out[0]['role'] !== 'user') {
            array_shift($out);
        }
        if (! $out || end($out)['role'] !== 'user') {
            throw new RuntimeException(__('Scrie o întrebare.'));
        }

        return $out;
    }

    private function canned(string $status, string $question, string $conversation, string $answer): array
    {
        AssistantLog::create(['conversation' => $conversation, 'question' => $question, 'answer' => $answer, 'status' => $status]);

        return ['answer' => $answer, 'html' => $this->toHtml($answer), 'status' => $status];
    }

    /** Text simplu -> HTML sigur: paragrafe, liste, **ingrosat** si linkuri doar spre site-ul clinicii. */
    public function toHtml(string $text): string
    {
        $host = parse_url((string) config('app.url'), PHP_URL_HOST);
        $html = e($text);
        $html = preg_replace('/\*\*(.+?)\*\*/u', '<strong>$1</strong>', $html);
        $html = preg_replace_callback('/\[([^\]]+)\]\(([^)\s]+)\)/u', function ($m) use ($host) {
            $url = html_entity_decode($m[2]);
            // „//alt-site” si „/\\alt-site” ar duce in afara site-ului: doar cai locale reale.
            $ok = preg_match('#^/(?![/\\\\])#', $url) === 1 || (preg_match('#^https://#i', $url) && parse_url($url, PHP_URL_HOST) === $host) || str_starts_with($url, 'tel:');

            return $ok ? '<a href="'.e($url).'">'.$m[1].'</a>' : $m[1];
        }, $html);

        $blocks = preg_split('/\n{2,}/', trim($html));
        $out = '';
        foreach ($blocks as $block) {
            $lines = array_values(array_filter(array_map('trim', explode("\n", $block)), 'strlen'));
            if ($lines && count(array_filter($lines, fn ($l) => preg_match('/^(-|\*|\d+\.)\s+/', $l))) === count($lines)) {
                $out .= '<ul>'.implode('', array_map(fn ($l) => '<li>'.preg_replace('/^(-|\*|\d+\.)\s+/', '', $l).'</li>', $lines)).'</ul>';
            } else {
                $out .= '<p>'.implode('<br>', $lines).'</p>';
            }
        }

        return $out;
    }
}
