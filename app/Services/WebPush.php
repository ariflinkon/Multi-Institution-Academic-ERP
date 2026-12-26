<?php

namespace App\Services;

use App\Models\PushEnd;
use App\Support\Platform;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Notifications to browsers by the open standard (RFC 8291, RFC 8292), without a company in between and without a library. */
class WebPush
{
    private static function b64(string $x): string
    {
        return rtrim(strtr(base64_encode($x), '+/', '-_'), '=');
    }

    private static function raw(string $x): string
    {
        return (string) base64_decode(strtr($x, '-_', '+/'));
    }

    /** The point of a public key: 65 bytes. */
    private static function point(\OpenSSLAsymmetricKey $key): string
    {
        $ec = openssl_pkey_get_details($key)['ec'];

        return "\x04".str_pad($ec['x'], 32, "\0", STR_PAD_LEFT).str_pad($ec['y'], 32, "\0", STR_PAD_LEFT);
    }

    /** The keys of this server, made the first time they are needed. @return array{public: string, private: string} */
    public static function keys(): array
    {
        $kept = Platform::get('push_keys');
        if ($kept === null) {
            $key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]) ?: throw new RuntimeException('OpenSSL cannot make a key.');
            openssl_pkey_export($key, $pem);
            Platform::put('push_keys', $kept = ['public' => self::b64(self::point($key)), 'private' => Crypt::encryptString($pem)]);
        }

        return ['public' => $kept['public'], 'private' => Crypt::decryptString($kept['private'])];
    }

    /** The signature of OpenSSL has a frame around two numbers; the standard wants only the numbers. */
    private static function sign(string $text, string $pem): string
    {
        openssl_sign($text, $der, $pem, OPENSSL_ALGO_SHA256) ?: throw new RuntimeException('Signing failed.');
        $at = 4;
        $r = substr($der, $at, ord($der[3]));
        $s = substr($der, $at + strlen($r) + 2, ord($der[$at + strlen($r) + 1]));
        $fit = fn (string $n): string => str_pad(ltrim($n, "\0"), 32, "\0", STR_PAD_LEFT);

        return $fit($r).$fit($s);
    }

    /** @param array<string, mixed> $message @return bool false: this browser is gone */
    public static function send(PushEnd $to, array $message): bool
    {
        $keys = self::keys();
        [$theirs, $auth] = [self::raw($to->key), self::raw($to->auth)];
        $mine = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        $public = self::point($mine);
        // A raw point becomes a key OpenSSL can read with the fixed head of this curve.
        $pem = "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode(hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200').$theirs), 64)."-----END PUBLIC KEY-----\n";
        $shared = openssl_pkey_derive($pem, $mine, 32);
        if ($shared === false) {
            return false;
        }
        $salt = random_bytes(16);
        $ikm = hash_hkdf('sha256', $shared, 32, "WebPush: info\0".$theirs.$public, $auth);
        $body = openssl_encrypt(json_encode($message, JSON_UNESCAPED_UNICODE)."\x02", 'aes-128-gcm', hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt), OPENSSL_RAW_DATA, hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt), $tag);
        $where = parse_url($to->endpoint);
        $head = self::b64(json_encode(['typ' => 'JWT', 'alg' => 'ES256'])).'.'.self::b64(json_encode(['aud' => $where['scheme'].'://'.$where['host'], 'exp' => time() + 43200, 'sub' => rtrim((string) config('academy.hub.url'), '/')]));
        $answer = Http::timeout(6)->connectTimeout(3)->withHeaders(['Authorization' => 'vapid t='.$head.'.'.self::b64(self::sign($head, $keys['private'])).', k='.$keys['public'], 'Content-Encoding' => 'aes128gcm', 'TTL' => '86400', 'Urgency' => 'normal'])
            ->withBody($salt.pack('N', 4096).chr(65).$public.$body.$tag, 'application/octet-stream')->post($to->endpoint);

        return ! in_array($answer->status(), [404, 410], true);
    }

    /** Only the servers of browsers, so nobody makes this server call an address of their choice. */
    public static function good(string $endpoint): bool
    {
        return preg_match('#^https://([a-z0-9.-]+\.)?(fcm\.googleapis\.com|push\.services\.mozilla\.com|push\.apple\.com|notify\.windows\.com)/#', $endpoint) === 1;
    }
}
