<?php

namespace App\Enum;

/**
 * Протокол проксі. Значення зберігаються в БД (proxy.type).
 */
enum ProxyType: string
{
    case Http = 'http';
    case Socks5 = 'socks5';
}
