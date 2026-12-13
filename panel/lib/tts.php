<?php
declare(strict_types=1);

/**
 * Voice Pro - text to speech for a station.
 *
 * Talks to any OpenAI-compatible /v1/audio/speech endpoint. On this server that
 * is Kokoro running as a container with no published port, so its address is
 * written to /var/lib/dradio/tts-endpoint by dradio-tts-discover and re-read
 * here. A plain url in /etc/dradio/tts.json wins when present, which is what a
 * redistributed install would set.
 *
 * Nothing is generated unless the endpoint answers, so a host without TTS
 * shows the page and says so rather than failing mid-request.
 */

const DPR_TTS_CONFIG   = '/etc/dradio/tts.json';
const DPR_TTS_ENDPOINT = '/var/lib/dradio/tts-endpoint';

function dpr_tts_config(): array
{
    $cfg = [];
    if (is_readable(DPR_TTS_CONFIG)) {
        $j = json_decode((string)@file_get_contents(DPR_TTS_CONFIG), true);
        if (is_array($j)) {
            $cfg = $j;
        }
    }
    if (trim((string)($cfg['url'] ?? '')) === '' && is_readable(DPR_TTS_ENDPOINT)) {
        $u = trim((string)@file_get_contents(DPR_TTS_ENDPOINT));
        if ($u !== '') {
            $cfg['url'] = $u;
        }
    }
    return [
        'url'     => rtrim((string)($cfg['url'] ?? ''), '/'),
        'model'   => (string)($cfg['model'] ?? 'kokoro'),
        'enabled' => (bool)($cfg['enabled'] ?? true),
        'voices'  => array_values((array)($cfg['voices'] ?? [])),
    ];
}

/** One request to the speech service. Returns ['ok'=>bool, 'body'=>..] or an error. */
function dpr_tts_request(string $method, string $path, ?array $payload = null, int $timeout = 45): array
{
    $cfg = dpr_tts_config();
    if ($cfg['url'] === '') {
        return ['ok' => false, 'error' => 'No text-to-speech endpoint is configured on this server.'];
    }
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'error' => 'cURL is not available to the panel.'];
    }
    $ch = curl_init($cfg['url'] . $path);
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_CUSTOMREQUEST  => $method,
    ];
    if ($payload !== null) {
        $opts[CURLOPT_POSTFIELDS] = json_encode($payload);
        $opts[CURLOPT_HTTPHEADER] = ['Content-Type: application/json'];
    }
    curl_setopt_array($ch, $opts);
    $body = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    curl_close($ch);
    if ($body === false) {
        return ['ok' => false, 'error' => 'The voice service did not answer: ' . $err];
    }
    if ($code < 200 || $code >= 300) {
        return ['ok' => false, 'error' => 'The voice service returned HTTP ' . $code . '.'];
    }
    return ['ok' => true, 'body' => (string)$body];
}

/** Voice ids the service offers. Empty when it is unreachable. */
function dpr_tts_voices(): array
{
    $cfg = dpr_tts_config();
    if ($cfg['voices']) {
        return $cfg['voices'];
    }
    $r = dpr_tts_request('GET', '/v1/audio/voices', null, 10);
    if (!$r['ok']) {
        return [];
    }
    $j = json_decode($r['body'], true);
    $out = [];
    foreach ((array)($j['voices'] ?? []) as $v) {
        $id = is_array($v) ? (string)($v['id'] ?? '') : (string)$v;
        if ($id !== '') {
            $out[] = $id;
        }
    }
    sort($out);
    return $out;
}

/** Speak text. Returns ['ok'=>true,'audio'=>mp3bytes] or an error. */
function dpr_tts_speak(string $text, string $voice, float $speed = 1.0): array
{
    $cfg = dpr_tts_config();
    $text = trim($text);
    if ($text === '') {
        return ['ok' => false, 'error' => 'There is nothing to say.'];
    }
    if (strlen($text) > 2000) {
        return ['ok' => false, 'error' => 'Keep the script under 2000 characters.'];
    }
    $speed = max(0.5, min(2.0, $speed));
    $r = dpr_tts_request('POST', '/v1/audio/speech', [
        'model'           => $cfg['model'],
        'voice'           => $voice !== '' ? $voice : 'af_heart',
        'input'           => $text,
        'response_format' => 'mp3',
        'speed'           => $speed,
    ], 60);
    if (!$r['ok']) {
        return $r;
    }
    if (strlen($r['body']) < 1000) {
        return ['ok' => false, 'error' => 'The voice service returned no audio.'];
    }
    return ['ok' => true, 'audio' => $r['body']];
}
