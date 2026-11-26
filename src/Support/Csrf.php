<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Proteção simples contra CSRF: todo formulário POST precisa enviar
 * o token da sessão no campo "_csrf" (gerado por {{ csrf_field() }}).
 */
final class Csrf
{
    public static function token(): string
    {
        if (empty($_SESSION['csrf'])) {
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf'];
    }

    public static function valido(?string $token): bool
    {
        return is_string($token) && hash_equals(self::token(), $token);
    }
}
