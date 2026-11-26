<?php

declare(strict_types=1);

use App\Middleware\CsrfMiddleware;
use App\Supabase\SupabaseClient;
use App\Supabase\SupabaseException;
use App\Support\TwigExtension;
use Dotenv\Dotenv;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Exception\HttpNotFoundException;
use Slim\Factory\AppFactory;
use Slim\Psr7\Response;
use Slim\Views\Twig;
use Slim\Views\TwigMiddleware;

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';

// ─── Configuração (.env) ──────────────────────────────────────────────────────

Dotenv::createImmutable($root)->safeLoad();

$env = fn (string $key, ?string $default = null) => $_ENV[$key] ?? $_SERVER[$key] ?? $default;

$supabaseUrl = $env('SUPABASE_URL');
// Chave publishable (sb_publishable_...) ou a antiga chave anon
$supabaseKey = $env('SUPABASE_KEY') ?? $env('SUPABASE_ANON_KEY');
$debug       = filter_var($env('APP_DEBUG', 'false'), FILTER_VALIDATE_BOOLEAN);

if (!$supabaseUrl || !$supabaseKey) {
    http_response_code(500);
    exit('Configure SUPABASE_URL e SUPABASE_KEY no arquivo .env (veja .env.example).');
}

date_default_timezone_set($env('APP_TIMEZONE', 'America/Sao_Paulo'));
setlocale(LC_COLLATE, 'pt_BR.UTF-8', 'pt_BR', 'Portuguese_Brazil.1252');

// ─── Sessão ───────────────────────────────────────────────────────────────────

session_name('lista_espera');
session_start([
    'cookie_httponly' => true,
    'cookie_samesite' => 'Lax',
    'cookie_secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
]);

// ─── Caminho base ─────────────────────────────────────────────────────────────
// No XAMPP o app fica em http://localhost/lista_espera (o .htaccess da raiz
// redireciona para public/). Com "php -S" ele fica na raiz do servidor.

$basePath = $env('APP_BASE_PATH');
if ($basePath === null) {
    $scriptDir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
    $uri = $_SERVER['REQUEST_URI'] ?? '/';
    $basePath = str_starts_with($uri, $scriptDir . '/') || $uri === $scriptDir
        ? $scriptDir
        : preg_replace('#/public$#', '', $scriptDir);
}
$basePath = rtrim($basePath, '/');

// ─── Serviços ─────────────────────────────────────────────────────────────────

$supabase = new SupabaseClient($supabaseUrl, $supabaseKey);

$twig = Twig::create($root . '/templates', [
    'cache'       => false,
    'debug'       => $debug,
    'strict_variables' => false,
]);
$twig->addExtension(new TwigExtension($basePath));

// ─── App ──────────────────────────────────────────────────────────────────────

$app = AppFactory::create();
$app->setBasePath($basePath);

require __DIR__ . '/routes.php';

$app->add(new CsrfMiddleware());
$app->add(TwigMiddleware::create($app, $twig));
$app->addBodyParsingMiddleware();
$app->addRoutingMiddleware();

// Tratamento de erros
$errorMiddleware = $app->addErrorMiddleware($debug, true, true);

// Página 404
$errorMiddleware->setErrorHandler(HttpNotFoundException::class, function (ServerRequestInterface $request) use ($twig, $supabase) {
    return $twig->render(new Response(404), 'erro/nao_encontrado.twig', ['usuario' => $supabase->user(), 'avisos' => []]);
});

// Token do Supabase inválido/expirado → volta para o login
$errorMiddleware->setErrorHandler(SupabaseException::class, function (ServerRequestInterface $request, Throwable $e, bool $displayDetails) use ($twig, $supabase, $basePath) {
    /** @var SupabaseException $e */
    if ($e->httpStatus === 401) {
        unset($_SESSION['auth']);
        return (new Response(302))->withHeader('Location', $basePath . '/login');
    }

    return $twig->render(new Response(500), 'erro/erro.twig', [
        'mensagem' => $e->getMessage(),
        'detalhes' => $displayDetails ? $e->details : null,
        'usuario'  => $supabase->user(),
        'avisos'   => [],
    ]);
});

return $app;
