<?php

namespace Alal\Zkteco;

use DateTimeImmutable;
use DateTimeInterface;
use Socket;
use Throwable;
use Alal\Zkteco\Exceptions\ZktecoException;
use Alal\Zkteco\Support\Command;
use Alal\Zkteco\Support\Packet;
use Alal\Zkteco\Support\SecureCrypto;

/**
 * ZKTeco device client.
 *
 * Supports three firmware families; the device tells which one on connect:
 *  - CMD_CONNECT -> 2000: old firmware, no authentication
 *  - CMD_CONNECT -> 2005: comm key auth (CMD_AUTH 1102)
 *  - CMD_CONNECT -> 6001: new "secure pull" firmware, RSA + AES handshake
 *    (TCP only), then comm key auth (1102 / 1106)
 */
class ZKClient
{
    private string $ip;

    private int $port;

    private int $commKey;

    /** Comm key as given ('000000'); secure 1106 auth hashes this text */
    private string $commKeyText;

    private string $extAuthText = '';

    private string $protocol;

    private int $timeout;

    /** @var resource|Socket|null */
    private $socket = null;

    private string $activeProtocol = 'udp';

    private bool $connected = false;

    /** 'legacy' | 'secure-plain' (handshake cholche) | 'secure' (AES on) */
    private string $mode = 'legacy';

    private ?string $aesKey = null;

    private bool $bulkDirty = false;

    private int $sessionId = 0;

    private int $replyId = 0;

    private int $lastCode = 0;

    private string $lastData = '';

    private ?int $userPacketSize;

    private array $sizes = ['users' => 0, 'fingers' => 0, 'records' => 0];

    /** Raw 20 GET_FREE_SIZES fields (for debugging) */
    private array $rawSizes = [];

    /** Info about the last buffer read (for debugging) */
    private array $lastRead = [];

    /**
     * @param  string  $ip  Device IP, e.g. 192.168.3.213
     * @param  int  $port  Default 4370
     * @param  int|string  $commKey  Comm key, e.g. '000000' or 0
     * @param  string  $protocol  'udp' | 'tcp' | 'auto'
     * @param  int  $timeout  Second
     * @param  int|null  $userPacketSize  28 (old) / 72 (new) / null = auto
     */
    public function __construct(
        string $ip,
        int $port = 4370,
        $commKey = 0,
        string $protocol = 'udp',
        int $timeout = 5,
        ?int $userPacketSize = null
    ) {
        $protocol = strtolower($protocol);
        if (! in_array($protocol, ['udp', 'tcp', 'auto'], true)) {
            throw new ZktecoException("Invalid protocol [$protocol]. Use udp, tcp or auto.");
        }

        $this->ip = $ip;
        $this->port = $port;
        $this->commKey = (int) $commKey;
        $this->commKeyText = trim((string) $commKey) !== '' ? trim((string) $commKey) : '0';
        $this->protocol = $protocol;
        $this->timeout = max(1, $timeout);
        $this->userPacketSize = $userPacketSize;
    }

    public function __destruct()
    {
        try {
            $this->disconnect();
        } catch (Throwable $e) {
            // ignore
        }
    }

    /* ------------------------------------------------------------------ */
    /*  Connection */
    /* ------------------------------------------------------------------ */

    public function connect(): bool
    {
        if ($this->connected) {
            return true;
        }

        $order = $this->protocol === 'auto' ? ['tcp', 'udp'] : [$this->protocol];
        $errors = [];

        foreach ($order as $proto) {
            try {
                $this->activeProtocol = $proto;
                $this->handshakeWithKeyVariants();

                return true;
            } catch (ZktecoException $e) {
                $errors[] = strtoupper($proto).': '.$e->getMessage();
                $this->closeSocket();
            }
        }

        throw new ZktecoException(
            "Could not connect to {$this->ip}:{$this->port}. ".implode(' | ', $errors)
        );
    }

    public function disconnect(): void
    {
        if ($this->connected) {
            try {
                $this->command(Command::EXIT);
            } catch (Throwable $e) {
                // device already gone
            }
        }
        $this->closeSocket();
    }

    public function isConnected(): bool
    {
        return $this->connected;
    }

    /** Protocol of the current connection ('udp' / 'tcp'). */
    public function protocol(): string
    {
        return $this->activeProtocol;
    }

    /** Whether this is an encrypted session with secure (6001) firmware. */
    public function isSecure(): bool
    {
        return $this->mode === 'secure';
    }

    /**
     * Connect -> callback -> disconnect.
     *   $logs = $zk->run(fn (ZKClient $zk) => $zk->getAttendance());
     */
    public function run(callable $callback)
    {
        $this->connect();
        try {
            return $callback($this);
        } finally {
            $this->disconnect();
        }
    }

