<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Supabase\SupabaseException;
use App\Support\Flash;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/**
 * Lista principal, cadastro, edição e ficha da pessoa
 * (ListaPrincipal.jsx, Cadastro.jsx e FichaPessoa.jsx).
 */
final class PessoaController extends Controller
{
    /** Ordem e nomes dos status usados nos filtros da lista. */
    public const TODOS_STATUS = [
        'Aguardando',
        'Em contato',
        'Agendado',
        'Não atendeu/respondeu',
        'Pessoa não compareceu',
        'Agendamento cancelado',
        'Não tem mais interesse',
        'Cadastrado',
    ];

    private const CONTATO_VAZIO = ['numero' => '', 'whatsapp' => false, 'nome_contato' => '', 'parentesco' => ''];

    // ─── Lista principal ─────────────────────────────────────────────────────

    public function index(Request $request, Response $response): Response
    {
        $erro = false;
        try {
            $pessoas = $this->supabase->from('pessoas')
                ->select('id, nome, data_nascimento, cad_unico, criado_em, bairros(nome), periodos(descricao), status(descricao, ordem, exclui_registro)')
                ->order('criado_em')
                ->order('id')
                ->get();
        } catch (SupabaseException) {
            $pessoas = [];
            $erro = true;
        }

        $posicoes = self::posicoesNaFila($pessoas);
        foreach ($pessoas as &$p) {
            $p['posicao'] = $posicoes[$p['id']] ?? null;
        }
        unset($p);

        return $this->render($request, $response, 'pessoas/lista.twig', [
            'pessoas'      => $pessoas,
            'na_fila'      => count($posicoes),
            'erro'         => $erro,
            'todos_status' => self::TODOS_STATUS,
        ]);
    }

    /**
     * Posição de cada pessoa na fila: ordem de cadastro, contando só quem
     * ainda está esperando (status que NÃO encerram o registro).
     *
     * @param array $pessoas lista já ordenada por criado_em, com status.exclui_registro
     * @return array<int, int> id da pessoa => posição (1, 2, 3...)
     */
    private static function posicoesNaFila(array $pessoas): array
    {
        $posicoes = [];
        $posicao = 0;
        foreach ($pessoas as $p) {
            if (($p['status']['exclui_registro'] ?? false) !== true) {
                $posicoes[$p['id']] = ++$posicao;
            }
        }
        return $posicoes;
    }

    // ─── Cadastro e edição ───────────────────────────────────────────────────

    public function create(Request $request, Response $response): Response
    {
        return $this->renderFormulario($request, $response);
    }

    public function store(Request $request, Response $response): Response
    {
        return $this->salvar($request, $response, null);
    }

    public function edit(Request $request, Response $response, array $args): Response
    {
        $id = (int) $args['id'];

        $dados = $this->supabase->all([
            'pessoa'     => $this->supabase->from('pessoas')->select('id, nome, data_nascimento, bairro_id, periodo_id, cad_unico')->eq('id', $id),
            'contatos'   => $this->supabase->from('contatos')->select('numero, whatsapp, nome_contato, parentesco')->eq('pessoa_id', $id)->order('id'),
            'atividades' => $this->supabase->from('pessoa_atividade')->select('atividade_id')->eq('pessoa_id', $id),
        ]);

        if (count($dados['pessoa']) !== 1) {
            return $this->render($request, $response, 'erro/nao_encontrado.twig', [], 404);
        }
        $p = $dados['pessoa'][0];

        return $this->renderFormulario($request, $response, [
            'pessoa_id' => $id,
            'old'       => [
                'nome'            => $p['nome'],
                'data_nascimento' => $p['data_nascimento'],
                'bairro_id'       => $p['bairro_id'],
                'novo_bairro'     => '',
                'periodo_id'      => $p['periodo_id'] ?? '',
                'cad_unico'       => (bool) $p['cad_unico'],
                'atividades'      => array_map('intval', array_column($dados['atividades'], 'atividade_id')),
                'contatos'        => array_map(fn ($c) => [
                    'numero'       => $c['numero'],
                    'whatsapp'     => (bool) $c['whatsapp'],
                    'nome_contato' => $c['nome_contato'] ?? '',
                    'parentesco'   => $c['parentesco'] ?? '',
                ], $dados['contatos']) ?: [self::CONTATO_VAZIO],
            ],
        ]);
    }

