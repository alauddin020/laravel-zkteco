<?php

namespace Alal\Zkteco\Support;

use DateTimeInterface;

/**
 * Low level packet helpers (header, checksum, comm key, time encoding).
 */
final class Packet
{
    public const USHRT_MAX = 65535;

    public static function checksum(string $buf): int
    {
        $bytes = array_values(unpack('C*', $buf));
        $len   = count($bytes);
        $sum   = 0;
        $i     = 0;

        while ($len > 1) {
            $sum += $bytes[$i] | ($bytes[$i + 1] << 8);
            if ($sum > self::USHRT_MAX) {
                $sum -= self::USHRT_MAX;
            }
            $i   += 2;
            $len -= 2;
        }
        if ($len) {
            $sum += $bytes[count($bytes) - 1];
        }
        while ($sum > self::USHRT_MAX) {
            $sum -= self::USHRT_MAX;
        }
        $sum = ~$sum;
        while ($sum < 0) {
            $sum += self::USHRT_MAX;
        }

        return $sum;
    }

    /** Standard 16-bit one's complement checksum (secure firmware). */
    public static function onesComplementChecksum(string $buf): int
    {
        if (strlen($buf) % 2) {
            $buf .= "\0";
        }
        $sum = array_sum(unpack('v*', $buf));
        while ($sum >> 16) {
            $sum = ($sum & 0xFFFF) + ($sum >> 16);
        }

        return ~$sum & 0xFFFF;
    }

    public static function header(int $command, int $sessionId, int $replyId, string $data = ''): string
    {
        $chk = self::checksum(pack('v4', $command, 0, $sessionId, $replyId) . $data);

        $replyId++;
        if ($replyId >= self::USHRT_MAX) {
            $replyId -= self::USHRT_MAX;
        }

        return pack('v4', $command, $chk, $sessionId, $replyId) . $data;
    }

    /** Secure firmware: checksum over the final header, reply id unchanged. */
    public static function exactHeader(int $command, int $sessionId, int $replyId, string $data = ''): string
    {
        $chk = self::onesComplementChecksum(pack('v4', $command, 0, $sessionId, $replyId) . $data);

        return pack('v4', $command, $chk, $sessionId, $replyId) . $data;
    }

    /** In TCP mode every packet is prefixed by this 8-byte "top". */
    public static function tcpTop(string $packet): string
    {
        return pack('vvV', 0x5050, 0x7D82, strlen($packet)) . $packet;
    }

    /**
     * Encode the comm key (CMD_AUTH payload).
     */
    public static function commKey(int $key, int $sessionId, int $ticks = 50): string
    {
        $k = 0;
        for ($i = 0; $i < 32; $i++) {
            $k = ($key & (1 << $i)) ? (($k << 1) | 1) : ($k << 1);
        }
        $k = ($k + $sessionId) & 0xFFFFFFFF;

        $b = array_values(unpack('C4', pack('V', $k)));
        $b = [$b[0] ^ ord('Z'), $b[1] ^ ord('K'), $b[2] ^ ord('S'), $b[3] ^ ord('O')];
        $b = [$b[2], $b[3], $b[0], $b[1]];

        $t = 0xFF & $ticks;

        return pack('C4', $b[0] ^ $t, $b[1] ^ $t, $t, $b[3] ^ $t);
    }

    public static function decodeTime(string $raw): string
    {
        $t = unpack('V', $raw)[1];

        $second = $t % 60; $t = intdiv($t, 60);
        $minute = $t % 60; $t = intdiv($t, 60);
        $hour   = $t % 24; $t = intdiv($t, 24);
        $day    = $t % 31 + 1; $t = intdiv($t, 31);
        $month  = $t % 12 + 1; $t = intdiv($t, 12);
        $year   = $t + 2000;

        return sprintf('%04d-%02d-%02d %02d:%02d:%02d', $year, $month, $day, $hour, $minute, $second);
    }

    public static function encodeTime(DateTimeInterface $d): int
    {
        $y = (int) $d->format('Y'); $m = (int) $d->format('n'); $day = (int) $d->format('j');
        $h = (int) $d->format('G'); $i = (int) $d->format('i'); $s = (int) $d->format('s');

        return ((($y % 100) * 12 * 31 + (($m - 1) * 31) + $day - 1) * 86400)
            + ($h * 60 + $i) * 60 + $s;
    }

    public static function cstr(string $s): string
    {
        $p = strpos($s, "\0");

        return $p === false ? $s : substr($s, 0, $p);
    }
}