    /**
     * Secure firmware 1106 auth hashes the comm key TEXT, so '000000' and '0'
     * differ. Try the text as given first, then (on a new connection) the
     * numeric form of the same key. No other keys are tried.
     */
    private function handshakeWithKeyVariants(): void
    {
        $variants = array_values(array_unique([$this->commKeyText, (string) $this->commKey]));

        foreach ($variants as $i => $text) {
            $this->extAuthText = $text;
            try {
                $this->handshake();
                $this->commKeyText = $text; // reuse on reconnect

                return;
            } catch (ZktecoException $e) {
                $retry = $e->getCode() === Command::AUTH_EXT && $i < count($variants) - 1;
                if (! $retry) {
                    if ($e->getCode() === Command::AUTH_EXT && count($variants) > 1) {
                        throw new ZktecoException(
                            $e->getMessage().' Tried comm key as "'.implode('" and "', $variants).'".',
                            Command::AUTH_EXT
                        );
                    }
                    throw $e;
                }
                $this->closeSocket();
                usleep(300000);
            }
        }
    }

    private function handshake(): void
    {
        $this->openSocket();

        $this->sessionId = 0;
        $this->replyId = Packet::USHRT_MAX - 1;

        $resp = $this->command(Command::CONNECT);
        $this->sessionId = $resp['session'];

        if ($resp['code'] === Command::ACK_CHALLENGE) {
            if ($this->activeProtocol !== 'tcp') {
                throw new ZktecoException('Device needs the secure handshake (6001), which works only over TCP. Set protocol to tcp.');
            }
            $this->secureHandshake();
            $this->secureAuthenticate();
            $this->connected = true;

            return;
        }

        if ($resp['code'] === Command::ACK_AUTH_LOCK) {
            throw new ZktecoException('Device locked the session (2032). Check the comm key, or disable cloud/ADMS-only mode on the device.');
        }

        if ($resp['code'] === Command::ACK_UNAUTH) {
            // Authenticate with the comm key
            $resp = $this->command(Command::AUTH, Packet::commKey($this->commKey, $this->sessionId));

            if ($resp['code'] === Command::ACK_UNAUTH) {
                throw new ZktecoException('Device rejected the comm key. Check COMM > Comm Key on the device.');
            }
        }

        if ($resp['code'] !== Command::ACK_OK) {
            throw new ZktecoException("Unexpected connect reply code {$resp['code']}.");
        }

        $this->connected = true;
    }

    /**
     * 6001 secure pull: RSA public key exchange (10063), secret exchange (10064),
     * session confirm (10065); after that every frame is AES-256-CBC encrypted.
     */
    private function secureHandshake(): void
    {
        $this->mode = 'secure-plain';
        $this->replyId = 1; // CONNECT used reply id 0

        $privateKey = SecureCrypto::generateRsaKey();
        $clientPem = SecureCrypto::publicPkcs1Pem($privateKey);

        $r = $this->command(Command::CRYPTO_DMC_EXCHANGE, SecureCrypto::buildDmcPayload(3, $clientPem));
        if ($r['code'] !== Command::ACK_OK) {
            throw new ZktecoException("Secure handshake: public-key exchange rejected (code {$r['code']}).");
        }
        [, $devicePem] = SecureCrypto::parseDmcPayload($r['data']);
        $devicePublic = SecureCrypto::parsePublicPem($devicePem);

        $clientSecret = time() & 0xFFFFFFFF ?: 1;
        $r = $this->command(
            Command::CRYPTO_KEY_EXCHANGE,
            SecureCrypto::rsaEncryptDmc(2, pack('V', $clientSecret), $devicePublic)
        );
        if ($r['code'] !== Command::ACK_OK) {
            throw new ZktecoException("Secure handshake: session-key exchange rejected (code {$r['code']}).");
        }
        [, $secret] = SecureCrypto::rsaDecryptDmc($r['data'], $privateKey);
        if (strlen($secret) < 4) {
            throw new ZktecoException('Secure handshake: device secret too short.');
        }
        $this->aesKey = SecureCrypto::deriveAesKey($clientSecret, unpack('V', substr($secret, 0, 4))[1]);

        $r = $this->command(Command::CRYPTO_CONFIRM_SESSION, "\0\0\0\0");
        if ($r['code'] !== Command::ACK_OK) {
            throw new ZktecoException("Secure handshake: session confirm rejected (code {$r['code']}).");
        }

        $this->mode = 'secure';
        usleep(50000);
    }

