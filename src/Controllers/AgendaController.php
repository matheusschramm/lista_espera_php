<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Supabase\SupabaseException;
use App\Support\Datas;
use DateTimeImmutable;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/** Agenda de atendimentos marcados, agrupados por dia (Agenda.jsx). */
final class AgendaController extends Controller
{
    public function index(Request $request, Response $response): Response
    {
        $erro = false;
        try {
            $agendamentos = $this->supabase->from('agendamentos')
                ->select('*, pessoas(id, nome, bairros(nome))')
                ->eq('resultado', 'agendado')
                ->not('dia_hora', 'is', null)
                ->order('dia_hora')
                ->get();
        } catch (SupabaseException) {
            $agendamentos = [];
            $erro = true;
        }

        // Agrupa por dia (no fuso local)
        $grupos = [];
        foreach ($agendamentos as $a) {
            $dia = Datas::parse($a['dia_hora'])->format('Y-m-d');
            $grupos[$dia][] = $a;
        }
        ksort($grupos);

        $hoje = (new DateTimeImmutable('today', Datas::tz()))->format('Y-m-d');
        $futuros = $passados = [];
        foreach ($grupos as $dia => $itens) {
            $grupo = [
                'dia'     => $dia,
                'titulo'  => Datas::extenso(new DateTimeImmutable($dia, Datas::tz())),
                'hoje'    => $dia === $hoje,
                'itens'   => $itens,
            ];
            if ($dia >= $hoje) {
                $futuros[] = $grupo;
            } else {
                $passados[] = $grupo;
            }
        }

        return $this->render($request, $response, 'agenda/index.twig', [
            'total'          => count($agendamentos),
            'grupos_futuros' => $futuros,
            'grupos_passados'=> $passados,
            'total_passados' => array_sum(array_map(fn ($g) => count($g['itens']), $passados)),
            'erro'           => $erro,
        ]);
    }
}
