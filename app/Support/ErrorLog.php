<?php

namespace App\Support;

/**
 * Ultimele erori din jurnalul aplicatiei (storage/logs/laravel*.log), pentru pagina „Erori” din admin.
 * Se citeste doar finalul fisierelor; adresele de email, numerele lungi si caile serverului se ascund,
 * ca mesajul sa poata fi trimis mai departe fara date personale.
 */
class ErrorLog
{
    private const TAIL_BYTES = 768 * 1024;

    /** @return list<array{time: string, level: string, message: string, where: ?string, frame: ?string}> */
    public static function recent(int $limit = 15): array
    {
        $files = glob(storage_path('logs/laravel*.log')) ?: [];
        usort($files, fn ($a, $b) => filemtime($b) <=> filemtime($a));
        $entries = [];
        foreach (array_slice($files, 0, 2) as $file) {
            $entries = array_merge($entries, self::parse(self::tail($file)));
            if (count($entries) >= $limit) {
                break;
            }
        }
        usort($entries, fn ($a, $b) => strcmp($b['time'], $a['time']));

        return array_slice($entries, 0, $limit);
    }

    public static function writable(): bool
    {
        $dir = storage_path('logs');

        return is_dir($dir) && is_writable($dir);
    }

    private static function tail(string $file): string
    {
        $size = @filesize($file) ?: 0;
        $handle = @fopen($file, 'rb');
        if (! $handle) {
            return '';
        }
        fseek($handle, max(0, $size - self::TAIL_BYTES));
        $text = (string) stream_get_contents($handle);
        fclose($handle);

        return $text;
    }

    /** @return list<array{time: string, level: string, message: string, where: ?string, frame: ?string}> */
    private static function parse(string $text): array
    {
        $parts = preg_split('/^(?=\[\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2})/m', $text) ?: [];
        $out = [];
        foreach ($parts as $block) {
            if (! preg_match('/^\[([^\]]+)\]\s+\w+\.(EMERGENCY|ALERT|CRITICAL|ERROR):\s*(.*)$/s', $block, $m)) {
                continue;
            }
            $body = $m[3];
            $message = trim(strtok($body, "\n") ?: '');
            $message = (string) preg_replace('/\s*\{"(exception|userId)".*$/s', '', $message);
            $where = preg_match('/\(code: \d+\): .*? at (\S+\.php):(\d+)\)/s', $body, $w) ? $w[1].':'.$w[2] : null;
            $frame = preg_match('/#\d+ (\S*\/(?:app|resources|routes|config|database)\/\S+?\.php)\((\d+)\)/', $body, $f) ? $f[1].':'.$f[2] : null;
            $out[] = ['time' => $m[1], 'level' => $m[2], 'message' => self::clean(mb_substr($message, 0, 900)),
                'where' => $where ? self::clean($where) : null, 'frame' => $frame ? self::clean($frame) : null];
        }

        return $out;
    }

    private static function clean(string $text): string
    {
        $text = str_replace(base_path().'/', '', $text);
        $text = (string) preg_replace('/[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}/', '[email]', $text);
        $text = (string) preg_replace('/(?<![\w.])\+?\d[\d ]{6,}\d(?![\w.])/', '[număr]', $text);

        return (string) preg_replace('/(password|parola|secret|token|key)(["\'=:\s]+)[^\s,"\')]+/i', '$1$2[ascuns]', $text);
    }
}
