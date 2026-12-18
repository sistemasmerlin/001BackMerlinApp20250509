<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">

    <title>Lista {{ $lista }} · {{ $marca }}</title>

    <style>
        @page {
            margin: 28px 28px 38px;
        }

        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 9px;
            color: #27272a;
        }

        .encabezado {
            margin-bottom: 18px;
            padding-bottom: 12px;
            border-bottom: 3px solid #e30613;
        }

        .titulo {
            margin: 0 0 6px;
            font-size: 22px;
            color: #e30613;
        }

        .informacion {
            margin: 3px 0;
            color: #52525b;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }

        thead {
            display: table-header-group;
        }

        th {
            padding: 9px 7px;
            background: #e30613;
            color: white;
            text-align: left;
            font-size: 9px;
        }

        td {
            padding: 8px 7px;
            border-bottom: 1px solid #e4e4e7;
            vertical-align: middle;
            overflow-wrap: break-word;
        }

        tr {
            page-break-inside: avoid;
        }

        .imagen {
            width: 78px;
            text-align: center;
        }

        .imagen img {
            width: 70px;
            height: 70px;
        }

        .referencia {
            width: 90px;
        }

        .precio {
            width: 100px;
            text-align: right;
            white-space: nowrap;
        }

        .sin-imagen {
            color: #a1a1aa;
            font-size: 8px;
        }

        footer {
            position: fixed;
            bottom: -24px;
            left: 0;
            right: 0;
            color: #71717a;
            font-size: 8px;
            text-align: center;
        }
    </style>
</head>

<body>
    <div class="encabezado">
        <h1 class="titulo">{{ $marca }}</h1>

        <p class="informacion">
            LISTA DE PRECIOS {{ $lista }}
        </p>

        <p class="informacion">
            Generada: {{ $fecha }}
            · Moneda: COP · IVA incluido
        </p>
    </div>

    <table>
        <thead>
            <tr>
                <th class="imagen">Imagen</th>
                <th class="referencia">Referencia</th>
                <th>Descripción</th>
                <th class="precio">
                    Precio LP {{ $lista }}<br>
                    IVA incluido
                </th>
            </tr>
        </thead>

        <tbody>
            @foreach ($productos as $producto)
                <tr>
                    <td class="imagen">
                        @if ($producto['imagen'])
                            <img
                                src="{{ $producto['imagen'] }}"
                                alt=""
                            >
                        @else
                            <span class="sin-imagen">
                                Sin imagen
                            </span>
                        @endif
                    </td>

                    <td class="referencia">
                        {{ $producto['referencia'] }}
                    </td>

                    <td>{{ $producto['descripcion'] }}</td>

                    <td class="precio">
                        <strong>
                            $ {{ number_format(
                                $producto['precio'],
                                0,
                                ',',
                                '.'
                            ) }}
                        </strong>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <footer>
        Lista {{ $lista }} · {{ $marca }} · Precios con IVA incluido
    </footer>
</body>
</html>