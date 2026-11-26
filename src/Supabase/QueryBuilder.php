<?php

declare(strict_types=1);

namespace App\Supabase;

/**
 * Monta consultas para a API REST do Supabase (PostgREST), imitando a
 * sintaxe do supabase-js usada na versão em Node:
 *
 *   $supabase->from('pessoas')
 *       ->select('id, nome, bairros(nome)')
 *       ->eq('id', 10)
 *       ->single();
 *
 * Métodos que executam a consulta: get(), single(), maybeSingle(),
 * insert(), update() e delete().
 */
class QueryBuilder
{
    private string $columns = '*';
    /** @var array<int, array{string, string}> */
    private array $filters = [];
    /** @var string[] */
    private array $orders = [];
    private ?int $limit = null;

    public function __construct(
        private readonly SupabaseClient $client,
        private readonly string $table,
    ) {
    }

    // ─── Montagem ────────────────────────────────────────────────────────────

    public function select(string $columns = '*'): self
    {
        // Remove espaços fora de aspas: "id, nome" → "id,nome"
        $this->columns = preg_replace('/\s+/', '', $columns) ?? $columns;
        return $this;
    }

    public function eq(string $column, mixed $value): self
    {
        return $this->filter($column, 'eq.' . $this->literal($value));
    }

    public function neq(string $column, mixed $value): self
    {
        return $this->filter($column, 'neq.' . $this->literal($value));
    }

    public function gt(string $column, mixed $value): self
    {
        return $this->filter($column, 'gt.' . $this->literal($value));
    }

    public function gte(string $column, mixed $value): self
    {
        return $this->filter($column, 'gte.' . $this->literal($value));
    }

    public function lt(string $column, mixed $value): self
    {
        return $this->filter($column, 'lt.' . $this->literal($value));
    }

    public function lte(string $column, mixed $value): self
    {
        return $this->filter($column, 'lte.' . $this->literal($value));
    }

    public function ilike(string $column, string $pattern): self
    {
        return $this->filter($column, 'ilike.' . $pattern);
    }

    /** @param array<int, mixed> $values */
    public function in(string $column, array $values): self
    {
        $list = implode(',', array_map(fn ($v) => '"' . str_replace('"', '\"', $this->literal($v)) . '"', $values));
        return $this->filter($column, "in.($list)");
    }

    /** is(coluna, null) → "IS NULL" */
    public function is(string $column, ?bool $value): self
    {
        return $this->filter($column, 'is.' . $this->literal($value));
    }

    /** not('dia_hora', 'is', null) → "dia_hora IS NOT NULL" */
    public function not(string $column, string $operator, mixed $value): self
    {
        return $this->filter($column, "not.$operator." . $this->literal($value));
    }

    public function order(string $column, bool $ascending = true): self
    {
        $this->orders[] = $column . ($ascending ? '.asc' : '.desc');
        return $this;
    }

    public function limit(int $limit): self
    {
        $this->limit = $limit;
        return $this;
    }

    // ─── Execução: leitura ───────────────────────────────────────────────────

    /** Retorna uma lista de registros. */
    public function get(): array
    {
        $res = $this->client->send('GET', $this->path());
        return $this->client->decode($res) ?? [];
    }

    /** Caminho da consulta de leitura (usado por SupabaseClient::all). */
    public function toPath(): string
    {
        return $this->path();
    }

    /** Retorna exatamente um registro; lança SupabaseException se não houver (ou houver vários). */
    public function single(): array
    {
        $rows = $this->limit(2)->get();
        if (count($rows) !== 1) {
            throw new SupabaseException('Registro não encontrado.', 'PGRST116', 406);
        }
        return $rows[0];
    }

    /** Retorna um registro ou null. */
    public function maybeSingle(): ?array
    {
        $rows = $this->get();
        if (count($rows) > 1) {
            throw new SupabaseException('A consulta retornou mais de um registro.', 'PGRST116', 406);
        }
        return $rows[0] ?? null;
    }

    // ─── Execução: escrita ───────────────────────────────────────────────────

    /**
     * Insere um registro (array associativo) ou vários (lista de arrays).
     * Retorna os registros inseridos com as colunas definidas em select().
     */
    public function insert(array $values): array
    {
        $res = $this->client->send('POST', $this->path(withSelect: true), [
            'json'    => $values,
            'headers' => ['Prefer' => 'return=representation'],
        ]);
        return $this->client->decode($res) ?? [];
    }

    /** Atualiza os registros que batem com os filtros. */
    public function update(array $values): array
    {
        $this->assertHasFilters('update');
        $res = $this->client->send('PATCH', $this->path(withSelect: true), [
            'json'    => $values,
            'headers' => ['Prefer' => 'return=representation'],
        ]);
        return $this->client->decode($res) ?? [];
    }

    /** Exclui os registros que batem com os filtros. */
    public function delete(): void
    {
        $this->assertHasFilters('delete');
        $res = $this->client->send('DELETE', $this->path(withSelect: false), [
            'headers' => ['Prefer' => 'return=minimal'],
        ]);
        $this->client->decode($res);
    }

    // ─── Internos ────────────────────────────────────────────────────────────

    private function filter(string $column, string $expression): self
    {
        $this->filters[] = [$column, $expression];
        return $this;
    }

    private function literal(mixed $value): string
    {
        return match (true) {
            $value === null  => 'null',
            $value === true  => 'true',
            $value === false => 'false',
            default          => (string) $value,
        };
    }

    private function assertHasFilters(string $operation): void
    {
        if (!$this->filters) {
            throw new \LogicException("Chamada a $operation() sem filtros em '{$this->table}' bloqueada por segurança.");
        }
    }

    private function path(bool $withSelect = true): string
    {
        $params = [];
        if ($withSelect) {
            $params[] = 'select=' . rawurlencode($this->columns);
        }
        foreach ($this->filters as [$column, $expression]) {
            $params[] = rawurlencode($column) . '=' . rawurlencode($expression);
        }
        if ($this->orders) {
            $params[] = 'order=' . rawurlencode(implode(',', $this->orders));
        }
        if ($this->limit !== null) {
            $params[] = 'limit=' . $this->limit;
        }

        return 'rest/v1/' . rawurlencode($this->table) . ($params ? '?' . implode('&', $params) : '');
    }
}
