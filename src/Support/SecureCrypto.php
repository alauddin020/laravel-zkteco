<?php

namespace Alal\Zkteco\Support;

use Alal\Zkteco\Exceptions\ZktecoException;

/**
 * Crypto helpers for the "secure pull" handshake that newer ZKTeco firmware
 * starts by answering CMD_CONNECT with 6001.
 *
 * Ported to PHP from fandbsoft/zkteco4730-java (ZKTeco4370_ZkCrypto.java),
 * MIT License, Copyright (c) 2026 F&B Soft / Community Contributors.
 * See THIRD_PARTY_NOTICES.md.
 */
final class SecureCrypto
{
    /** XOR keystream used by the DMC envelope (from the reference implementation). */
    private const DMC_KEYSTREAM_B64 = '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';

    private const CRC_SEED = 0xFFEEBBAA;

    private static ?string $keystream = null;
    private static ?array $crcTable = null;
    private static $rsaKey = null;

    /* ---------------- CRC / DMC envelope ---------------- */

    public static function crc32Seeded(string $data): int
    {
        if (self::$crcTable === null) {
            self::$crcTable = [];
            for ($i = 0; $i < 256; $i++) {
                $c = $i;
                for ($j = 0; $j < 8; $j++) {
                    $c = ($c & 1) ? (0xEDB88320 ^ ($c >> 1)) : ($c >> 1);
                }
                self::$crcTable[$i] = $c;
            }
        }

        $crc = self::CRC_SEED;
        $len = strlen($data);
        for ($i = 0; $i < $len; $i++) {
            $crc = ($crc >> 8) ^ self::$crcTable[(ord($data[$i]) ^ $crc) & 0xFF];
        }

        return $crc & 0xFFFFFFFF;
    }

    public static function dmcPlain(int $type, string $body): string
    {
        return "\xAA\xBB" . chr($type & 0xFF) . pack('v', strlen($body)) . $body . pack('V', self::crc32Seeded($body));
    }

    /** @return array{0:int,1:string} [type, body] */
    public static function dmcParse(string $plain): array
    {
        if (strlen($plain) < 9 || $plain[0] !== "\xAA" || $plain[1] !== "\xBB") {
            throw new ZktecoException('Secure handshake: invalid DMC envelope.');
        }
        $len = unpack('v', substr($plain, 3, 2))[1];
        if (5 + $len + 4 > strlen($plain)) {
            throw new ZktecoException('Secure handshake: DMC length out of range.');
        }
        $body = substr($plain, 5, $len);
        $crc  = unpack('V', substr($plain, 5 + $len, 4))[1];
        if ($crc !== self::crc32Seeded($body)) {
            throw new ZktecoException('Secure handshake: DMC CRC mismatch.');
        }

        return [ord($plain[2]), $body];
    }

    public static function dmcTransform(string $data): string
    {
        self::$keystream ??= base64_decode(self::DMC_KEYSTREAM_B64);
        if (strlen($data) > strlen(self::$keystream)) {
            throw new ZktecoException('Secure handshake: DMC payload too large.');
        }

        return $data ^ substr(self::$keystream, 0, strlen($data));
    }

    public static function buildDmcPayload(int $type, string $body): string
    {
        return base64_encode(self::dmcTransform(self::dmcPlain($type, $body)));
    }

    /** @return array{0:int,1:string} */
    public static function parseDmcPayload(string $ascii): array
    {
        $raw = base64_decode(self::trimAscii($ascii), true);
        if ($raw === false) {
            throw new ZktecoException('Secure handshake: device key is not valid base64.');
        }

        return self::dmcParse(self::dmcTransform($raw));
    }

    /* ---------------- RSA ---------------- */

    /** @return \OpenSSLAsymmetricKey|resource */
    public static function generateRsaKey()
    {
        if (self::$rsaKey !== null) {
            return self::$rsaKey;
        }
        if (! function_exists('openssl_pkey_new')) {
            throw new ZktecoException('PHP openssl extension is required for this firmware (enable extension=openssl).');
        }

        $opts = ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
        $key  = @openssl_pkey_new($opts);

        if ($key === false) {
            // Windows PHP often cannot find openssl.cnf: use the bundled minimal one.
            $key = @openssl_pkey_new($opts + ['config' => dirname(__DIR__, 2) . '/resources/openssl.cnf']);
        }
        if ($key === false) {
            throw new ZktecoException('Could not generate RSA key: ' . (openssl_error_string() ?: 'unknown openssl error'));
        }

        return self::$rsaKey = $key;
    }

    /** PKCS#1 "RSA PUBLIC KEY" PEM of our key, formatted like the reference SDK. */
    public static function publicPkcs1Pem($key): string
    {
        $d   = openssl_pkey_get_details($key);
        $der = self::derSeq(self::derInt($d['rsa']['n']) . self::derInt($d['rsa']['e']));

        return "-----BEGIN RSA PUBLIC KEY-----\n"
            . chunk_split(base64_encode($der), 64, "\n")
            . "-----END RSA PUBLIC KEY-----\n";
    }

