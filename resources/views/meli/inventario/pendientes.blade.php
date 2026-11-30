{{-- cambio --- 14/10/2026: Pendientes. Reemplaza a "Diferencias Merlin / MELI" y a "Sin
     emparejar".

     Responde una pregunta: ¿qué sigue sin cuadrar entre Merlin y Mercado Libre, y por qué?
     No lista lo que la corrida ya escribió (eso está en el Historial): solo lo que alguien
     tiene que mirar, cada fila con su motivo, y arriba el filtro por motivo con su conteo.

     Vista de reporte: tono neutro, sin chips de color, datos técnicos en mono. --}}
@extends('layouts.panel')

@section('title', 'Pendientes')

@section('contenido')
    <div class="aa-head-row">
        <div>
            <div class="aa-eyebrow">REPORTES / PENDIENTES</div>
            <h1 class="aa-h1">Pendientes.</h1>
            <p class="aa-lead">
                Lo que sigue sin cuadrar entre Merlin y Mercado Libre después de la última
                corrida, y por qué.
            </p>
        </div>
    </div>

    @if ($corrida)
        <div class="aa-resultado" style="margin-bottom:16px;">
            según la corrida
            <a href="{{ route('meli.sincronizacion.show', $corrida) }}" class="mono">#{{ $corrida->id }}</a>
            &middot; <span class="mono">{{ $corrida->iniciada_at->local()->format('d/m/Y g:i a') }}</span>
            &middot; {{ $corrida->etiqueta() }}
            @if ($masReciente)
                &middot; hay una corrida más reciente ({{ $masReciente->etiqueta() }}):
                <a href="{{ route('meli.sincronizacion.index') }}">ver Sincronización</a>
            @endif
        </div>
    @endif

    {{-- Filtro por motivo con su conteo (ui-standard §19). Todos los motivos, también en
         cero: "0 con error" también es un dato. --}}
    <nav class="aa-seg" aria-label="Filtrar por motivo">
        <a href="{{ route('meli.inventario.pendientes', array_filter(['referencia' => $busqueda])) }}"
           class="{{ $motivo === null ? 'activo' : '' }}">
            Todos <span class="n">{{ number_format($total, 0, ',', '.') }}</span>
        </a>
        @foreach ($conteo as $clave => $n)
            <a href="{{ route('meli.inventario.pendientes', array_filter(['motivo' => $clave, 'referencia' => $busqueda])) }}"
               class="{{ $motivo === $clave ? 'activo' : '' }}">
                {{ \App\Services\Inventario\FilasDeCorrida::ETIQUETAS[$clave] }} <span class="n">{{ number_format($n, 0, ',', '.') }}</span>
            </a>
        @endforeach
    </nav>

    <form method="GET" action="{{ route('meli.inventario.pendientes') }}" class="aa-filtro">
        @if ($motivo)
            <input type="hidden" name="motivo" value="{{ $motivo }}">
        @endif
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
        <button type="submit" class="aa-btn">Buscar</button>
        @if ($busqueda !== '' || $motivo)
            <a href="{{ route('meli.inventario.pendientes') }}" class="aa-btn">Limpiar</a>
        @endif
    </form>

    @if ($filas->isEmpty())
        @if ($busqueda !== '' || $motivo)
            <div class="aa-empty">
                <span class="dot"></span>
                <span class="dot" style="background:var(--yellow);"></span>
                <span class="dot" style="background:var(--red);"></span>
                <div class="title">Sin coincidencias</div>
                <div class="sub">
                    Nada pendiente con ese filtro.
                    <a href="{{ route('meli.inventario.pendientes') }}">Ver todos los pendientes</a>.
                </div>
            </div>
        @elseif (! $corrida)
            <div class="aa-empty">
                <span class="dot"></span>
                <span class="dot" style="background:var(--yellow);"></span>
                <span class="dot" style="background:var(--red);"></span>
                <div class="title">Sin corridas que mostrar</div>
                <div class="sub">
                    Todavía ninguna corrida llegó a comparar. Se puede lanzar desde
                    <a href="{{ route('meli.sincronizacion.index') }}">Sincronización</a>.
                </div>
            </div>
        @else
            <div class="aa-empty">
                <span class="dot"></span>
                <span class="dot" style="background:var(--yellow);"></span>
                <span class="dot" style="background:var(--red);"></span>
                <div class="title">Nada pendiente</div>
                <div class="sub">Merlin y Mercado Libre cuadran en todo lo que se compara.</div>
            </div>
        @endif
    @else
        <div class="aa-resultado">
            <span class="mono">{{ number_format($filas->total(), 0, ',', '.') }}</span>
            {{ $filas->total() === 1 ? 'pendiente' : 'pendientes' }}
            @if ($motivo)
                &middot; {{ \App\Services\Inventario\FilasDeCorrida::ETIQUETAS[$motivo] }}
            @endif
            @if ($busqueda !== '')
                &middot; con <span class="mono">{{ $busqueda }}</span> en la referencia
            @endif
            &middot; mayor diferencia primero
            @if ($filas->hasPages())
                &middot; en pantalla
                <span class="mono">{{ $filas->firstItem() }}&ndash;{{ $filas->lastItem() }}</span>
            @endif
        </div>

        @include('meli.inventario._tabla-diferencias', ['filas' => $filas, 'productos' => $productos])

        <x-aa-pager :paginador="$filas" unidad="pendientes" />
    @endif

    <div class="aa-hint" style="margin-top:12px;">
        Dif. unidades = unidades Merlin − stock de Mercado Libre. Nuevo precio = precio Merlin con
        IVA &times;
        <span class="mono">{{ number_format((100 + \App\Services\Inventario\PrecioMeli::PORCENTAJE) / 100, 2, ',', '.') }}</span>,
        solo para las marcas de <span class="mono">PrecioMeli::MARCAS_CON_PRECIO</span>; el precio
        hoy se compara y no se escribe. Dif. precio = nuevo precio − precio de Mercado Libre.
        Los errores, omitidos y precios son la foto de la corrida; "sin publicación", "solo Full o
        de baja" y "sin referencia en Merlin" salen del catálogo
        @if ($catalogoAl)
            del <span class="mono">{{ \Illuminate\Support\Carbon::parse($catalogoAl)->local()->format('d/m/Y g:i a') }}</span>
        @endif
        .
    </div>
@endsection