    private function secureAuthenticate(): void
    {
        // Stage 1: classic CMD_AUTH, encrypted
        $tick = (int) (microtime(true) * 1000) & 0xFF;
        $r = $this->command(Command::AUTH, Packet::commKey($this->commKey, $this->sessionId, $tick));

        if ($r['code'] === Command::ACK_AUTH_LOCK) {
            throw new ZktecoException('Device locked CMD_AUTH (2032). Check the comm key.');
        }

        if ($r['code'] !== Command::ACK_OK) {
            // Stage 2: CMD_AUTH_EXT (1106)
            $r = $this->command(Command::AUTH_EXT, SecureCrypto::extendedAuthPayload($this->extAuthText));
            if ($r['code'] === Command::ACK_AUTH_LOCK) {
                throw new ZktecoException('Device locked authentication (2032). Wait a few minutes, then check the comm key.');
            }
            if ($r['code'] !== Command::ACK_OK) {
                throw new ZktecoException(
                    "Device rejected the comm key (code {$r['code']}). Check COMM > Comm Key on the device.",
                    Command::AUTH_EXT
                );
            }
        }

        $r = $this->command(Command::OPTIONS_WRQ, "SDKBuild=1\0");
        if ($r['code'] !== Command::ACK_OK) {
            throw new ZktecoException("Device rejected SDKBuild marker (code {$r['code']}).");
        }
    }

    /* ------------------------------------------------------------------ */
    /*  Device info */
    /* ------------------------------------------------------------------ */

    public function version(): string
    {
        $this->ensureConnected();
        $r = $this->command(Command::GET_VERSION);

        return $this->ok($r) ? Packet::cstr($r['data']) : '';
    }

    public function serialNumber(): string
    {
        return $this->getOption('SerialNumber');
    }

    public function deviceName(): string
    {
        return $this->getOption('DeviceName');
    }

    public function platform(): string
    {
        return $this->getOption('Platform');
    }

    public function getOption(string $name): string
    {
        $this->ensureConnected();
        $r = $this->command(Command::OPTIONS_RRQ, '~'.$name."\0");
        if (! $this->ok($r)) {
            return '';
        }
        $parts = explode('=', $r['data'], 2);

        return trim(Packet::cstr(end($parts)));
    }

    /** ['users' => int, 'fingers' => int, 'records' => int] */
    public function sizes(): array
    {
        $this->ensureConnected();
        $r = $this->command(Command::GET_FREE_SIZES);

        if ($this->ok($r) && strlen($r['data']) >= 80) {
            $f = array_values(unpack('V20', substr($r['data'], 0, 80)));
            $this->rawSizes = $f;
            $this->sizes = ['users' => $f[4], 'fingers' => $f[6], 'records' => $f[8]];
        }

        return $this->sizes;
    }

    public function getTime(): string
    {
        $this->ensureConnected();
        $r = $this->command(Command::GET_TIME);
        if (! $this->ok($r) || strlen($r['data']) < 4) {
            throw new ZktecoException('Could not read device time.');
        }

        return Packet::decodeTime(substr($r['data'], 0, 4));
    }

    public function setTime(?DateTimeInterface $time = null): bool
    {
        $this->ensureConnected();
        $time = $time ?? new DateTimeImmutable;

        return $this->ok($this->command(Command::SET_TIME, pack('V', Packet::encodeTime($time))));
    }

    public function enableDevice(): bool
    {
        $this->ensureConnected();

        return $this->ok($this->command(Command::ENABLE_DEVICE));
    }

    public function disableDevice(): bool
    {
        $this->ensureConnected();

        return $this->ok($this->command(Command::DISABLE_DEVICE));
    }

    public function restart(): bool
    {
        $this->ensureConnected();
        $ok = $this->ok($this->command(Command::RESTART));
        $this->connected = false;
        $this->closeSocket();

        return $ok;
    }

    /* ------------------------------------------------------------------ */
    /*  Users */
    /* ------------------------------------------------------------------ */

