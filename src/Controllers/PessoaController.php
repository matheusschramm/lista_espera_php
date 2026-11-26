<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Supabase\SupabaseException;
use App\Support\Flash;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/**
 * Lista principal, cadastro e ficha da pessoa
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

    // ─── Lista principal ─────────────────────────────────────────────────────

    public function index(Request $request, Response $response): Response
    {
        $erro = false;
        try {
            $pessoas = $this->supabase->from('pessoas')
                ->select('id, nome, data_nascimento, cad_unico, criado_em, bairros(nome), periodos(descricao), status(descricao, ordem)')
                ->order('criado_em')
                ->get();
        } catch (SupabaseException) {
            $pessoas = [];
            $erro = true;
        }

        return $this->render($request, $response, 'pessoas/lista.twig', [
            'pessoas'      => $pessoas,
            'erro'         => $erro,
            'todos_status' => self::TODOS_STATUS,
        ]);
    }

    // ─── Cadastro ────────────────────────────────────────────────────────────

    public function create(Request $request, Response $response): Response
    {
        return $this->renderCadastro($request, $response);
    }

    public function store(Request $request, Response $response): Response
    {
        $dados = $this->input($request);

        $nome          = self::texto($dados, 'nome');
        $nascimento    = self::texto($dados, 'data_nascimento');
        $bairroId      = (int) ($dados['bairro_id'] ?? 0);
        $novoBairro    = self::texto($dados, 'novo_bairro');
        $periodoId     = (int) ($dados['periodo_id'] ?? 0);
        $cadUnico      = !empty($dados['cad_unico']);
        $atividadesIds = self::ids($dados['atividades'] ?? []);
        $contatos      = array_values(array_map(fn ($c) => [
            'numero'       => trim((string) ($c['numero'] ?? '')),
            'whatsapp'     => !empty($c['whatsapp']),
            'nome_contato' => trim((string) ($c['nome_contato'] ?? '')),
            'parentesco'   => trim((string) ($c['parentesco'] ?? '')),
        ], (array) ($dados['contatos'] ?? [])));

        // Validação (mesmas regras do Cadastro.jsx)
        $erro = match (true) {
            $nome === ''                             => 'O nome é obrigatório.',
            $nascimento === ''                       => 'A data de nascimento é obrigatória.',
            !$bairroId && $novoBairro === ''         => 'Selecione ou informe um bairro.',
            !$contatos                               => 'Informe pelo menos um telefone.',
            (bool) array_filter($contatos, fn ($c) => $c['numero'] === '') => 'Preencha todos os números de telefone.',
            default                                  => null,
        };

        if ($erro === null) {
            try {
                // 1. Cria o bairro, se for um novo (reaproveita se já existir com
                //    outra grafia de maiúsculas/minúsculas, ex.: "centro" e "Centro")
                if ($novoBairro !== '') {
                    $existente = self::buscarPorNome(
                        $this->supabase->from('bairros')->select('id, nome')->get(),
                        'nome',
                        $novoBairro
                    );
                    $bairroId = $existente['id'] ?? $this->supabase->from('bairros')
                        ->select('id')
                        ->insert(['nome' => $novoBairro])[0]['id'];
                }

                // 2. Pessoa (o status inicial "Aguardando" e o histórico vêm do banco)
                $pessoaId = $this->supabase->from('pessoas')
                    ->select('id')
                    ->insert([
                        'nome'            => $nome,
                        'data_nascimento' => $nascimento,
                        'bairro_id'       => $bairroId,
                        'periodo_id'      => $periodoId ?: null,
                        'cad_unico'       => $cadUnico,
                    ])[0]['id'];

                // 3. Telefones
                $this->supabase->from('contatos')->select('id')->insert(array_map(fn ($c) => [
                    'pessoa_id'    => $pessoaId,
                    'numero'       => $c['numero'],
                    'whatsapp'     => $c['whatsapp'],
                    'nome_contato' => $c['nome_contato'] ?: null,
                    'parentesco'   => $c['parentesco'] ?: null,
                ], $contatos));

                // 4. Atividades de interesse
                if ($atividadesIds) {
                    $this->supabase->from('pessoa_atividade')->select('pessoa_id')->insert(array_map(
                        fn (int $aid) => ['pessoa_id' => $pessoaId, 'atividade_id' => $aid],
                        $atividadesIds
                    ));
                }

                Flash::sucesso("$nome foi adicionado(a) à lista de espera.");
                return $this->redirect($response, '/');
            } catch (SupabaseException $e) {
                $erro = $e->pgCode === '23505' && $novoBairro !== ''
                    ? "Já existe um bairro chamado \"$novoBairro\". Selecione-o na lista."
                    : $e->getMessage();
            }
        }

        // Volta para o formulário mantendo o que foi digitado
        return $this->renderCadastro($request, $response, [
            'erro' => $erro,
            'old'  => [
                'nome'            => $nome,
                'data_nascimento' => $nascimento,
                'bairro_id'       => $bairroId ?: null,
                'novo_bairro'     => $novoBairro,
                'periodo_id'      => $periodoId ?: '',
                'cad_unico'       => $cadUnico,
                'atividades'      => $atividadesIds,
                'contatos'        => $contatos,
            ],
        ], 422);
    }

    private function renderCadastro(Request $request, Response $response, array $extra = [], int $status = 200): Response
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

        // Erros do cadastro aparecem como aviso no canto da tela
        if (!empty($extra['erro'])) {
            $extra['avisos'] = [...Flash::consumir(), ['tipo' => 'erro', 'mensagem' => $extra['erro']]];
        }

        return $this->render($request, $response, 'pessoas/cadastro.twig', $lookups + $extra + [
            'old' => [
                'contatos'   => [['numero' => '', 'whatsapp' => false, 'nome_contato' => '', 'parentesco' => '']],
                'atividades' => [],
            ],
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
        ]);

        if (count($dados['pessoa']) !== 1) {
            return $this->render($request, $response, 'erro/nao_encontrado.twig', [], 404);
        }
        $dados['pessoa'] = $dados['pessoa'][0];

        $dados['atividades'] = array_values(array_filter(array_column($dados['atividades'], 'atividades')));
        usort($dados['atividades'], fn ($a, $b) => strcoll($a['descricao'], $b['descricao']));
        $dados['atividades_ids'] = array_column($dados['atividades'], 'id');

        return $this->render($request, $response, 'pessoas/ficha.twig', $dados);
    }

    /** Substitui as atividades de interesse da pessoa. */
    public function updateAtividades(Request $request, Response $response, array $args): Response
    {
        $id  = (int) $args['id'];
        $ids = self::ids($this->input($request)['atividades'] ?? []);

        try {
            $this->supabase->from('pessoa_atividade')->eq('pessoa_id', $id)->delete();
            if ($ids) {
                $this->supabase->from('pessoa_atividade')->select('pessoa_id')->insert(array_map(
                    fn (int $aid) => ['pessoa_id' => $id, 'atividade_id' => $aid],
                    $ids
                ));
            }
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
