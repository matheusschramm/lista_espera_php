<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Support\Csrf;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Slim\Psr7\Response;

/** Bloqueia requisições POST sem o token CSRF correto. */
final class CsrfMiddleware implements MiddlewareInterface
{
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if ($request->getMethod() === 'POST') {
            $body = (array) $request->getParsedBody();
            if (!Csrf::valido($body['_csrf'] ?? null)) {
                $response = new Response(419);
                $response->getBody()->write('Sessão expirada. Volte, recarregue a página e tente novamente.');
                return $response;
            }
        }

        return $handler->handle($request);
    }
}