    /**
     * @return array<int, array{uid:int,user_id:string,name:string,privilege:int,password:string,group_id:string,card:int}>
     */
    public function getUsers(): array
    {
        $this->ensureConnected();
        $count = $this->sizes()['users'];
        if ($count === 0) {
            return [];
        }

        $data = $this->readBuffer(Command::USERTEMP_RRQ, Command::FCT_USER);
        if (strlen($data) <= 4) {
            return [];
        }

        $total = unpack('V', substr($data, 0, 4))[1];
        $data = substr($data, 4);

        $size = $total / $count;
        if ($size != 28 && $size != 72) {
            $size = ($total % 72 === 0) ? 72 : 28;
        }
        $this->userPacketSize = (int) $size;

        $users = [];
        $len = strlen($data);

        for ($o = 0; $o + $size <= $len; $o += $size) {
            $chunk = substr($data, $o, $size);

            if ($size == 28) {
                $u = unpack('vuid/Cprivilege/a5password/a8name/Vcard/x/Cgroup/vtimezone/Vuser_id', $chunk);
                $userId = (string) $u['user_id'];
                $group = (string) $u['group'];
            } else {
                $u = unpack('vuid/Cprivilege/a8password/a24name/Vcard/x/a7group/x/a24user_id', $chunk);
                $userId = Packet::cstr($u['user_id']);
                $group = Packet::cstr($u['group']);
            }

            $name = trim(Packet::cstr($u['name']));

            $users[] = [
                'uid' => $u['uid'],
                'user_id' => $userId,
                'name' => $name !== '' ? $name : 'NN-'.$userId,
                'privilege' => $u['privilege'],
                'password' => Packet::cstr($u['password']),
                'group_id' => $group,
                'card' => $u['card'],
            ];
        }

        return $users;
    }

    /**
     * Add or update a user (an existing user_id is updated).
     */
    public function setUser(
        string $userId,
        string $name,
        string $password = '',
        int $privilege = Command::PRIVILEGE_USER,
        int $card = 0,
        ?int $uid = null,
        string $groupId = ''
    ): bool {
        $this->ensureConnected();

        if ($uid === null || $this->userPacketSize === null) {
            $users = $this->getUsers();

            if ($uid === null) {
                foreach ($users as $u) {
                    if ($u['user_id'] === $userId) {
                        $uid = $u['uid'];
                        break;
                    }
                }
                if ($uid === null) {
                    $uid = $users ? max(array_column($users, 'uid')) + 1 : 1;
                }
            }
        }

        $size = $this->userPacketSize ?? 28;
        $this->ensureConnected();

        if ($size == 28) {
            if (! ctype_digit($userId)) {
                throw new ZktecoException('This firmware (28-byte user format) only accepts numeric user_id.');
            }
            $payload = pack(
                'vCa5a8VxCvV',
                $uid, $privilege, $password, $name, $card, (int) $groupId, 0, (int) $userId
            );
        } else {
            $payload = pack(
                'vCa8a24Vxa7xa24',
                $uid, $privilege, $password, $name, $card, $groupId, $userId
            );
        }

        $ok = $this->ok($this->command(Command::USER_WRQ, $payload));
        if ($ok) {
            $this->command(Command::REFRESH_DATA);
        }

        return $ok;
    }

    /** Delete by uid (int) or user_id (string). */
    public function removeUser($uidOrUserId): bool
    {
        $this->ensureConnected();

        $uid = null;
        if (is_int($uidOrUserId)) {
            $uid = $uidOrUserId;
        } else {
            foreach ($this->getUsers() as $u) {
                if ($u['user_id'] === (string) $uidOrUserId) {
                    $uid = $u['uid'];
                    break;
                }
            }
        }
        if ($uid === null) {
            return false;
        }

        $this->ensureConnected();
        $ok = $this->ok($this->command(Command::DELETE_USER, pack('v', $uid)));
        if ($ok) {
            $this->command(Command::REFRESH_DATA);
        }

        return $ok;
    }

    /* ------------------------------------------------------------------ */
    /*  Attendance */
    /* ------------------------------------------------------------------ */

    /**
     * @return array<int, array{uid:int,user_id:string,id:string,state:int,type:int,timestamp:string}>
     */
    public function getAttendance(): array
    {
        $this->ensureConnected();
        $records = $this->sizes()['records'];

        // Some firmware reports records = 0 in GET_FREE_SIZES while logs exist,
        // so the buffer is read anyway.
        $data = $this->readAttendanceBuffer($records)['data'];

        return $this->parseAttendance($data, $records);
    }

