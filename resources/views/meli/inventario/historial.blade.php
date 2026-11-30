{{-- Historial de actualizaciones en Mercado Libre. Responde "¿qué se cambió en ML, cuándo y
     quién?".

     cambio --- 14/10/2026: se unió con "Sincronizaciones por fecha". Una fila por referencia
     y por actualización: corridas, manuales o programadas, y pruebas de
     meli:probar-escritura, que también escribieron en Mercado Libre. Sin fechas al entrar:
     todo, lo más reciente primero. La referencia actualizada más recientemente va primero y
     sus filas quedan juntas; con dos corridas en un día la hora es lo que las distingue.

     cambio --- 14/10/2026 (reorganización): vuelve la búsqueda por referencia, se suman
     atajos de fecha y filtros por origen y resultado. "Había → quedó" se separa en unidades
     y precio, porque una escritura puede ser de una, de la otra o de las dos. La columna
     Publicaciones pasó a la ficha de la referencia, que se abre desde la referencia.

     Vista de reporte: tono neutro, sin chips de color, datos técnicos en mono. Las
     escrituras fallidas van en la misma tabla, en texto neutro. --}}
@extends('layouts.panel')

@section('title', 'Historial de actualizaciones')

@section('contenido')
    @php
        $hoy = now(config('app.zona_visual'));
        $otros = array_filter(['referencia' => $busqueda, 'corrida' => $corrida, 'origen' => $origen, 'resultado' => $resultado]);
        // Atajos de fecha: enlaces que fijan desde/hasta y conservan los demás filtros.
        $atajos = [
            'Hoy' => ['desde' => $hoy->format('Y-m-d'), 'hasta' => $hoy->format('Y-m-d')],
            '7 días' => ['desde' => $hoy->copy()->subDays(6)->format('Y-m-d'), 'hasta' => null],
            'Este mes' => ['desde' => $hoy->copy()->startOfMonth()->format('Y-m-d'), 'hasta' => null],
            'Todo' => ['desde' => null, 'hasta' => null],
        ];
        $fmt = fn (?string $f) => $f ? \Illuminate\Support\Carbon::createFromFormat('Y-m-d', $f)->format('d/m/Y') : null;
        $rangoTexto = match (true) {
            $desde !== null && $hasta !== null && $desde === $hasta => 'del '.$fmt($desde),
            $desde !== null && $hasta !== null => 'del '.$fmt($desde).' al '.$fmt($hasta),
            $desde !== null => 'desde el '.$fmt($desde),
            $hasta !== null => 'hasta el '.$fmt($hasta),
            default => $corrida !== null ? '' : 'en todo el historial',
        };
        if ($corrida !== null) {
            $rangoTexto = trim('de la corrida #'.$corrida.' '.$rangoTexto);
        }
    @endphp

    <div class="aa-head-row">
        <div>
            <div class="aa-eyebrow">REPORTES / HISTORIAL</div>
            <h1 class="aa-h1">Historial de actualizaciones.</h1>
            <p class="aa-lead">
                Todo lo que se ha actualizado en Mercado Libre: cuándo, qué cambió y desde dónde.
            </p>
        </div>

        {{-- Rango de fechas en la cabecera (ui-standard §19). Los demás filtros van en la fila
             de abajo y se envían con este mismo formulario (atributo form). --}}
        <form method="GET" action="{{ route('meli.inventario.historial') }}" class="aa-filtro" id="filtro-historial">
            <div class="campo fecha">
                <label class="aa-label" for="desde">Desde</label>
                <input type="date" id="desde" name="desde" class="aa-input mono" value="{{ $desde }}">
            </div>
            <div class="campo fecha">
                <label class="aa-label" for="hasta">Hasta</label>
                <input type="date" id="hasta" name="hasta" class="aa-input mono" value="{{ $hasta }}">
            </div>
            <button type="submit" class="aa-btn">Filtrar</button>
            @if ($hayFiltro)
                <a href="{{ route('meli.inventario.historial') }}" class="aa-btn">Limpiar</a>
            @endif
        </form>
    </div>

    <nav class="aa-seg" aria-label="Atajos de fecha">
        @foreach ($atajos as $texto => $rango)
            <a href="{{ route('meli.inventario.historial', array_filter($rango) + $otros) }}"
               class="{{ $desde === $rango['desde'] && $hasta === $rango['hasta'] ? 'activo' : '' }}">{{ $texto }}</a>
        @endforeach
    </nav>

    <div class="aa-filtro">
        <div class="campo">
            <label class="aa-label" for="referencia">Buscar por referencia</label>
            <input type="search" id="referencia" name="referencia" form="filtro-historial"
                   class="aa-input mono" value="{{ $busqueda }}" placeholder="REF-0042" autocomplete="off">
        </div>
        {{-- Con varias corridas en un día, la fecha no alcanza para separarlas. --}}
        <div class="campo corto">
            <label class="aa-label" for="corrida">Corrida</label>
            <input type="number" id="corrida" name="corrida" form="filtro-historial" min="1" step="1"
                   class="aa-input mono" value="{{ $corrida }}" placeholder="20" autocomplete="off">
        </div>
        <div class="campo corto">
            <label class="aa-label" for="origen">Origen</label>
            <select id="origen" name="origen" form="filtro-historial" class="aa-input">
                <option value="">todos</option>
                <option value="corridas" @selected($origen === 'corridas')>corridas</option>
                <option value="pruebas" @selected($origen === 'pruebas')>pruebas de escritura</option>
            </select>
        </div>
        <div class="campo corto">
            <label class="aa-label" for="resultado">Resultado</label>
            <select id="resultado" name="resultado" form="filtro-historial" class="aa-input">
                <option value="">todos</option>
                <option value="ok" @selected($resultado === 'ok')>sincronizado</option>
                <option value="error" @selected($resultado === 'error')>con error</option>
            </select>
        </div>
        <button type="submit" form="filtro-historial" class="aa-btn">Buscar</button>
    </div>

    @if (! $ultima)
        <div class="aa-empty">
            <span class="dot"></span>
            <span class="dot" style="background:var(--yellow);"></span>
            <span class="dot" style="background:var(--red);"></span>
            <div class="title">Sin actualizaciones</div>
            <div class="sub">
                Todavía no se ha escrito nada en Mercado Libre. Aparecen aquí las corridas de
                las {{ \App\Models\SincronizacionCorrida::horaProgramada() }}, las de
                "Sincronizar ahora" y las pruebas de
                <span class="mono">php artisan meli:probar-escritura</span>.
            </div>
        </div>
    @else
        {{-- La última tanda en una línea: es lo primero que se pregunta y no depende del filtro. --}}
        <div class="aa-resultado" style="margin-bottom:16px;">
            última actualización
            <span class="mono">{{ $ultima['fecha']->local()->format('d/m/Y g:i a') }}</span>
            &middot; {{ $ultima['origen']->origen() }}
            &middot; <span class="mono">{{ $ultima['referencias'] }}</span>
            {{ $ultima['referencias'] === 1 ? 'referencia' : 'referencias' }},
            <span class="mono">{{ $ultima['publicaciones'] }}</span>
            {{ $ultima['publicaciones'] === 1 ? 'publicación' : 'publicaciones' }}
            @if ($ultima['con_error'] > 0)
                &middot; <span class="mono">{{ $ultima['con_error'] }}</span> con error
            @endif
        </div>

        {{-- Totales del conjunto filtrado, no de la página. --}}
        <div class="kpi-row">
            <div class="kpi">
                <div class="lbl">Referencias actualizadas</div>
                <div class="val">{{ number_format($referencias, 0, ',', '.') }}</div>
                <div class="sub">{{ $rangoTexto }}</div>
            </div>
            <div class="kpi">
                <div class="lbl">Publicaciones afectadas</div>
                <div class="val">{{ number_format($publicacionesAfectadas, 0, ',', '.') }}</div>
                <div class="sub">incluye las propagadas</div>
            </div>
            <div class="kpi">
                <div class="lbl">Con error</div>
                <div class="val">{{ number_format($conError, 0, ',', '.') }}</div>
                <div class="sub">actualizaciones fallidas o parciales</div>
            </div>
        </div>

        <div class="section-title">Actualizaciones</div>

        @if ($filas->isEmpty())
            <div class="aa-empty">
                <span class="dot"></span>
                <span class="dot" style="background:var(--yellow);"></span>
                <span class="dot" style="background:var(--red);"></span>
                <div class="title">Sin coincidencias</div>
                <div class="sub">
                    Nada se escribió en Mercado Libre con ese filtro {{ $rangoTexto }}.
                    <a href="{{ route('meli.inventario.historial') }}">Ver todo el historial</a>.
                </div>
            </div>
        @else
            <div class="aa-resultado">
                <span class="mono">{{ number_format($filas->total(), 0, ',', '.') }}</span>
                {{ $filas->total() === 1 ? 'actualización' : 'actualizaciones' }}
                {{ $rangoTexto }}
                &middot; la más reciente primero
                @if ($filas->hasPages())
                    &middot; en pantalla
                    <span class="mono">{{ $filas->firstItem() }}&ndash;{{ $filas->lastItem() }}</span>
                @endif
            </div>

            <div class="aa-table-wrap">
                <table class="aa-table">
                    <thead>
                        <tr>
                            <th rowspan="2">Fecha</th>
                            <th rowspan="2">Hora</th>
                            <th rowspan="2">Referencia</th>
                            <th rowspan="2">Cambio</th>
                            <th colspan="2" class="th-grupo">Unidades</th>
                            <th colspan="2" class="th-grupo">Precio</th>
                            <th rowspan="2">Resultado</th>
                            <th rowspan="2">Origen</th>
                        </tr>
                        <tr>
                            <th class="col-num">Había (ML)</th>
                            <th class="col-num">Quedó (ML)</th>
                            <th class="col-num">Había (ML)</th>
                            <th class="col-num">Quedó (ML)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($filas as $s)
                            @include('meli.inventario._celdas-actualizacion', [
                                's' => $s,
                                'conReferencia' => true,
                                'producto' => $productos[$s->referencia] ?? null,
                            ])
                        @endforeach
                    </tbody>
                </table>
            </div>

            <x-aa-pager :paginador="$filas" unidad="actualizaciones" />
        @endif
    @endif

    {{-- cambio --- 14/10/2026: el calendario se abre al pararse en Desde o Hasta. El input
         date solo lo abría desde el ícono. showPicker() es del navegador, sin librería; va
         en try porque algunos navegadores lo niegan fuera de un gesto del usuario, y
         entonces queda el ícono de siempre. Va aquí y no en un @push: layouts.panel no
         expone el stack. --}}
    <script>
        (function () {
            ['desde', 'hasta'].forEach(function (id) {
                var campo = document.getElementById(id);

                if (!campo || typeof campo.showPicker !== 'function') {
                    return;
                }

                var abrir = function () {
                    try {
                        campo.showPicker();
                    } catch (e) {
                        // Sin permiso para abrirlo: se usa el ícono del campo.
                    }
                };

                campo.addEventListener('click', abrir);
                campo.addEventListener('focus', abrir);
            });
        })();
    </script>
@endsection
