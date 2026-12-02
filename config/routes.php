<?php

declare(strict_types=1);

/**
 * Rotas do aplicativo.
 *
 * @var Slim\App $app
 * @var App\Supabase\SupabaseClient $supabase
 * @var Slim\Views\Twig $twig
 * @var string $basePath
 */

use App\Controllers\AgendaController;
use App\Controllers\AgendamentoController;
use App\Controllers\AtividadeController;
use App\Controllers\AuthController;
use App\Controllers\PessoaController;
use App\Middleware\AuthMiddleware;
use Slim\Routing\RouteCollectorProxy;

$auth         = new AuthController($supabase, $twig, $basePath);
$pessoas      = new PessoaController($supabase, $twig, $basePath);
$agendamentos = new AgendamentoController($supabase, $twig, $basePath);
$agenda       = new AgendaController($supabase, $twig, $basePath);
$atividades   = new AtividadeController($supabase, $twig, $basePath);

// ─── Públicas (só para quem NÃO está logado) ─────────────────────────────────

$app->group('', function (RouteCollectorProxy $r) use ($auth) {
    $r->get('/login', [$auth, 'form']);
    $r->post('/login', [$auth, 'login']);
})->add(AuthMiddleware::guest($supabase, $basePath));

// ─── Protegidas (exigem login) ───────────────────────────────────────────────

$app->group('', function (RouteCollectorProxy $r) use ($auth, $pessoas, $agendamentos, $agenda, $atividades) {
    $r->post('/logout', [$auth, 'logout']);

    // Lista de espera e pessoas
    $r->get('/', [$pessoas, 'index']);
    $r->get('/pessoas/novo', [$pessoas, 'create']);
    $r->post('/pessoas', [$pessoas, 'store']);
    $r->get('/pessoas/{id:\d+}', [$pessoas, 'show']);
    $r->get('/pessoas/{id:\d+}/editar', [$pessoas, 'edit']);
    $r->post('/pessoas/{id:\d+}/editar', [$pessoas, 'update']);
    $r->post('/pessoas/{id:\d+}/atividades', [$pessoas, 'updateAtividades']);
    $r->post('/pessoas/{id:\d+}/status', [$pessoas, 'updateStatus']);
    $r->post('/pessoas/{id:\d+}/excluir', [$pessoas, 'destroy']);

    // Contato / agendamento
    $r->get('/pessoas/{id:\d+}/agendar', [$agendamentos, 'form']);
    $r->post('/pessoas/{id:\d+}/agendar', [$agendamentos, 'save']);

    // Agenda
    $r->get('/agenda', [$agenda, 'index']);

    // Tipos de atividades
    $r->get('/atividades', [$atividades, 'index']);
    $r->post('/atividades', [$atividades, 'store']);
    $r->post('/atividades/{id:\d+}', [$atividades, 'update']);
    $r->post('/atividades/{id:\d+}/excluir', [$atividades, 'destroy']);
})->add(new AuthMiddleware($supabase, $basePath));