    /**
     * Firmware differ in how ATTLOG is read; each method is tried in turn:
     *  1. PREPARE_BUFFER(ATTLOG, fct 0)  - pyzk / old firmware
     *  2. PREPARE_BUFFER(ATTLOG, fct 1)  - FCT_ATTLOG (like fct 5 for users)
     *  3. Direct CMD_ATTLOG_RRQ          - rats/zkteco style
     *  4-5. The same with the device disabled + REFRESH_DATA (zkemkeeper style)
     *
     * @return array{data:string, method:?string, attempts:array}
     */
    private function readAttendanceBuffer(int $records): array
    {
        $methods = [
            'buffer_fct0' => fn () => $this->readBuffer(Command::ATTLOG_RRQ),
            'buffer_fct1' => fn () => $this->readBuffer(Command::ATTLOG_RRQ, Command::FCT_ATTLOG),
            'direct' => fn () => $this->readDirect(Command::ATTLOG_RRQ),
            // zkemkeeper style: disable the device + REFRESH_DATA, then read
            'disabled_fct0' => fn () => $this->whileDisabled(fn () => $this->readBuffer(Command::ATTLOG_RRQ)),
            'disabled_direct' => fn () => $this->whileDisabled(fn () => $this->readDirect(Command::ATTLOG_RRQ)),
        ];

        $attempts = [];
        foreach ($methods as $name => $read) {
            try {
                $this->ensureConnected();
                $this->lastRead = [];
                $data = $read();
                $attempts[$name] = ['ok' => true, 'bytes' => strlen($data), 'read' => $this->lastRead];

                if (strlen($data) >= 4) {
                    return ['data' => $data, 'method' => $name, 'attempts' => $attempts];
                }
            } catch (ZktecoException $e) {
                $attempts[$name] = ['ok' => false, 'error' => $e->getMessage(), 'read' => $this->lastRead];
                // Secure sessions need a new session after a refusal
                $this->bulkDirty = true;
            }
        }

        // Device reports 0 records and no method returned data -> empty log
        if ($records === 0) {
            return ['data' => '', 'method' => null, 'attempts' => $attempts];
        }

        $why = implode(' | ', array_map(
            fn ($n, $a) => "$n: " . ($a['error'] ?? 'empty'),
            array_keys($attempts),
            $attempts
        ));

        throw new ZktecoException("Device did not return attendance ($why).");
    }

    /** Run the callback with the device disabled, then enable it again. */
    private function whileDisabled(callable $fn)
    {
        $this->command(Command::DISABLE_DEVICE);
        $this->tryCommand(Command::REFRESH_DATA);

        try {
            return $fn();
        } finally {
            $this->tryCommand(Command::ENABLE_DEVICE);
        }
    }

    /**
     * Send a command and read the data directly (PREPARE_DATA -> DATA... -> ACK_OK).
     */
    private function readDirect(int $command): string
    {
        $r = $this->command($command);
        $codes = [$r['code']];

        try {
            if (in_array($r['code'], [Command::DATA, Command::ACK_DATA, Command::ACK_OK], true)) {
                return $r['data'];
            }
            if ($r['code'] !== Command::PREPARE_DATA) {
                throw new ZktecoException("Device refused direct read (code {$r['code']}).");
            }

            $size = strlen($r['data']) >= 4 ? unpack('V', substr($r['data'], 0, 4))[1] : 0;
            $out = '';
            for ($i = 0; $i < 100000; $i++) {
                $p = $this->receivePacket();
                $codes[] = $p['code'];
                if (in_array($p['code'], [Command::DATA, Command::ACK_DATA], true)) {
                    $out .= $p['data'];
                    if ($size > 0 && strlen($out) >= $size) {
                        break;
                    }

                    continue;
                }
                break; // ACK_OK or anything else = done
            }

            return $out;
        } finally {
            $this->lastRead = ['mode' => 'direct', 'codes' => array_slice($codes, 0, 10)];
            if ($this->mode === 'secure') {
                $this->bulkDirty = true;
            }
        }
    }

    /**
     * Raw ATTLOG buffer -> records.
     *
     * @return array<int, array{uid:int,user_id:string,id:string,state:int,type:int,timestamp:string}>
     */
    private function parseAttendance(string $data, int $records): array
    {
        if (strlen($data) < 4) {
            return [];
        }

        $total = unpack('V', substr($data, 0, 4))[1];
        $data = substr($data, 4);
        if ($total <= 0 || $total > strlen($data)) {
            $total = strlen($data);
        }
        $data = substr($data, 0, $total);

        $size = $this->attendanceRecordSize($data, $total, $records);
        if ($size === 0) {
            return [];
        }

        $uidMap = null;
        $out = [];
        $len = strlen($data);

        for ($o = 0; $o + $size <= $len; $o += $size) {
            $chunk = substr($data, $o, $size);

            if ($size === 8) {
                $r = unpack('vuid/Cstate/a4time/Ctype', $chunk);
                if ($uidMap === null) {
                    $uidMap = array_column($this->getUsers(), 'user_id', 'uid');
                }
                $userId = (string) ($uidMap[$r['uid']] ?? $r['uid']);
            } elseif ($size === 16) {
                $r = unpack('Vuser_id/a4time/Cstate/Ctype/a2reserved/Vworkcode', $chunk);
                $r['uid'] = $r['user_id'];
                $userId = (string) $r['user_id'];
            } else {
                $r = unpack('vuid/a24user_id/Cstate/a4time/Ctype', $chunk);
                $userId = Packet::cstr($r['user_id']);

                if (! $this->plausibleTime($r['time'])) {
                    // Some new firmware: PIN(24) verify(1) state(1) time(4) ...
                    $alt = unpack('a24user_id/Cstate/Ctype/a4time', $chunk);
                    if ($this->plausibleTime($alt['time'])) {
                        $userId = Packet::cstr($alt['user_id']);
                        $r = ['uid' => (int) $userId, 'state' => $alt['state'], 'type' => $alt['type'], 'time' => $alt['time']];
                    }
                }
            }

            $out[] = [
                'uid' => $r['uid'],
                'user_id' => $userId,
                'id' => $userId, // rats/zkteco compatible key
                'state' => $r['state'],
                'type' => $r['type'],
                'timestamp' => Packet::decodeTime($r['time']),
            ];
        }

        return $out;
    }

