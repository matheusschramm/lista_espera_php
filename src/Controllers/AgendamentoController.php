<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Supabase\SupabaseException;
use App\Support\Datas;
use App\Support\Flash;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/**
 * Registrar contato / agendamento de uma pessoa (Agendamento.jsx).
 * A trigger do banco atualiza o status da pessoa conforme o resultado.
 */
final class AgendamentoController extends Controller
{
    public const RESULTADOS = [
        ['value' => 'em_contato', 'label' => 'Em contato',            'desc' => 'Conseguimos falar, mas ainda sem data marcada.'],
        ['value' => 'agendado',   'label' => 'Agendado',              'desc' => 'Atendimento marcado com data e hora definidas.'],
        ['value' => 'faltou',     'label' => 'Pessoa não compareceu', 'desc' => 'Tinha agendamento mas não apareceu.'],
        ['value' => 'cancelado',  'label' => 'Cancelamento',          'desc' => 'Agendamento cancelado.'],
    ];

    public function form(Request $request, Response $response, array $args): Response
    {
        $dados = $this->carregar((int) $args['id']);
        if (!$dados) {
            return $this->render($request, $response, 'erro/nao_encontrado.twig', [], 404);
        }

        $ativo = $dados['agendamento_ativo'];

        return $this->render($request, $response, 'pessoas/agendar.twig', $dados + [
            'old' => [
                'resultado'  => $ativo['resultado'] ?? 'em_contato',
                'observacao' => $ativo['observacao'] ?? '',
                'dia_hora'   => Datas::paraInputDateTime($ativo['dia_hora'] ?? null),
            ],
        ]);
    }

    public function save(Request $request, Response $response, array $args): Response
    {
        $id    = (int) $args['id'];
        $input = $this->input($request);

        $resultado  = (string) ($input['resultado'] ?? '');
        $observacao = self::texto($input, 'observacao');
        $diaHora    = self::texto($input, 'dia_hora');

        $erro = match (true) {
            !in_array($resultado, array_column(self::RESULTADOS, 'value'), true) => 'Selecione o que aconteceu.',
            $resultado === 'agendado' && $diaHora === ''                         => 'Informe a data e hora do agendamento.',
            $diaHora !== '' && Datas::localParaUtc($diaHora) === null            => 'Data e hora inválidas.',
            default                                                              => null,
        };

        $dados = $this->carregar($id);
        if (!$dados) {
            return $this->render($request, $response, 'erro/nao_encontrado.twig', [], 404);
        }

        if ($erro === null) {
            $registro = [
                'resultado'  => $resultado,
                'observacao' => $observacao ?: null,
                'dia_hora'   => $diaHora !== '' ? Datas::localParaUtc($diaHora) : null,
            ];

            try {
                if ($dados['agendamento_ativo']) {
                    // Atualiza o registro em aberto
                    $this->supabase->from('agendamentos')
                        ->eq('id', $dados['agendamento_ativo']['id'])
                        ->update($registro);
                } else {
                    // Cria um novo registro de contato/agendamento
                    $this->supabase->from('agendamentos')
                        ->select('id')
                        ->insert($registro + ['pessoa_id' => $id]);
                }

                Flash::sucesso('Registro salvo.');
                return $this->redirect($response, "/pessoas/$id");
            } catch (SupabaseException $e) {
                $erro = $e->getMessage();
            }
        }

        return $this->render($request, $response, 'pessoas/agendar.twig', $dados + [
            'erro' => $erro,
            'old'  => ['resultado' => $resultado, 'observacao' => $observacao, 'dia_hora' => $diaHora],
        ], 422);
    }

    /** Pessoa, telefones e o agendamento em aberto (em_contato/agendado), se houver. */
    private function carregar(int $id): ?array
    {
        try {
            $pessoa = $this->supabase->from('pessoas')
                ->select('id, nome, status:status_id(id, descricao)')
                ->eq('id', $id)
                ->single();
        } catch (SupabaseException) {
            return null;
        }

        [$contatos, $ativos] = $this->supabase->all([
            $this->supabase->from('contatos')->select('*')->eq('pessoa_id', $id)->order('id'),
            $this->supabase->from('agendamentos')
                ->select('*')
                ->eq('pessoa_id', $id)
                ->in('resultado', ['em_contato', 'agendado'])
                ->order('criado_em', false)
                ->limit(1),
        ]);

        return [
            'pessoa'            => $pessoa,
            'contatos'          => $contatos,
            'agendamento_ativo' => $ativos[0] ?? null,
            'resultados'        => self::RESULTADOS,
        ];
    }
}
