<?php

namespace App\Enum;

/**
 * Куди дозволено доступ. Значення зберігаються в БД (white_list.type): змінювати лише разом з міграцією.
 */
enum WhiteListType: string
{
    case Web = 'web';
    case Api = 'api';
}