    public function update(Request $request, Response $response, array $args): Response
    {
        return $this->salvar($request, $response, (int) $args['id']);
    }

    /** Lê os campos do formulário de pessoa (cadastro e edição usam o mesmo). */
    private static function lerFormulario(array $dados): array
    {
        return [
            'nome'            => self::texto($dados, 'nome'),
            'data_nascimento' => self::texto($dados, 'data_nascimento'),
            'bairro_id'       => (int) ($dados['bairro_id'] ?? 0) ?: null,
            'novo_bairro'     => self::texto($dados, 'novo_bairro'),
            'periodo_id'      => (int) ($dados['periodo_id'] ?? 0) ?: '',
            'cad_unico'       => !empty($dados['cad_unico']),
            'atividades'      => self::ids($dados['atividades'] ?? []),
            'contatos'        => array_values(array_map(fn ($c) => [
                'numero'       => trim((string) ($c['numero'] ?? '')),
                'whatsapp'     => !empty($c['whatsapp']),
                'nome_contato' => trim((string) ($c['nome_contato'] ?? '')),
                'parentesco'   => trim((string) ($c['parentesco'] ?? '')),
            ], (array) ($dados['contatos'] ?? []))),
        ];
    }

    /** Mesmas regras do Cadastro.jsx. Retorna a mensagem de erro ou null. */
    private static function validar(array $f): ?string
    {
        return match (true) {
            $f['nome'] === ''                                                  => 'O nome é obrigatório.',
            $f['data_nascimento'] === ''                                       => 'A data de nascimento é obrigatória.',
            $f['data_nascimento'] > date('Y-m-d')                              => 'A data de nascimento não pode estar no futuro.',
            !$f['bairro_id'] && $f['novo_bairro'] === ''                       => 'Selecione ou informe um bairro.',
            !$f['contatos']                                                    => 'Informe pelo menos um telefone.',
            (bool) array_filter($f['contatos'], fn ($c) => $c['numero'] === '') => 'Preencha todos os números de telefone.',
            default                                                            => null,
        };
    }

    /** Cria ($id = null) ou atualiza uma pessoa com telefones e atividades. */
    private function salvar(Request $request, Response $response, ?int $id): Response
    {
        $f = self::lerFormulario($this->input($request));
        $erro = self::validar($f);

        if ($erro === null) {
            try {
                $bairroId = $this->resolverBairro($f);
                $campos = [
                    'nome'            => $f['nome'],
                    'data_nascimento' => $f['data_nascimento'],
                    'bairro_id'       => $bairroId,
                    'periodo_id'      => $f['periodo_id'] ?: null,
                    'cad_unico'       => $f['cad_unico'],
                ];

                if ($id) {
                    // Edição (o status não muda aqui; ele tem tela própria na ficha)
                    if (!$this->supabase->from('pessoas')->eq('id', $id)->update($campos)) {
                        return $this->render($request, $response, 'erro/nao_encontrado.twig', [], 404);
                    }
                    $pessoaId = $id;
                } else {
                    // Cadastro (o status inicial "Aguardando" e o histórico vêm do banco)
                    $pessoaId = $this->supabase->from('pessoas')->select('id')->insert($campos)[0]['id'];
                }

                $this->substituirContatos($pessoaId, $f['contatos'], (bool) $id);
                $this->substituirAtividades($pessoaId, $f['atividades']);

                if ($id) {
                    Flash::sucesso('Dados atualizados.');
                    return $this->redirect($response, "/pessoas/$id");
                }
                Flash::sucesso("{$f['nome']} foi adicionado(a) à lista de espera.");
                return $this->redirect($response, '/');
            } catch (SupabaseException $e) {
                $erro = $e->pgCode === '23505' && $f['novo_bairro'] !== ''
                    ? "Já existe um bairro chamado \"{$f['novo_bairro']}\". Selecione-o na lista."
                    : $e->getMessage();
            }
        }

        // Volta para o formulário mantendo o que foi digitado
        return $this->renderFormulario($request, $response, [
            'pessoa_id' => $id,
            'erro'      => $erro,
            'old'       => $f + ['contatos' => [self::CONTATO_VAZIO]],
        ], 422);
    }

