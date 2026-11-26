<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Supabase\SupabaseException;
use App\Support\Flash;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/** Cadastro dos tipos de atividade (Atividades.jsx). */
final class AtividadeController extends Controller
{
    private const MSG_DUPLICADA = 'Já existe uma atividade cadastrada com este nome.';

    public function index(Request $request, Response $response): Response
    {
        return $this->renderLista($request, $response);
    }

    private function renderLista(Request $request, Response $response, array $extra = [], int $status = 200): Response
    {
        $erro = false;
        try {
            $atividades = $this->supabase->from('atividades')->select('*')->order('descricao')->get();
        } catch (SupabaseException) {
            $atividades = [];
            $erro = true;
        }

        return $this->render($request, $response, 'atividades/index.twig', $extra + [
            'atividades' => $atividades,
            'erro'       => $erro,
        ], $status);
    }

    public function store(Request $request, Response $response): Response
    {
        return $this->salvar($request, $response, null);
    }

    public function update(Request $request, Response $response, array $args): Response
    {
        return $this->salvar($request, $response, (int) $args['id']);
    }

    private function salvar(Request $request, Response $response, ?int $id): Response
    {
        $descricao = self::texto($this->input($request), 'descricao');
        $erro = null;

        if ($descricao === '') {
            $erro = 'O nome da atividade é obrigatório.';
        } else {
            try {
                // O banco só barra nomes idênticos; aqui "yoga" e "Yoga" também contam como repetidos
                $repetida = self::buscarPorNome(
                    $this->supabase->from('atividades')->select('id, descricao')->get(),
                    'descricao',
                    $descricao
                );
                if ($repetida && (int) $repetida['id'] !== $id) {
                    throw new SupabaseException(self::MSG_DUPLICADA, '23505');
                }

                if ($id) {
                    $this->supabase->from('atividades')->eq('id', $id)->update(['descricao' => $descricao]);
                    Flash::sucesso('Atividade atualizada.');
                } else {
                    $this->supabase->from('atividades')->select('id')->insert(['descricao' => $descricao]);
                    Flash::sucesso('Atividade cadastrada.');
                }
                return $this->redirect($response, '/atividades');
            } catch (SupabaseException $e) {
                $erro = $e->pgCode === '23505' ? self::MSG_DUPLICADA : $e->getMessage();
            }
        }

        // Reabre o modal com o erro e o texto digitado
        return $this->renderLista($request, $response, [
            'modal' => ['id' => $id, 'descricao' => $descricao, 'erro' => $erro],
        ], 422);
    }

    public function destroy(Request $request, Response $response, array $args): Response
    {
        $id = (int) $args['id'];

        try {
            $atividade = $this->supabase->from('atividades')->select('descricao')->eq('id', $id)->single();
            $this->supabase->from('atividades')->eq('id', $id)->delete();
            Flash::sucesso("Atividade \"{$atividade['descricao']}\" excluída.");
        } catch (SupabaseException $e) {
            // 23503 = chave estrangeira: há pessoas vinculadas a esta atividade
            Flash::erro($e->pgCode === '23503'
                ? sprintf('Não é possível excluir "%s" porque ela está vinculada a cadastros existentes de pessoas.', $atividade['descricao'] ?? 'esta atividade')
                : 'Erro ao excluir atividade: ' . $e->getMessage());
        }

        return $this->redirect($response, '/atividades');
    }
}
