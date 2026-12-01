<?php

namespace Alal\Zkteco\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static \Alal\Zkteco\ZKClient device(?string $name = null)
 * @method static \Alal\Zkteco\ZKClient make(string $ip, int $port = 4370, int|string $commKey = 0, string $protocol = 'udp', int $timeout = 5, ?int $userPacketSize = null)
 * @method static array devices()
 *
 * @see \Alal\Zkteco\ZktecoManager
 */
class Zkteco extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return 'zkteco';
    }
}
