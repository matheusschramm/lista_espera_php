<?php

declare(strict_types=1);

namespace App\Supabase;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use Psr\Http\Message\ResponseInterface;

/**
 * Cliente mínimo do Supabase, equivalente ao que o app em Node usava
 * com o supabase-js:
 *
 *   - Auth  (/auth/v1)  → login com e-mail/senha, renovação de token e logout
 *   - REST  (/rest/v1)  → consultas às tabelas via PostgREST
 *
 * O token do usuário fica guardado na sessão PHP ($_SESSION['auth']) e é
 * enviado em todas as consultas, então as regras de acesso (RLS) do banco
 * continuam valendo do mesmo jeito.
 */
class SupabaseClient
{
    private Client $http;

    public function __construct(
        private readonly string $url,
        private readonly string $anonKey,
    ) {
        $this->http = new Client([
            'base_uri'    => rtrim($url, '/') . '/',
            'timeout'     => 15,
            'http_errors' => false,
        ]);
    }

    /** Inicia uma consulta em uma tabela: $supabase->from('pessoas')->select(...)->get() */
    public function from(string $table): QueryBuilder
    {
        return new QueryBuilder($this, $table);
    }

    // ─── Auth ────────────────────────────────────────────────────────────────

    /** Faz login e guarda a sessão. Lança SupabaseException se e-mail/senha estiverem errados. */
    public function signIn(string $email, string $password): array
    {
        $res = $this->send('POST', 'auth/v1/token?grant_type=password', [
            'json' => ['email' => $email, 'password' => $password],
        ], false);

        $session = $this->decode($res);
        $this->storeSession($session);

        return $session;
    }

    public function signOut(): void
    {
        if ($this->session()) {
            try {
                $this->send('POST', 'auth/v1/logout', [], true);
            } catch (\Throwable) {
                // Se falhar, a sessão local é encerrada mesmo assim
            }
        }
        unset($_SESSION['auth']);
    }

    /** Sessão atual (ou null se não estiver logado). */
    public function session(): ?array
    {
        return $_SESSION['auth'] ?? null;
    }

    public function user(): ?array
    {
        return $this->session()['user'] ?? null;
    }

    /**
     * Garante que existe um token válido, renovando-o se estiver para expirar.
     * Retorna false se não houver sessão ou se a renovação falhar.
     */
    public function ensureValidSession(): bool
    {
        $session = $this->session();
        if (!$session) {
            return false;
        }

        if (($session['expires_at'] ?? 0) - 60 > time()) {
            return true;
        }

        try {
            $res = $this->send('POST', 'auth/v1/token?grant_type=refresh_token', [
                'json' => ['refresh_token' => $session['refresh_token'] ?? ''],
            ], false);
            $this->storeSession($this->decode($res));
            return true;
        } catch (SupabaseException) {
            unset($_SESSION['auth']);
            return false;
        }
    }

    private function storeSession(array $session): void
    {
        $_SESSION['auth'] = [
            'access_token'  => $session['access_token'],
            'refresh_token' => $session['refresh_token'],
            'expires_at'    => $session['expires_at'] ?? (time() + (int) ($session['expires_in'] ?? 3600)),
            'user'          => [
                'id'    => $session['user']['id'] ?? null,
                'email' => $session['user']['email'] ?? null,
                // Nome, se tiver sido preenchido no Supabase (user_metadata)
                'nome'  => $session['user']['user_metadata']['full_name']
                    ?? $session['user']['user_metadata']['name']
                    ?? null,
            ],
        ];
    }

    // ─── HTTP ────────────────────────────────────────────────────────────────

    /**
     * Envia uma requisição ao Supabase com os cabeçalhos de autenticação.
     * Usado pelo QueryBuilder e pelos métodos de Auth.
     */
    public function send(string $method, string $path, array $options = [], bool $withUserToken = true): ResponseInterface
    {
        try {
            return $this->http->request($method, $path, $this->withAuth($options, $withUserToken));
        } catch (ConnectException $e) {
            throw new SupabaseException('Não foi possível conectar ao Supabase. Verifique a internet e o .env.', null, 0, $e->getMessage());
        }
    }

    /**
     * Executa várias consultas de leitura ao mesmo tempo (em paralelo),
     * como o Promise.all() do app em Node.
     *
     *   [$a, $b] = $supabase->all([$qb1, $qb2]);
     *
     * @param array<array-key, QueryBuilder> $queries
     * @return array<array-key, array> resultados na mesma ordem/chaves
     */
    public function all(array $queries): array
    {
        $promises = [];
        foreach ($queries as $key => $query) {
            $promises[$key] = $this->http->requestAsync('GET', $query->toPath(), $this->withAuth([]))
                ->then(fn (ResponseInterface $res) => $this->decode($res) ?? []);
        }

        try {
            return \GuzzleHttp\Promise\Utils::unwrap($promises);
        } catch (ConnectException $e) {
            throw new SupabaseException('Não foi possível conectar ao Supabase. Verifique a internet e o .env.', null, 0, $e->getMessage());
        }
    }

    private function withAuth(array $options, bool $withUserToken = true): array
    {
        $token = $withUserToken && $this->session()
            ? $this->session()['access_token']
            : $this->anonKey;

        $options['headers'] = array_merge([
            'apikey'        => $this->anonKey,
            'Authorization' => 'Bearer ' . $token,
            'Accept'        => 'application/json',
        ], $options['headers'] ?? []);

        return $options;
    }

    /** Converte a resposta em array, lançando SupabaseException se for um erro. */
    public function decode(ResponseInterface $res): mixed
    {
        $body = (string) $res->getBody();
        $data = $body === '' ? null : json_decode($body, true);

        if ($res->getStatusCode() >= 400) {
            $message = $data['message'] ?? $data['msg'] ?? $data['error_description'] ?? $data['error'] ?? 'Erro no Supabase';
            throw new SupabaseException(
                (string) $message,
                isset($data['code']) ? (string) $data['code'] : null,
                $res->getStatusCode(),
                isset($data['details']) ? (string) $data['details'] : null,
            );
        }

        return $data;
    }
}