    /** Parse the device's PEM (PKCS#1 or SPKI) into an OpenSSL public key. */
    public static function parsePublicPem(string $pem)
    {
        $pem = self::trimAscii($pem);

        if (strpos($pem, 'RSA PUBLIC KEY') !== false) {
            $b64 = preg_replace('/-----[A-Z ]+-----|[^A-Za-z0-9+\/=]/', '', $pem);
            $pkcs1 = base64_decode($b64, true);
            if ($pkcs1 === false) {
                throw new ZktecoException('Secure handshake: invalid device public key.');
            }
            // Wrap PKCS#1 into SubjectPublicKeyInfo so every OpenSSL build accepts it
            $algo = self::derSeq("\x06\x09\x2A\x86\x48\x86\xF7\x0D\x01\x01\x01\x05\x00");
            $spki = self::derSeq($algo . "\x03" . self::derLen(strlen($pkcs1) + 1) . "\x00" . $pkcs1);
            $pem  = "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($spki), 64, "\n") . "-----END PUBLIC KEY-----\n";
        }

        $pub = openssl_pkey_get_public($pem);
        if ($pub === false) {
            throw new ZktecoException('Secure handshake: cannot load device public key.');
        }

        return $pub;
    }

    public static function rsaEncryptDmc(int $type, string $body, $publicKey): string
    {
        if (! openssl_public_encrypt(self::dmcPlain($type, $body), $out, $publicKey, OPENSSL_PKCS1_PADDING)) {
            throw new ZktecoException('Secure handshake: RSA encrypt failed.');
        }

        return base64_encode($out);
    }

    /** @return array{0:int,1:string} */
    public static function rsaDecryptDmc(string $ascii, $privateKey): array
    {
        $raw = base64_decode(self::trimAscii($ascii), true);
        if ($raw === false || ! openssl_private_decrypt($raw, $plain, $privateKey, OPENSSL_PKCS1_PADDING)) {
            throw new ZktecoException('Secure handshake: RSA decrypt of device secret failed.');
        }

        return self::dmcParse($plain);
    }

    /* ---------------- Session key / frames ---------------- */

    public static function deriveAesKey(int $client, int $server): string
    {
        $c = $client & 0xFFFFFFFF;
        $s = $server & 0xFFFFFFFF;
        $a = ($c ^ $s) & 0xFFFFFFFF;
        $b = ((($s << 8) & 0xFFFFFFFF) ^ $c) & 0xFFFFFFFF;
        $d = ((($c << 8) & 0xFFFFFFFF) ^ $s) & 0xFFFFFFFF;

        return substr(str_pad("$a.$b.$d", 32, "\0"), 0, 32);
    }

    public static function encryptFrame(string $zkPacket, string $aesKey): string
    {
        $inner = "\xAB\xBB" . pack('V', strlen($zkPacket)) . $zkPacket . pack('V', self::crc32Seeded($zkPacket));
        $pad = (16 - strlen($inner) % 16) % 16;
        $inner .= str_repeat("\0", $pad);

        $enc = openssl_encrypt($inner, 'aes-256-cbc', $aesKey, OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING, str_repeat("\0", 16));
        if ($enc === false) {
            throw new ZktecoException('Secure frame encryption failed.');
        }

        return "\x50\x50\x83\x7C" . pack('V', strlen($enc)) . $enc;
    }

    public static function decryptPayload(string $encrypted, string $aesKey): string
    {
        if ($encrypted === '' || strlen($encrypted) % 16 !== 0) {
            throw new ZktecoException('Secure frame has invalid length.');
        }
        $inner = openssl_decrypt($encrypted, 'aes-256-cbc', $aesKey, OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING, str_repeat("\0", 16));
        if ($inner === false || strlen($inner) < 10 || ($inner[0] !== "\xAA" && $inner[0] !== "\xAB") || $inner[1] !== "\xBB") {
            throw new ZktecoException('Secure frame decrypt failed (wrong session key?).');
        }
        $len = unpack('V', substr($inner, 2, 4))[1];
        if ($len < 8 || $len + 10 > strlen($inner)) {
            throw new ZktecoException('Secure frame inner length invalid.');
        }
        $zk  = substr($inner, 6, $len);
        $crc = unpack('V', substr($inner, 6 + $len, 4))[1];
        if ($crc !== 0 && $crc !== self::crc32Seeded($zk)) {
            throw new ZktecoException('Secure frame CRC mismatch.');
        }

        return $zk;
    }

    /** CMD_AUTH_EXT (1106) payload. */
    public static function extendedAuthPayload(string $passwordText): string
    {
        $seed = hash_hmac('sha256', 'StandalongComm', 'ZKTeco-secret-key');
        $key  = hash_hmac('sha256', md5($passwordText), $seed, true);

        return $key . "\xB3\xF6\x00\x01";
    }

    /* ---------------- DER helpers ---------------- */

    private static function trimAscii(string $s): string
    {
        return trim($s, " \t\n\r\0\x0B");
    }

    private static function derLen(int $len): string
    {
        if ($len < 128) {
            return chr($len);
        }
        $bytes = ltrim(pack('N', $len), "\0");

        return chr(0x80 | strlen($bytes)) . $bytes;
    }

    private static function derSeq(string $body): string
    {
        return "\x30" . self::derLen(strlen($body)) . $body;
    }

    private static function derInt(string $bigEndian): string
    {
        $v = ltrim($bigEndian, "\0");
        if ($v === '') {
            $v = "\0";
        }
        if (ord($v[0]) & 0x80) {
            $v = "\0" . $v;
        }

        return "\x02" . self::derLen(strlen($v)) . $v;
    }
}
