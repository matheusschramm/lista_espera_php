<?php

declare(strict_types=1);

namespace App\Support;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Conversões de data/hora.
 *
 * O banco grava os horários em UTC (o now() do Supabase roda em UTC), e
 * as telas mostram tudo no fuso local (APP_TIMEZONE, padrão America/Sao_Paulo).
 */
final class Datas
{
    private const DIAS = ['domingo', 'segunda-feira', 'terça-feira', 'quarta-feira', 'quinta-feira', 'sexta-feira', 'sábado'];
    private const MESES = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];

    public static function tz(): DateTimeZone
    {
        return new DateTimeZone(date_default_timezone_get());
    }

    /**
     * Converte um valor vindo do banco para o fuso local.
     * - "2026-11-25"               → data pura (sem conversão de fuso)
     * - "2026-11-25T17:30:00"      → sem fuso: tratado como UTC
     * - "2026-11-25T17:30:00+00:00" → respeita o fuso informado
     */
    public static function parse(?string $valor): ?DateTimeImmutable
    {
        if ($valor === null || $valor === '') {
            return null;
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor)) {
            return new DateTimeImmutable($valor, self::tz());
        }

        $temFuso = (bool) preg_match('/(Z|[+-]\d{2}(:?\d{2})?)$/i', $valor);
        $data = new DateTimeImmutable($valor, $temFuso ? null : new DateTimeZone('UTC'));

        return $data->setTimezone(self::tz());
    }

    public static function idade(?string $nascimento): ?int
    {
        $data = self::parse($nascimento);
        return $data ? $data->diff(new DateTimeImmutable('today', self::tz()))->y : null;
    }

    /** Valor do <input type="datetime-local"> (horário local) → ISO em UTC para o banco. */
    public static function localParaUtc(string $valor): ?string
    {
        $data = DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $valor, self::tz());
        return $data ? $data->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z') : null;
    }

    /** Valor do banco → formato do <input type="datetime-local">. */
    public static function paraInputDateTime(?string $valor): string
    {
        return self::parse($valor)?->format('Y-m-d\TH:i') ?? '';
    }

    /** Ex.: "Terça-feira, 25 de novembro de 2026" */
    public static function extenso(DateTimeImmutable $data): string
    {
        $dia = self::DIAS[(int) $data->format('w')];

        return sprintf(
            '%s, %02d de %s de %s',
            mb_strtoupper(mb_substr($dia, 0, 1)) . mb_substr($dia, 1),
            (int) $data->format('j'),
            self::MESES[(int) $data->format('n') - 1],
            $data->format('Y'),
        );
    }
}
