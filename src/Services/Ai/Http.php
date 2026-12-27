<?php
declare(strict_types=1);

namespace App\Services\Ai;

/** Tiny JSON-over-HTTPS helper shared by the AI providers and the code runners. */
final class Http
{
    /**
     * @param string[] $headers
     * @return array{status:int, body:array|null, raw:string}
     * @throws AiException on transport failure
     */
    public static function json(string $method, string $url, array $headers = [], ?array $body = null, int $timeout = 40): array
    {
        if (!preg_match('~^https?://~i', $url)) {
            throw new AiException('invalid url');
        }
        try { $safe=\App\Core\ServiceUrl::options($url); } catch (\DomainException $e) { throw new AiException($e->getMessage()); }
        $ch = curl_init($url);
        $opts = [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => array_merge(['Content-Type: application/json', 'Accept: application/json'], $headers),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
        ];
        if ($body !== null) {
            $opts[CURLOPT_POSTFIELDS] = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        curl_setopt_array($ch, $safe+$opts);
        $raw = curl_exec($ch);
        $err = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        unset($ch);
        if ($raw === false) {
            throw new AiException('network: ' . $err);
        }
        $dec = json_decode((string) $raw, true);
        return ['status' => $status, 'body' => is_array($dec) ? $dec : null, 'raw' => (string) $raw];
    }
}
