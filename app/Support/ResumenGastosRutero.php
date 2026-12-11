<?php

namespace App\Support;

final class ResumenGastosRutero
{
    public static function calcular(
        int $gastosEstimados,
        int|float|string|null $viaticos
    ): array {
        $centavosViaticos = (int) round((float) ($viaticos ?? 0) * 100);

        return [
            'gastos_estimados' => $gastosEstimados,
            'viaticos_asignados' => $centavosViaticos / 100,
            'total_mes' => ($gastosEstimados * 100 + $centavosViaticos) / 100,
        ];
    }
}