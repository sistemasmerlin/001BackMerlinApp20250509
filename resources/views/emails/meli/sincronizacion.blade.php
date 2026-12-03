<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Reporte Mercado Libre</title>
</head>

<body style="background:#f3f4f6;
             font-family:Arial,sans-serif;
             padding:25px;
             color:#1f2937;">

<div style="max-width:680px;
            margin:auto;
            background:#ffffff;
            border-radius:12px;
            overflow:hidden;">

    <div style="background:#ffe600;
                padding:25px;
                text-align:center;">

        <h2 style="margin:0;color:#222;">
            MERCADO LIBRE
        </h2>

        <p style="margin:8px 0 0;">
            Reporte automático de sincronización
        </p>

    </div>

    <div style="padding:25px;">

        <p>Hola, equipo de Sistemas y Ecommerce.</p>

        <p>
            Se presenta el resultado de la actualización
            automática de inventario y precios.
        </p>

        <div style="padding:15px;
                    background:{{ $estado === 'EXITOSA'
                        ? '#dcfce7'
                        : '#fef3c7' }};
                    border-radius:8px;
                    margin:20px 0;">

            <strong>Estado: {{ $estado }}</strong>

            <p style="margin-bottom:0;">
                ID de sincronización: {{ $corrida?->id ?? 'No disponible' }}
            </p>

        </div>

        <table width="100%" cellpadding="8"
               style="border-collapse:collapse;">

            <tr>
                <td>Fecha</td>
                <td align="right">
                    {{ $inicio->format('d/m/Y') }}
                </td>
            </tr>

            <tr>
                <td>Hora de inicio</td>
                <td align="right">
                    {{ $inicio->format('h:i:s A') }}
                </td>
            </tr>

            <tr>
                <td>Hora de finalización</td>
                <td align="right">
                    {{ $fin->format('h:i:s A') }}
                </td>
            </tr>

            <tr>
                <td>Duración</td>
                <td align="right">
                    {{ $duracion }} segundos
                </td>
            </tr>

            <tr>
                <td>Entorno</td>
                <td align="right">
                    {{ $corrida?->entorno ?? 'N/A' }}
                </td>
            </tr>

        </table>

        @if($corrida)

            <h3 style="border-bottom:2px solid #ffe600;
                       padding-bottom:10px;">
                Resumen de inventario
            </h3>

            <table width="100%" cellpadding="10"
                   style="border-collapse:collapse;">

                @foreach([
                    'Productos consultados ERP' =>
                        $corrida->productos_erp,

                    'Referencias sin publicación' =>
                        $corrida->referencias_sin_publicacion,

                    'Referencias excluidas' =>
                        $corrida->referencias_solo_excluidas,

                    'Referencias sin cambios' =>
                        $corrida->referencias_sin_cambio,

                    'Referencias con cambios' =>
                        $corrida->referencias_con_cambio,

                    'Bolsillos actualizados' =>
                        $corrida->bolsillos_escritos,

                    'Bolsillos con error' =>
                        $corrida->bolsillos_con_error,

                    'Publicaciones sin referencia ERP' =>
                        $corrida->publicaciones_sin_referencia_erp,

                ] as $nombre => $valor)

                    <tr style="border-bottom:1px solid #e5e7eb;">

                        <td>{{ $nombre }}</td>

                        <td align="right">
                            <strong>
                                {{ $valor === null
                                    ? 'N/A'
                                    : number_format($valor, 0, ',', '.') }}
                            </strong>
                        </td>

                    </tr>

                @endforeach

            </table>

            <h3 style="border-bottom:2px solid #ffe600;
                       padding-bottom:10px;">
                Actualización de precios
            </h3>

            <table width="100%" cellpadding="10">

                <tr>
                    <td>Precios actualizados</td>
                    <td align="right" style="color:#15803d;">
                        <strong>{{ $preciosEscritos }}</strong>
                    </td>
                </tr>

                <tr>
                    <td>Precios con error</td>
                    <td align="right" style="color:#dc2626;">
                        <strong>{{ $preciosConError }}</strong>
                    </td>
                </tr>

            </table>

            @if($corrida->simulacion)

                <p style="background:#fef3c7;padding:15px;">
                    Esta corrida corresponde a una simulación.
                    No representa necesariamente cambios reales
                    en Mercado Libre.
                </p>

            @endif

        @endif

        @if($error || !$corrida)

            <div style="background:#fee2e2;
                        color:#991b1b;
                        padding:15px;
                        border-radius:8px;
                        margin-top:20px;">

                <strong>Observaciones:</strong>

                <p>
                    {{ $error ?? 'No se encontró una nueva corrida de sincronización.' }}
                </p>

            </div>

        @endif

        <p style="margin-top:30px;color:#6b7280;font-size:13px;">
            Este correo fue generado automáticamente
            por la plataforma Merlin.
        </p>

    </div>

    <div style="background:#111827;
                color:#ffffff;
                padding:15px;
                text-align:center;
                font-size:12px;">

        MERLIN | Integración Mercado Libre

    </div>

</div>

</body>
</html>