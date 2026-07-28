<?php

namespace App\Support;

/**
 * Resolver de la hoja para las vistas publicas.
 *
 * Gemelo PHP de resources/js/builder/page.js. El estado de hoja vivia en
 * builder_state sin que nadie lo leyera: la encuesta publicada dibujaba una
 * A4 fija aunque el usuario hubiera elegido A3 u horizontal.
 *
 * Cualquier cambio aca debe replicarse en resources/js/builder/page.js.
 */
class PageStyles
{
    /** 96 dpi: A4 (210x297mm) da 794x1123 px, el tamano que estaba fijo. */
    private const PX_POR_MM = 96 / 25.4;

    private const PRESETS_MM = [
        'a4' => ['w' => 210, 'h' => 297],
        'a3' => ['w' => 297, 'h' => 420],
        'letter' => ['w' => 216, 'h' => 279],
        'legal' => ['w' => 216, 'h' => 356],
    ];

    public static function mmToPx($mm): int
    {
        return (int) round(((float) $mm) * self::PX_POR_MM);
    }

    /**
     * @return array{wMm: float, hMm: float, w: int, h: int}
     */
    public static function size(?array $page): array
    {
        $page = $page ?? [];
        $presetKey = $page['preset'] ?? 'a4';
        $preset = self::PRESETS_MM[$presetKey] ?? self::PRESETS_MM['a4'];

        if ($presetKey === 'custom') {
            $wMm = (float) ($page['w'] ?? $preset['w']);
            $hMm = (float) ($page['h'] ?? $preset['h']);
        } else {
            $wMm = (float) $preset['w'];
            $hMm = (float) $preset['h'];
        }

        if (($page['ori'] ?? 'portrait') === 'landscape') {
            [$wMm, $hMm] = [$hMm, $wMm];
        }

        return ['wMm' => $wMm, 'hMm' => $hMm, 'w' => self::mmToPx($wMm), 'h' => self::mmToPx($hMm)];
    }

    public static function background(?array $page): string
    {
        $bg = ($page ?? [])['bg'] ?? [];
        $c1 = $bg['c1'] ?? ($bg['color'] ?? '#ffffff');

        if (($bg['type'] ?? 'solid') === 'gradient' && ! empty($bg['c2'])) {
            return 'linear-gradient('.($bg['dir'] ?? '135deg').", {$c1}, {$bg['c2']})";
        }

        return (string) $c1;
    }
}
