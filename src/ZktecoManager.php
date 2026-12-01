<?php

namespace Alal\Zkteco;

use Alal\Zkteco\Exceptions\ZktecoException;
use Alal\Zkteco\Models\Device;
use Throwable;

class ZktecoManager
{
    public function __construct(private array $config) {}

    /**
     * Client for a named device: a database device (Device model) first,
     * then config('zkteco.devices').
     *
     *   Zkteco::device('main')->run(fn ($zk) => $zk->getAttendance());
     */
    public function device(?string $name = null): ZKClient
    {
        $name ??= $this->config['default'] ?? null;

        if ($name !== null && ($device = $this->databaseDevice($name))) {
            return $device->client();
        }

        $cfg = $name !== null ? ($this->config['devices'][$name] ?? null) : null;
        if (! $cfg) {
            throw new ZktecoException("ZKTeco device [$name] not found in the devices table or config/zkteco.php.");
        }

        return $this->make(
            $cfg['ip'],
            (int) ($cfg['port'] ?? 4370),
            $cfg['comm_key'] ?? 0,
            $cfg['protocol'] ?? 'udp',
            (int) ($cfg['timeout'] ?? 5),
            $cfg['user_packet_size'] ?? null
        );
    }

    /**
     * Client without any stored device:
     *   Zkteco::make('192.168.1.201', 4370, '000000', 'tcp')
     */
    public function make(
        string $ip,
        int $port = 4370,
        $commKey = 0,
        string $protocol = 'udp',
        int $timeout = 5,
        ?int $userPacketSize = null
    ): ZKClient {
        return new ZKClient($ip, $port, $commKey, $protocol, $timeout, $userPacketSize);
    }

    /** Names of all known devices (database + config). */
    public function devices(): array
    {
        $names = array_keys($this->config['devices'] ?? []);

        try {
            $names = array_merge(Device::query()->orderBy('name')->pluck('name')->all(), $names);
        } catch (Throwable) {
            // table not migrated yet
        }

        return array_values(array_unique($names));
    }

    private function databaseDevice(string $name): ?Device
    {
        try {
            return Device::query()->where('name', $name)->first();
        } catch (Throwable) {
            return null; // table not migrated yet
        }
    }
}
