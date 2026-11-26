<?php

declare(strict_types=1);

namespace App\Support;

use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;
use Twig\TwigFunction;

/**
 * Funções e filtros disponíveis nos templates Twig.
 */
final class TwigExtension extends AbstractExtension
{
    public function __construct(private readonly string $basePath)
    {
    }

    public function getFunctions(): array
    {
        return [
            // url('/pessoas/1') → "/lista_espera/pessoas/1"
            new TwigFunction('url', fn (string $path = '/') => $this->basePath . $path),
            new TwigFunction('asset', fn (string $path) => $this->basePath . '/assets/' . ltrim($path, '/')),
            // Ícone do Lucide (https://lucide.dev), desenhado pelo app.js
            new TwigFunction('icon', [$this, 'icon'], ['is_safe' => ['html']]),
            new TwigFunction('csrf_field', fn () => sprintf(
                '<input type="hidden" name="_csrf" value="%s">',
                htmlspecialchars(Csrf::token(), ENT_QUOTES)
            ), ['is_safe' => ['html']]),
        ];
    }

    public function getFilters(): array
    {
        return [
            new TwigFilter('idade', [Datas::class, 'idade']),
            new TwigFilter('data_br', fn (?string $v) => Datas::parse($v)?->format('d/m/Y') ?? '—'),
            new TwigFilter('data_hora_br', fn (?string $v) => Datas::parse($v)?->format('d/m/Y, H:i') ?? '—'),
            new TwigFilter('hora', fn (?string $v) => Datas::parse($v)?->format('H:i') ?? '—'),
            new TwigFilter('so_digitos', fn (?string $v) => preg_replace('/\D/', '', (string) $v)),
            // JSON seguro para colocar dentro de <script type="application/json">
            new TwigFilter('json_script', fn (mixed $v) => json_encode(
                $v,
                JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE
            ), ['is_safe' => ['html']]),
        ];
    }

    public function icon(string $name, int $size = 16, string $class = '', float $strokeWidth = 2): string
    {
        return sprintf(
            '<i data-lucide="%s" width="%d" height="%d" stroke-width="%s" class="%s" aria-hidden="true"></i>',
            htmlspecialchars($name, ENT_QUOTES),
            $size,
            $size,
            $strokeWidth,
            htmlspecialchars(trim('shrink-0 ' . $class), ENT_QUOTES),
        );
    }
}
