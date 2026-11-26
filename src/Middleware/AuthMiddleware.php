<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Supabase\SupabaseClient;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Slim\Psr7\Response;

/**
 * Rotas protegidas: sem sessão válida → redireciona para /login.
 * Rotas públicas (modo "guest"): com sessão → redireciona para /.
 * Equivale ao ProtectedRoute / PublicRoute do App.jsx.
 */
final class AuthMiddleware implements MiddlewareInterface
{
    public function __construct(
        private readonly SupabaseClient $supabase,
        private readonly string $basePath,
        private readonly bool $guest = false,
    ) {
    }

    public static function guest(SupabaseClient $supabase, string $basePath): self
    {
        return new self($supabase, $basePath, true);
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $logado = $this->supabase->ensureValidSession();

        if ($this->guest && $logado) {
            return $this->redirect('/');
        }
        if (!$this->guest && !$logado) {
            return $this->redirect('/login');
        }

        return $handler->handle($request);
    }

    private function redirect(string $path): ResponseInterface
    {
        return (new Response(302))->withHeader('Location', $this->basePath . $path);
    }
}