    /**
     * Work out the record size (8 / 16 / 40 / larger): from the record count
     * when known, otherwise by checking the first record's timestamp.
     */
    private function attendanceRecordSize(string $data, int $total, int $records): int
    {
        if ($total === 0) {
            return 0;
        }

        if ($records > 0 && $total % $records === 0) {
            $size = intdiv($total, $records);
            if (in_array($size, [8, 16, 40], true) || $size > 40) {
                return $size;
            }
        }

        // Time offset: 8 -> 3, 16 -> 4, 40 -> 27 (or 26 in the newer layout)
        $timeAt = [40 => [27, 26], 16 => [4], 8 => [3]];
        foreach ($timeAt as $size => $offsets) {
            if ($total % $size !== 0 || strlen($data) < $size) {
                continue;
            }
            foreach ($offsets as $off) {
                if ($this->plausibleTime(substr($data, $off, 4))) {
                    return $size;
                }
            }
        }

        return ($total % 40 === 0) ? 40 : (($total % 16 === 0) ? 16 : 8);
    }

    /**
     * Diagnostics for when no attendance comes back: what the device answers.
     * Reads only; nothing is saved or changed.
     */
    public function attendanceDebug(): array
    {
        $this->ensureConnected();
        $sizes = $this->sizes();

        $info = [
            'protocol' => $this->activeProtocol,
            'mode' => $this->mode,
            'sizes' => $sizes,
            'raw_sizes' => $this->rawSizes,
        ];

        try {
            $res = $this->readAttendanceBuffer($sizes['records']);
            $data = $res['data'];
            $info['method'] = $res['method'];
            $info['attempts'] = $res['attempts'];
            $info['bytes'] = strlen($data);
            $info['header_total'] = strlen($data) >= 4 ? unpack('V', substr($data, 0, 4))[1] : null;
            $info['hex_head'] = bin2hex(substr($data, 0, 128));
            $info['parsed'] = count($this->parseAttendance($data, $sizes['records']));
        } catch (Throwable $e) {
            $info['error'] = $e->getMessage();
        }

        return $info;
    }

    private function plausibleTime(string $raw): bool
    {
        $year = (int) substr(Packet::decodeTime($raw), 0, 4);

        return $year >= 2005 && $year <= (int) date('Y') + 1;
    }

    public function clearAttendance(): bool
    {
        $this->ensureConnected();

        return $this->ok($this->command(Command::CLEAR_ATTLOG));
    }

    /* ------------------------------------------------------------------ */
    /*  Buffered (large) reads */
    /* ------------------------------------------------------------------ */

    private function readBuffer(int $command, int $fct = 0, int $ext = 0): string
    {
        if ($this->mode === 'secure') {
            return $this->readBufferSecure($command, $fct, $ext);
        }

        $maxChunk = $this->activeProtocol === 'tcp' ? 0xFFC0 : 16 * 1024;

        $r = $this->command(Command::PREPARE_BUFFER, pack('CvVV', 1, $command, $fct, $ext));
        $this->lastRead = ['mode' => 'legacy', 'prepare_code' => $r['code'], 'prepare_len' => strlen($r['data']), 'prepare_hex' => bin2hex(substr($r['data'], 0, 32))];

        if ($r['code'] === Command::DATA) {
            return $r['data'];
        }
        if (! $this->ok($r) || strlen($r['data']) < 5) {
            throw new ZktecoException("Device refused buffer read (code {$r['code']}).");
        }

        $size = unpack('V', substr($r['data'], 1, 4))[1];
        $out = '';
        $start = 0;

        while ($start < $size) {
            $chunk = min($maxChunk, $size - $start);
            $out .= $this->readChunk($start, $chunk);
            $start += $chunk;
        }

        $this->command(Command::FREE_DATA);

        return $out;
    }