    /**
     * Bairro escolhido na lista, ou cria o novo. Se já existir com outra
     * grafia (ex.: "centro" e "Centro"), reaproveita o existente.
     */
    private function resolverBairro(array $f): int
    {
        if ($f['novo_bairro'] === '') {
            return (int) $f['bairro_id'];
        }

        $existente = self::buscarPorNome(
            $this->supabase->from('bairros')->select('id, nome')->get(),
            'nome',
            $f['novo_bairro']
        );

        return (int) ($existente['id'] ?? $this->supabase->from('bairros')
            ->select('id')
            ->insert(['nome' => $f['novo_bairro']])[0]['id']);
    }

    /**
     * Grava os telefones. Na edição, insere os novos ANTES de apagar os
     * antigos, para não perder os telefones se a gravação falhar no meio.
     */
    private function substituirContatos(int $pessoaId, array $contatos, bool $edicao): void
    {
        $antigos = $edicao
            ? array_column($this->supabase->from('contatos')->select('id')->eq('pessoa_id', $pessoaId)->get(), 'id')
            : [];

        $this->supabase->from('contatos')->select('id')->insert(array_map(fn ($c) => [
            'pessoa_id'    => $pessoaId,
            'numero'       => $c['numero'],
            'whatsapp'     => $c['whatsapp'],
            'nome_contato' => $c['nome_contato'] ?: null,
            'parentesco'   => $c['parentesco'] ?: null,
        ], $contatos));

        if ($antigos) {
            $this->supabase->from('contatos')->eq('pessoa_id', $pessoaId)->in('id', $antigos)->delete();
        }
    }

    /** Deixa a pessoa exatamente com as atividades informadas (só adiciona/remove a diferença). */
    private function substituirAtividades(int $pessoaId, array $ids): void
    {
        $atuais = array_map('intval', array_column(
            $this->supabase->from('pessoa_atividade')->select('atividade_id')->eq('pessoa_id', $pessoaId)->get(),
            'atividade_id'
        ));

        $remover   = array_values(array_diff($atuais, $ids));
        $adicionar = array_values(array_diff($ids, $atuais));

        if ($remover) {
            $this->supabase->from('pessoa_atividade')->eq('pessoa_id', $pessoaId)->in('atividade_id', $remover)->delete();
        }
        if ($adicionar) {
            $this->supabase->from('pessoa_atividade')->select('pessoa_id')->insert(array_map(
                fn (int $aid) => ['pessoa_id' => $pessoaId, 'atividade_id' => $aid],
                $adicionar
            ));
        }
    }

    private function renderFormulario(Request $request, Response $response, array $extra = [], int $status = 200): Response
    {
        try {
            $lookups = $this->supabase->all([
                'bairros'    => $this->supabase->from('bairros')->select('id, nome')->order('nome'),
                'periodos'   => $this->supabase->from('periodos')->select('id, descricao')->order('id'),
                'atividades' => $this->supabase->from('atividades')->select('id, descricao')->order('descricao'),
            ]);
        } catch (SupabaseException $e) {
            $lookups = ['bairros' => [], 'periodos' => [], 'atividades' => []];
            $extra['erro'] ??= 'Erro ao carregar bairros, períodos e atividades: ' . $e->getMessage();
        }

        // Erros do formulário aparecem como aviso no canto da tela
        if (!empty($extra['erro'])) {
            $extra['avisos'] = [...Flash::consumir(), ['tipo' => 'erro', 'mensagem' => $extra['erro']]];
        }

        return $this->render($request, $response, 'pessoas/cadastro.twig', $lookups + $extra + [
            'pessoa_id' => null,
            'old'       => ['contatos' => [self::CONTATO_VAZIO], 'atividades' => []],
        ], $status);
    }

    // ─── Ficha ───────────────────────────────────────────────────────────────

