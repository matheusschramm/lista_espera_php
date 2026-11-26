<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Supabase\SupabaseException;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/** Tela de login e logout (Login.jsx + AuthContext.jsx). */
final class AuthController extends Controller
{
    public function form(Request $request, Response $response): Response
    {
        return $this->render($request, $response, 'auth/login.twig');
    }

    public function login(Request $request, Response $response): Response
    {
        $dados = $this->input($request);
        $email = self::texto($dados, 'email');
        $senha = (string) ($dados['password'] ?? '');

        try {
            $this->supabase->signIn($email, $senha);
        } catch (SupabaseException $e) {
            $erro = $e->httpStatus === 0 ? $e->getMessage() : 'E-mail ou senha incorretos.';
            return $this->render($request, $response, 'auth/login.twig', [
                'erro'  => $erro,
                'email' => $email,
            ], 401);
        }

        session_regenerate_id(true);
        return $this->redirect($response, '/');
    }

    public function logout(Request $request, Response $response): Response
    {
        $this->supabase->signOut();
        return $this->redirect($response, '/login');
    }
}