    /**
     * Bulk read on secure firmware. The device sometimes sends extra empty
     * ACK_OKs, which are skipped, and the session is renewed after the read.
     */
    private function readBufferSecure(int $command, int $fct, int $ext): string
    {
        $this->tryCommand(Command::FREE_DATA);

        try {
            $r = $this->command(Command::PREPARE_BUFFER, pack('CvVV', 1, $command, $fct, $ext));
            $codes = [$r['code']];
            for ($i = 0; $r['code'] === Command::ACK_OK && $r['data'] === '' && $i < 3; $i++) {
                $r = $this->receivePacket();
                $codes[] = $r['code'];
            }
            $this->lastRead = ['mode' => 'secure', 'prepare_codes' => $codes, 'prepare_len' => strlen($r['data']), 'prepare_hex' => bin2hex(substr($r['data'], 0, 32))];

            if (in_array($r['code'], [Command::DATA, Command::ACK_DATA], true)) {
                return $r['data'];
            }
            if ($r['code'] !== Command::ACK_OK && $r['code'] !== Command::PREPARE_DATA) {
                throw new ZktecoException("Device refused buffer read (code {$r['code']}).");
            }
            if ($r['data'] === '') {
                return '';
            }

            $d = $r['data'];
            $size = unpack('V', substr($d, 0, 4))[1];
            if (strlen($d) >= 9 && $d[0] === "\0") {
                $s1 = unpack('V', substr($d, 1, 4))[1];
                $s2 = unpack('V', substr($d, 5, 4))[1];
                if ($s1 > 0 && ($s1 === $s2 || $s2 === 0)) {
                    $size = $s1;
                }
            }

            $out = '';
            while (strlen($out) < $size) {
                $want = min(16 * 1024, $size - strlen($out));
                $r = $this->command(Command::READ_BUFFER, pack('VV', strlen($out), $want));

                for ($i = 0; $i < 5; $i++) {
                    $isData = in_array($r['code'], [Command::DATA, Command::ACK_DATA], true);
                    $skip = $r['code'] === Command::PREPARE_DATA || ($r['code'] === Command::ACK_OK && $r['data'] === '');
                    if ($isData || ! $skip) {
                        break;
                    }
                    $r = $this->receivePacket();
                }

                if (! in_array($r['code'], [Command::DATA, Command::ACK_DATA, Command::ACK_OK], true) || $r['data'] === '') {
                    throw new ZktecoException('Device stopped sending data at '.strlen($out)." / $size bytes (code {$r['code']}).");
                }
                $out .= substr($r['data'], 0, $want);
            }

            return $out;
        } finally {
            $this->bulkDirty = true;
            $this->tryCommand(Command::FREE_DATA);
        }
    }

    private function tryCommand(int $command, string $data = ''): void
    {
        try {
            $this->command($command, $data);
        } catch (Throwable $e) {
            // ignore
        }
    }

    private function readChunk(int $start, int $size): string
    {
        for ($try = 0; $try < 3; $try++) {
            $r = $this->command(Command::READ_BUFFER, pack('VV', $start, $size));

            if ($r['code'] === Command::DATA) {
                return $r['data'];
            }

            if ($r['code'] === Command::PREPARE_DATA) {
                $buf = '';
                while (true) {
                    $p = $this->receivePacket();
                    if ($p['code'] === Command::DATA) {
                        $buf .= $p['data'];

                        continue;
                    }
                    if ($p['code'] === Command::ACK_OK) {
                        return $buf;
                    }
                    break;
                }
            }
        }

        throw new ZktecoException("Failed to read data chunk at offset $start.");
    }

    /* ------------------------------------------------------------------ */
    /*  Low level I/O */
    /* ------------------------------------------------------------------ */

    private function command(int $command, string $data = ''): array
    {
        if ($this->mode === 'legacy') {
            $this->write(Packet::header($command, $this->sessionId, $this->replyId, $data));
        } else {
            $packet = Packet::exactHeader($command, $this->sessionId, $this->replyId, $data);
            $this->replyId = ($this->replyId + 1) & 0xFFFF;

            $this->writeRaw($this->mode === 'secure'
                ? SecureCrypto::encryptFrame($packet, $this->aesKey)
                : Packet::tcpTop($packet));
        }

        $resp = $this->receivePacket();
        if ($this->mode === 'legacy') {
            $this->replyId = $resp['reply'];
        }
        $this->lastCode = $resp['code'];
        $this->lastData = $resp['data'];

        return $resp;
    }

    private function ok(array $r): bool
    {
        return in_array($r['code'], [Command::ACK_OK, Command::PREPARE_DATA, Command::DATA], true);
    }

    private function ensureConnected(): void
    {
        if ($this->connected && $this->mode === 'secure' && $this->bulkDirty) {
            // Secure firmware needs a new session after a bulk read
            $this->disconnect();
        }
        if (! $this->connected) {
            $this->connect();
        }
    }

