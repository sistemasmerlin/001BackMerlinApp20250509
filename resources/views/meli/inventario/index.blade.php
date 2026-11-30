{{-- Inventario: el catálogo cruzado, referencia por referencia. Responde "¿qué hay de cada
     referencia hoy, en Merlin y en Mercado Libre?".

     cambio --- 14/10/2026: pasa a reporte puro.
       · Sale el botón "Sincronizar ahora" y la alerta de fallos: son de operación y se
         fueron a Sincronización.
       · Sale la columna Diferencia: la oficial es la de Pendientes. Esta se calculaba con
         otra fuente y los números podían no cuadrar.
       · Sale "Precio para MELI": vacía en las 424 referencias mientras no haya marcas
         habilitadas; vive en la ficha.
       · Entra el precio de ML, que estaba guardado y no se veía en ninguna pantalla, y los
         filtros por marca y por "en ML". La referencia abre su ficha.

     Vista de reporte: tono neutro, sin chips de color, datos técnicos en mono. --}}
@extends('layouts.panel')

@section('title', 'Inventario')

@section('contenido')
    <div class="aa-head-row">
        <div>
            <div class="aa-eyebrow">REPORTES / INVENTARIO</div>
            <h1 class="aa-h1">Inventario.</h1>
            <p class="aa-lead">
                Lo que manda Merlin y lo que tiene Mercado Libre, referencia por referencia.
            </p>
        </div>
    </div>

    {{-- Filtro por referencia, marca y presencia en ML. GET para que quede en la URL. --}}
    <form method="GET" action="{{ route('meli.inventario.index') }}" class="aa-filtro">
        <div class="campo">
            <label class="aa-label" for="referencia">Buscar por referencia</label>
            <input type="search"
                   id="referencia"
                   name="referencia"
                   class="aa-input mono"
                   value="{{ $busqueda }}"
                   placeholder="REF-0042"
                   autocomplete="off">
        </div>
        <div class="campo corto">
            <label class="aa-label" for="marca">Marca</label>
            <select id="marca" name="marca" class="aa-input">
                <option value="">todas</option>
                @foreach ($marcas as $m)
                    <option value="{{ $m }}" @selected($marca === $m)>{{ $m }}</option>
                @endforeach
            </select>
        </div>
        <div class="campo corto">
            <label class="aa-label" for="en_ml">En Mercado Libre</label>
            <select id="en_ml" name="en_ml" class="aa-input">
                <option value="">todas</option>
                <option value="con" @selected($enMl === 'con')>con publicación</option>
                <option value="sin" @selected($enMl === 'sin')>sin publicación</option>
            </select>
        </div>
        <button type="submit" class="aa-btn">Buscar</button>
        @if ($busqueda !== '' || $marca !== '' || $enMl !== '')
            <a href="{{ route('meli.inventario.index') }}" class="aa-btn">Limpiar</a>
        @endif
    </form>

    @if ($referencias->isEmpty())
        {{-- Dos vacíos distintos: un filtro sin resultados no es lo mismo que un inventario
             sin traer, y la salida de cada uno es otra. --}}
        @if ($busqueda !== '' || $marca !== '' || $enMl !== '')
            <div class="aa-empty">
                <span class="dot"></span>
                <span class="dot" style="background:var(--yellow);"></span>
                <span class="dot" style="background:var(--red);"></span>
                <div class="title">Sin coincidencias</div>
                <div class="sub">
                    Ninguna referencia con ese filtro.
                    <a href="{{ route('meli.inventario.index') }}">Ver todo el inventario</a>.
                </div>
            </div>
        @else
            <div class="aa-empty">
                <span class="dot"></span>
                <span class="dot" style="background:var(--yellow);"></span>
                <span class="dot" style="background:var(--red);"></span>
                <div class="title">Sin datos del ERP</div>
                <div class="sub">
                    La corrida trae el inventario de Merlin. Lánzala desde
                    <a href="{{ route('meli.sincronizacion.index') }}">Sincronización</a>.
                </div>
            </div>
        @endif
    @else
        <div class="aa-resultado">
            <span class="mono">{{ number_format($referencias->total(), 0, ',', '.') }}</span>
            {{ $referencias->total() === 1 ? 'referencia' : 'referencias' }}
            @if ($referencias->hasPages())
                &middot; en pantalla
                <span class="mono">{{ $referencias->firstItem() }}&ndash;{{ $referencias->lastItem() }}</span>
            @endif
        </div>

        <div class="aa-table-wrap">
            <table class="aa-table">
                <thead>
                    {{-- Precios juntos y unidades juntas, para comparar de corrido. --}}
                    <tr>
                        <th>Referencia</th>
                        <th>Marca</th>
                        <th>Precio Merlin</th>
                        <th>Precio ML</th>
                        <th>Unid. Merlin</th>
                        <th>Stock ML</th>
                        <th>Publicaciones</th>
                        <th>Actualizada</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($referencias as $referencia)
                        @php
                            $meli = $enMeli[$referencia->referencia] ?? null;
                            $ultima = $referencia->ultimaSincronizacion;
                        @endphp
                        <tr>
                            <td>
                                <a href="{{ route('meli.inventario.ficha', $referencia->referencia) }}" class="mono" style="font-weight:600; color:var(--ink);">{{ $referencia->referencia }}</a>
                                <div style="font-size:12px; color:var(--muted); margin-top:2px;">
                                    {{ \Illuminate\Support\Str::limit($referencia->descripcion ?? '—', 46) }}
                                </div>
                            </td>
                            <td style="font-size:13px; color:var(--ink-soft);">{{ $referencia->marca ?: '—' }}</td>
                            <td class="mono" style="color:var(--muted);">
                                {{ $referencia->precio_mas_iva !== null
                                    ? '$ '.number_format((float) $referencia->precio_mas_iva, 0, ',', '.')
                                    : '—' }}
                            </td>
                            {{-- Si las publicaciones tienen precios distintos, uno por cada uno. --}}
                            <td class="mono">
                                {{ $meli && $meli['precios'] !== []
                                    ? collect($meli['precios'])->map(fn ($p) => '$ '.number_format($p, 0, ',', '.'))->implode(' · ')
                                    : '—' }}
                            </td>
                            <td class="mono">{{ $referencia->unidades }}</td>
                            <td>
                                @if (! $meli || $meli['publicaciones'] === 0)
                                    <span style="font-size:13px; color:var(--ink-soft);">sin publicación</span>
                                @else
                                    {{-- Un número por bolsillo: cada uno es un stock aparte. --}}
                                    <span class="mono">{{ $meli['bolsillos'] === [] ? '—' : implode(' · ', $meli['bolsillos']) }}</span>
                                    @if ($meli['full'] !== null)
                                        <div style="font-size:12px; color:var(--muted); margin-top:2px;">+{{ $meli['full'] }} en Full</div>
                                    @endif
                                @endif
                            </td>
                            <td class="mono">
                                {{ $meli['publicaciones'] ?? 0 }}
                                @if ($meli && count($meli['bolsillos']) > 0)
                                    <div style="font-size:12px; color:var(--muted); margin-top:2px; font-family:var(--font-sans);">
                                        en {{ count($meli['bolsillos']) }} {{ count($meli['bolsillos']) === 1 ? 'bolsillo' : 'bolsillos' }}
                                    </div>
                                @endif
                            </td>
                            <td style="font-size:12px; color:var(--muted); white-space:nowrap;">
                                @if ($ultima)
                                    <span class="mono">{{ $ultima->created_at->local()->format('d/m/Y') }}</span>
                                    <div style="margin-top:2px;">{{ $ultima->etiqueta() }}</div>
                                @else
                                    nunca
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <x-aa-pager :paginador="$referencias" unidad="referencias" />

        <div class="aa-hint" style="margin-top:12px;">
            Stock y precio de Mercado Libre según el catálogo local
            @if ($catalogoAl)
                del <span class="mono">{{ \Illuminate\Support\Carbon::parse($catalogoAl)->local()->format('d/m/Y g:i a') }}</span>
            @endif
            , que cada corrida refresca antes de comparar. Lo que no cuadra está en
            <a href="{{ route('meli.inventario.pendientes') }}">Pendientes</a>.
        </div>
    @endif
@endsection
