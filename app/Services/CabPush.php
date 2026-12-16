<?php

namespace App\Services;

use Illuminate\Database\Capsule\Manager as DB;

/**
 * Phone reminders for the cab driver app (Web Push).
 *
 * Sends an empty push: the phone already knows its language and shows its own words,
 * so nothing about the cab or the driver leaves the server. An empty push needs only a
 * signed header (VAPID), which PHP's openssl can make, so no extra package is required.
 *
 * Everything here fails quietly: a reminder that can't be sent must never break a page.
 */
class CabPush
{
    /** The browser makers' push services. Anything else is refused, so the server can't be pointed at another address. */
    private const HOSTS = ['fcm.googleapis.com', 'updates.push.services.mozilla.com', '.push.apple.com', '.notify.windows.com'];

    public static function allowed(string $endpoint): bool
    {
        $u = parse_url($endpoint);
        if (!$u || ($u['scheme'] ?? '') !== 'https' || isset($u['user']) || (isset($u['port']) && $u['port'] !== 443) || strlen($endpoint) > 1000) {
            return false;
        }
        $host = strtolower($u['host'] ?? '');
        if (!preg_match('/^[a-z0-9.-]+$/D', $host) || preg_match('/[^\x21-\x7e]/', $endpoint)) {
            return false;
        }
        foreach (self::HOSTS as $h) {
            if ($h[0] === '.' ? str_ends_with($host, $h) : $host === $h) {
                return true;
            }
        }
        return false;
    }

    private static function b64(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    /** The server's own key pair, made once. Null if this server can't make one. */
    private static function keys(): ?array
    {
        static $keys = false;
        if ($keys !== false) {
            return $keys;
        }
        try {
            $enc   = new EncryptionService();
            $saved = DB::table('system_config')->where('key', 'cab.push_keys')->value('value');
            if ($saved === null) {
                $conf = array_filter(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC, 'config' => $_ENV['OPENSSL_CNF'] ?? null]);
                $new  = openssl_pkey_new($conf);
                if (!$new || !openssl_pkey_export($new, $pem, null, $conf)) {
                    return $keys = null;
                }
                DB::table('system_config')->insertOrIgnore(['key' => 'cab.push_keys', 'value' => $enc->encrypt($pem)]);
                $saved = DB::table('system_config')->where('key', 'cab.push_keys')->value('value');   // whoever was first
            }
            $pem = $enc->decrypt((string) $saved);
            $ec  = openssl_pkey_get_details(openssl_pkey_get_private($pem))['ec'];
            return $keys = ['pem' => $pem, 'public' => self::b64("\x04" . str_pad($ec['x'], 32, "\0", STR_PAD_LEFT) . str_pad($ec['y'], 32, "\0", STR_PAD_LEFT))];
        } catch (\Throwable $e) {
            error_log('[cab push] no keys: ' . $e->getMessage());
            return $keys = null;
        }
    }

    /** What the phone needs to subscribe, or null when reminders aren't available. */
    public static function publicKey(): ?string
    {
        return self::keys()['public'] ?? null;
    }

    /** openssl signs in DER; a JWT wants the two numbers side by side. */
    private static function rawSignature(string $der): string
    {
        $out = '';
        $at  = 2;
        for ($i = 0; $i < 2; $i++) {
            $len = ord($der[$at + 1]);
            $out .= str_pad(ltrim(substr($der, $at + 2, $len), "\0"), 32, "\0", STR_PAD_LEFT);
            $at += 2 + $len;
        }
        return $out;
    }

    public static function authorization(string $endpoint, ?int $now = null): ?string
    {
        $keys = self::keys();
        if (!$keys) {
            return null;
        }
        $u    = parse_url($endpoint);
        $body = self::b64('{"typ":"JWT","alg":"ES256"}') . '.' . self::b64((string) json_encode(['aud' => $u['scheme'] . '://' . $u['host'], 'exp' => ($now ?? time()) + 43200,
            'sub' => rtrim((string) ($_ENV['APP_URL'] ?? 'https://crm.base-fare.com'), '/')], JSON_UNESCAPED_SLASHES));
        return openssl_sign($body, $der, $keys['pem'], OPENSSL_ALGO_SHA256) ? "vapid t={$body}." . self::b64(self::rawSignature($der)) . ", k={$keys['public']}" : null;
    }

    /**
     * Many at once, so a breakdown reaches everyone in the time of the slowest one.
     * @param array<int, string> $endpoints key => address
     * @return array<int, int> key => answer, as in send()
     */
    public static function sendAll(array $endpoints): array
    {
        $out = $calls = [];
        try {
            $multi = $endpoints ? curl_multi_init() : null;
            foreach ($endpoints as $k => $endpoint) {
                $out[$k] = 0;
                if (!self::allowed($endpoint) || !($auth = self::authorization($endpoint))) {
                    continue;
                }
                $calls[$k] = self::call($endpoint, $auth);
                curl_multi_add_handle($multi, $calls[$k]);
            }
            for ($busy = count($calls), $until = microtime(true) + 8; $busy > 0 && microtime(true) < $until;) {
                curl_multi_exec($multi, $busy);
                if ($busy > 0) {
                    curl_multi_select($multi, 0.5);
                }
            }
            foreach ($calls as $k => $c) {
                $out[$k] = (int) curl_getinfo($c, CURLINFO_RESPONSE_CODE);
                curl_multi_remove_handle($multi, $c);
            }
        } catch (\Throwable $e) {
            error_log('[cab push] ' . $e->getMessage());
        }
        return $out;
    }

    private static function call(string $endpoint, string $auth): \CurlHandle
    {
        $c = curl_init($endpoint);
        curl_setopt_array($c, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => '', CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 6, CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_FOLLOWLOCATION => false, CURLOPT_HTTPHEADER => ["Authorization: {$auth}", 'TTL: 7200', 'Urgency: high', 'Content-Length: 0']]);
        return $c;
    }

    /** @return int the push service's answer (201 = accepted, 404/410 = that phone is gone), 0 if it couldn't be sent */
    public static function send(string $endpoint): int
    {
        try {
            if (!self::allowed($endpoint) || !($auth = self::authorization($endpoint))) {
                return 0;
            }
            $c = self::call($endpoint, $auth);
            curl_exec($c);
            $code = (int) curl_getinfo($c, CURLINFO_RESPONSE_CODE);
            curl_close($c);
            return $code;
        } catch (\Throwable $e) {
            error_log('[cab push] ' . $e->getMessage());
            return 0;
        }
    }
}