    private function openSocket(): void
    {
        $this->closeSocket();

        $tv = ['sec' => $this->timeout, 'usec' => 0];

        if ($this->activeProtocol === 'tcp') {
            $s = @socket_create(AF_INET, SOCK_STREAM, SOL_TCP);
            if ($s === false) {
                throw new ZktecoException('socket_create failed: '.socket_strerror(socket_last_error()));
            }

            socket_set_nonblock($s);
            @socket_connect($s, $this->ip, $this->port);

            $r = null;
            $w = [$s];
            $e = null;
            if (@socket_select($r, $w, $e, $this->timeout) !== 1) {
                socket_close($s);
                throw new ZktecoException('TCP connect timeout');
            }
            $err = socket_get_option($s, SOL_SOCKET, SO_ERROR);
            if ($err !== 0) {
                socket_close($s);
                throw new ZktecoException('TCP connect failed: '.socket_strerror($err));
            }
            socket_set_block($s);
        } else {
            $s = @socket_create(AF_INET, SOCK_DGRAM, SOL_UDP);
            if ($s === false) {
                throw new ZktecoException('socket_create failed: '.socket_strerror(socket_last_error()));
            }
        }

        socket_set_option($s, SOL_SOCKET, SO_RCVTIMEO, $tv);
        socket_set_option($s, SOL_SOCKET, SO_SNDTIMEO, $tv);

        $this->socket = $s;
    }

    private function closeSocket(): void
    {
        if ($this->socket) {
            @socket_close($this->socket);
        }
        $this->socket = null;
        $this->connected = false;
        $this->mode = 'legacy';
        $this->aesKey = null;
        $this->bulkDirty = false;
    }

    private function write(string $packet): void
    {
        if (! $this->socket) {
            throw new ZktecoException('Socket is not open.');
        }

        if ($this->activeProtocol === 'tcp') {
            $this->writeRaw(Packet::tcpTop($packet));
        } else {
            $n = @socket_sendto($this->socket, $packet, strlen($packet), 0, $this->ip, $this->port);
            if ($n === false) {
                throw new ZktecoException('UDP send failed: '.socket_strerror(socket_last_error($this->socket)));
            }
        }
    }

    private function writeRaw(string $buf): void
    {
        if (! $this->socket) {
            throw new ZktecoException('Socket is not open.');
        }

        while ($buf !== '') {
            $n = @socket_write($this->socket, $buf, strlen($buf));
            if ($n === false || $n === 0) {
                throw new ZktecoException('TCP write failed: '.socket_strerror(socket_last_error($this->socket)));
            }
            $buf = substr($buf, $n);
        }
    }

    /** One ZK packet: ['code','checksum','session','reply','data'] */
    private function receivePacket(): array
    {
        if ($this->activeProtocol === 'tcp') {
            // Find the magic (PP\x82} = plain, PP\x83| = encrypted)
            $win = $this->readExact(4);
            $skipped = 0;
            while ($win !== "\x50\x50\x82\x7D" && $win !== "\x50\x50\x83\x7C") {
                if (++$skipped > 65536) {
                    throw new ZktecoException('Invalid TCP stream from device.');
                }
                $win = substr($win, 1).$this->readExact(1);
            }
            $len = unpack('V', $this->readExact(4))[1];
            if ($len < 8 || $len > 16 * 1024 * 1024) {
                throw new ZktecoException("Invalid TCP packet length $len.");
            }
            $raw = $this->readExact($len);

            if ($win === "\x50\x50\x83\x7C") {
                if ($this->aesKey === null) {
                    throw new ZktecoException('Got an encrypted frame before the secure session was ready.');
                }
                $raw = SecureCrypto::decryptPayload($raw, $this->aesKey);
            }
        } else {
            $raw = '';
            $from = '';
            $port = 0;
            $n = @socket_recvfrom($this->socket, $raw, 65535, 0, $from, $port);
            if ($n === false || $n < 8) {
                throw new ZktecoException('No reply from device (timeout).');
            }
        }

        if (strlen($raw) < 8) {
            throw new ZktecoException('Short packet from device.');
        }

        $h = unpack('vcode/vchecksum/vsession/vreply', substr($raw, 0, 8));
        $h['data'] = (string) substr($raw, 8);

        return $h;
    }

    private function readExact(int $len): string
    {
        $buf = '';
        while (strlen($buf) < $len) {
            $chunk = '';
            $n = @socket_recv($this->socket, $chunk, $len - strlen($buf), 0);
            if ($n === false || $n === 0) {
                throw new ZktecoException('No reply from device (timeout / connection closed).');
            }
            $buf .= $chunk;
        }

        return $buf;
    }
}