    public function show(Request $request, Response $response, array $args): Response
    {
        $id = (int) $args['id'];

        // Todos os dados da ficha, buscados em paralelo (uma única "ida" ao Supabase)
        $dados = $this->supabase->all([
            'pessoa'           => $this->supabase->from('pessoas')
                ->select('*, bairros(nome), periodos(descricao), status(id, descricao, exclui_registro)')
                ->eq('id', $id),
            'contatos'         => $this->supabase->from('contatos')->select('*')->eq('pessoa_id', $id)->order('id'),
            'atividades'       => $this->supabase->from('pessoa_atividade')->select('atividade_id, atividades(id, descricao)')->eq('pessoa_id', $id),
            'todas_atividades' => $this->supabase->from('atividades')->select('id, descricao')->order('descricao'),
            'historico'        => $this->supabase->from('historico_status')->select('*, status(descricao)')->eq('pessoa_id', $id)->order('data_hora', false),
            'agendamentos'     => $this->supabase->from('agendamentos')->select('*')->eq('pessoa_id', $id)->order('criado_em', false),
            'todos_status'     => $this->supabase->from('status')->select('id, descricao, exclui_registro')->order('ordem'),
            'fila'             => $this->supabase->from('pessoas')->select('id, status(exclui_registro)')->order('criado_em')->order('id'),
        ]);

        if (count($dados['pessoa']) !== 1) {
            return $this->render($request, $response, 'erro/nao_encontrado.twig', [], 404);
        }
        $dados['pessoa'] = $dados['pessoa'][0];

        $dados['atividades'] = array_values(array_filter(array_column($dados['atividades'], 'atividades')));
        usort($dados['atividades'], fn ($a, $b) => strcoll($a['descricao'], $b['descricao']));
        $dados['atividades_ids'] = array_column($dados['atividades'], 'id');

        $posicoes = self::posicoesNaFila($dados['fila']);
        $dados['posicao'] = $posicoes[$id] ?? null;
        $dados['na_fila'] = count($posicoes);
        unset($dados['fila']);

        return $this->render($request, $response, 'pessoas/ficha.twig', $dados);
    }

    /** Substitui as atividades de interesse da pessoa (edição rápida na ficha). */
    public function updateAtividades(Request $request, Response $response, array $args): Response
    {
        $id = (int) $args['id'];

        try {
            $this->substituirAtividades($id, self::ids($this->input($request)['atividades'] ?? []));
            Flash::sucesso('Atividades de interesse atualizadas.');
        } catch (SupabaseException $e) {
            Flash::erro('Erro ao salvar atividades: ' . $e->getMessage());
        }

        return $this->redirect($response, "/pessoas/$id");
    }

    /** Muda o status manualmente (o histórico é gravado pela trigger do banco). */
    public function updateStatus(Request $request, Response $response, array $args): Response
    {
        $id       = (int) $args['id'];
        $statusId = (int) ($this->input($request)['status_id'] ?? 0);

        if ($statusId > 0) {
            try {
                $this->supabase->from('pessoas')->eq('id', $id)->update(['status_id' => $statusId]);
                Flash::sucesso('Status atualizado.');
            } catch (SupabaseException $e) {
                Flash::erro('Erro ao alterar status: ' . $e->getMessage());
            }
        }

        return $this->redirect($response, "/pessoas/$id");
    }

    /** Exclusão definitiva — só permitida quando o status atual tem exclui_registro = true. */
    public function destroy(Request $request, Response $response, array $args): Response
    {
        $id = (int) $args['id'];

        try {
            $pessoa = $this->supabase->from('pessoas')
                ->select('nome, status(exclui_registro)')
                ->eq('id', $id)
                ->single();

            if (($pessoa['status']['exclui_registro'] ?? false) !== true) {
                Flash::erro('O status atual desta pessoa não permite a exclusão do registro.');
                return $this->redirect($response, "/pessoas/$id");
            }

            $this->supabase->from('pessoas')->eq('id', $id)->delete();
            Flash::sucesso("O registro de {$pessoa['nome']} foi excluído.");
            return $this->redirect($response, '/');
        } catch (SupabaseException $e) {
            Flash::erro('Erro ao excluir: ' . $e->getMessage());
            return $this->redirect($response, "/pessoas/$id");
        }
    }
}
