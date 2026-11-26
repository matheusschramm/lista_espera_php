<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Supabase\SupabaseClient;
use App\Support\Flash;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\Views\Twig;

/** Base dos controllers: acesso ao Supabase, ao Twig e helpers de resposta. */
abstract class Controller
{
    public function __construct(
        protected readonly SupabaseClient $supabase,
        protected readonly Twig $view,
        protected readonly string $basePath,
    ) {
    }

    protected function render(Request $request, Response $response, string $template, array $data = [], int $status = 200): Response
    {
        $path = substr($request->getUri()->getPath(), strlen($this->basePath)) ?: '/';

        return $this->view->render($response->withStatus($status), $template, $data + [
            'caminho_atual' => $path,
            'usuario'       => $this->supabase->user(),
            'avisos'        => Flash::consumir(),
        ]);
    }

    protected function redirect(Response $response, string $path): Response
    {
        return $response->withStatus(302)->withHeader('Location', $this->basePath . $path);
    }

    /** Campos enviados pelo formulário (POST), com caracteres inválidos em UTF-8 removidos. */
    protected function input(Request $request): array
    {
        $dados = (array) $request->getParsedBody();
        array_walk_recursive($dados, function (&$valor) {
            if (is_string($valor)) {
                $valor = mb_scrub($valor, 'UTF-8');
            }
        });
        return $dados;
    }

    protected static function texto(array $dados, string $campo): string
    {
        return trim((string) ($dados[$campo] ?? ''));
    }

    /** Procura um registro pelo nome, ignorando maiúsculas/minúsculas e espaços extras. */
    protected static function buscarPorNome(array $registros, string $campo, string $nome): ?array
    {
        $alvo = mb_strtolower(preg_replace('/\s+/u', ' ', trim($nome)));
        foreach ($registros as $r) {
            if (mb_strtolower(preg_replace('/\s+/u', ' ', trim((string) $r[$campo]))) === $alvo) {
                return $r;
            }
        }
        return null;
    }

    /** Converte uma lista de IDs vinda do formulário em inteiros únicos. */
    protected static function ids(mixed $valores): array
    {
        return array_values(array_unique(array_filter(
            array_map('intval', (array) $valores),
            fn (int $id) => $id > 0
        )));
    }
}
