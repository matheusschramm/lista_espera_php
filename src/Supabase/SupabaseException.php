<?php

declare(strict_types=1);

namespace App\Supabase;

use RuntimeException;

/**
 * Erro retornado pelo Supabase (PostgREST ou Auth).
 *
 * $pgCode traz o código do PostgreSQL quando existir, por exemplo:
 *   23505 = violação de chave única
 *   23503 = violação de chave estrangeira
 */
class SupabaseException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?string $pgCode = null,
        public readonly int $httpStatus = 0,
        public readonly ?string $details = null,
    ) {
        parent::__construct($message, $httpStatus);
    }
}
