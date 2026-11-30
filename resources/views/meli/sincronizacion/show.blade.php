{{-- cambio --- 14/10/2026: detalle de una corrida. La foto completa de lo que comparó: lo
     que escribió, lo que falló, lo que omitió y los precios distintos.

     Es lo que antes mostraba "Diferencias", pero de cualquier corrida y no solo de la
     última: así se ven las diferencias de días pasados. A diferencia de Pendientes, aquí sí
     van los bolsillos escritos ("escrito"), porque es la foto de ese momento.

     Vista de reporte: tono neutro, sin chips de color. --}}
@extends('layouts.panel')

@section('title', 'Corrida #'.$corrida->id)

@section('contenido')
    <div class="aa-head-row">
        <div>
            <div class="aa-eyebrow">SINCRONIZACIÓN / CORRIDA #{{ $corrida->id }}</div>
            <h1 class="aa-h1">Corrida <span class="mono">#{{ $corrida->id }}</span>.</h1>
        </div>
        <a href="{{ route('meli.sincronizacion.index') }}" class="aa-btn">
            <i class="bi bi-arrow-left"></i> Sincronización
        </a>
    </div>

    <div class="aa-resultado" style="margin-bottom:16px;">
        <span class="mono">{{ $corrida->iniciada_at->local()->format('d/m/Y g:i a') }}</span>
        &middot;
        @if ($corrida->origen === \App\Models\SincronizacionCorrida::ORIGEN_MANUAL)
            manual{{ $corrida->usuario ? ', por '.$corrida->usuario->name : '' }}
        @else
            programada
        @endif
        &middot; {{ $corrida->etiqueta() }}
        @if ($corrida->simulacion)
            &middot; simulación: no se escribió nada en Mercado Libre
        @endif
        @if ($corrida->mensaje)
            &middot; {{ $corrida->mensaje }}
        @endif
    </div>

    <div class="kpi-row">
        <div class="kpi">
            <div class="lbl">Productos de Merlin</div>
            <div class="val">{{ number_format($corrida->productos_erp, 0, ',', '.') }}</div>
        </div>
        <div class="kpi">
            <div class="lbl">Con diferencia</div>
            <div class="val">{{ number_format($corrida->referencias_con_cambio, 0, ',', '.') }}</div>
            <div class="sub">referencias</div>
        </div>
        <div class="kpi">
            <div class="lbl">Escritos</div>
            <div class="val">{{ $corrida->simulacion ? '—' : number_format($corrida->bolsillos_escritos, 0, ',', '.') }}</div>
            <div class="sub">bolsillos &middot; <span class="mono">{{ $corrida->bolsillos_con_error }}</span> con error</div>
        </div>
        <div class="kpi">
            <div class="lbl">Sin publicación</div>
            <div class="val">{{ number_format($corrida->referencias_sin_publicacion, 0, ',', '.') }}</div>
            <div class="sub">referencias de Merlin</div>
        </div>
        <div class="kpi">
            <div class="lbl">Sin referencia en Merlin</div>
            <div class="val">{{ number_format($corrida->publicaciones_sin_referencia_erp, 0, ',', '.') }}</div>
            <div class="sub">SKUs de Mercado Libre</div>
        </div>
    </div>

    <div class="section-title">Bolsillos con diferencia de unidades o precio</div>

    @if ($total > 0)
        <nav class="aa-seg" aria-label="Filtrar por motivo">
            <a href="{{ route('meli.sincronizacion.show', array_filter(['corrida' => $corrida->id, 'referencia' => $busqueda])) }}"
               class="{{ $motivo === null ? 'activo' : '' }}">
                Todos <span class="n">{{ number_format($total, 0, ',', '.') }}</span>
            </a>
            @foreach ($conteo as $clave => $n)
                <a href="{{ route('meli.sincronizacion.show', array_filter(['corrida' => $corrida->id, 'motivo' => $clave, 'referencia' => $busqueda])) }}"
                   class="{{ $motivo === $clave ? 'activo' : '' }}">
                    {{ \App\Services\Inventario\FilasDeCorrida::ETIQUETAS[$clave] }} <span class="n">{{ number_format($n, 0, ',', '.') }}</span>
                </a>
            @endforeach
        </nav>

        <form method="GET" action="{{ route('meli.sincronizacion.show', $corrida) }}" class="aa-filtro">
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
                <a href="{{ route('meli.sincronizacion.show', $corrida) }}" class="aa-btn">Limpiar</a>
            @endif
        </form>
    @endif

    @if ($filas->isEmpty())
        <div class="aa-empty">
            <span class="dot"></span>
            <span class="dot" style="background:var(--yellow);"></span>
            <span class="dot" style="background:var(--red);"></span>
            @if ($total > 0)
                <div class="title">Sin coincidencias</div>
                <div class="sub">
                    Nada con ese filtro en esta corrida.
                    <a href="{{ route('meli.sincronizacion.show', $corrida) }}">Ver toda la corrida</a>.
                </div>
            @else
                <div class="title">Todo cuadraba</div>
                <div class="sub">En esta corrida las unidades y los precios de Merlin y Mercado Libre coincidían.</div>
            @endif
        </div>
    @else
        <div class="aa-resultado">
            <span class="mono">{{ number_format($filas->total(), 0, ',', '.') }}</span>
            {{ $filas->total() === 1 ? 'bolsillo' : 'bolsillos' }}
            @if ($motivo)
                &middot; {{ \App\Services\Inventario\FilasDeCorrida::ETIQUETAS[$motivo] }}
            @endif
            &middot; mayor diferencia primero
            @if ($filas->hasPages())
                &middot; en pantalla
                <span class="mono">{{ $filas->firstItem() }}&ndash;{{ $filas->lastItem() }}</span>
            @endif
        </div>

        @include('meli.inventario._tabla-diferencias', ['filas' => $filas, 'productos' => $productos])

        <x-aa-pager :paginador="$filas" unidad="bolsillos" />
    @endif

    <div class="aa-hint" style="margin-top:12px;">
        Es la foto de la corrida del
        <span class="mono">{{ $corrida->iniciada_at->local()->format('d/m/Y g:i a') }}</span>: lo que
        había en Mercado Libre en ese momento, no ahora. Precio Merlin es el actual.
        @if (! array_key_exists('precios', $corrida->detalle ?? []))
            Esta corrida es anterior a la comparación de precios (13/10/2026).
        @endif
    </div>
@endsection
