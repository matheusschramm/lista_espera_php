<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Mensagens de aviso que sobrevivem a um redirecionamento
 * (exibidas como "toast" no canto da tela).
 */
final class Flash
{
    public static function erro(string $mensagem): void
    {
        $_SESSION['flash'][] = ['tipo' => 'erro', 'mensagem' => $mensagem];
    }

    public static function sucesso(string $mensagem): void
    {
        $_SESSION['flash'][] = ['tipo' => 'sucesso', 'mensagem' => $mensagem];
    }

    /** Lê e apaga as mensagens pendentes. */
    public static function consumir(): array
    {
        $mensagens = $_SESSION['flash'] ?? [];
        unset($_SESSION['flash']);
        return $mensagens;
    }
}
