{{-- cambio --- 14/10/2026: ficha de una referencia. Responde "¿qué pasa con esta
     referencia?" sin pasar por tres pantallas: lo de Merlin, cada publicación en Mercado
     Libre con su bolsillo, estado, stock y precio, si tiene algo pendiente y lo que se le
     ha escrito.

     Solo lectura. Vista de reporte: tono neutro, datos técnicos en mono. --}}
@extends('layouts.panel')

@section('title', 'Referencia '.$referencia)

@section('contenido')
    @php
        $pesos = fn (int $v) => '$ '.number_format($v, 0, ',', '.');
        $etiquetas = \App\Services\Inventario\FilasDeCorrida::ETIQUETAS;
    @endphp

    <div class="aa-head-row">
        <div>
            <div class="aa-eyebrow">INVENTARIO / REFERENCIA</div>
            <h1 class="aa-h1"><span class="mono">{{ $referencia }}</span></h1>
            <p style="margin:4px 0 0; color:var(--ink-soft);">
                {{ $producto?->descripcion ?? $publicaciones->first()?->titulo ?? '—' }}
            </p>
        </div>
        <a href="{{ route('meli.inventario.index') }}" class="aa-btn">
            <i class="bi bi-arrow-left"></i> Inventario
        </a>
    </div>

    <div class="kpi-row">
        {{-- Merlin --}}
        <div class="kpi">
            <div class="lbl">Merlin</div>
            @if ($producto)
                <div class="val">{{ $producto->unidades }}</div>
                <div class="sub">
                    unidades &middot;
                    precio con IVA
                    <span class="mono">{{ $producto->precio_mas_iva !== null ? $pesos((int) round((float) $producto->precio_mas_iva)) : '—' }}</span>
                </div>
                <div class="sub">marca {{ $producto->marca ?: '—' }}{{ $producto->marca_atributo ? ' · atributo '.$producto->marca_atributo : '' }}</div>
            @else
                <div class="val">—</div>
                <div class="sub">Merlin no manda esta referencia</div>
            @endif
        </div>

        {{-- Mercado Libre: un número por bolsillo, cada uno es un stock aparte. --}}
        <div class="kpi">
            <div class="lbl">Mercado Libre</div>
            <div class="val">{{ $stockMl->isEmpty() ? '—' : $stockMl->implode(' · ') }}</div>
            <div class="sub">
                stock &middot; precio
                <span class="mono">{{ $preciosMl->isEmpty() ? '—' : $preciosMl->map($pesos)->implode(' · ') }}</span>
            </div>
        </div>

        {{-- Precio: si recibe y con qué fórmula. --}}
        <div class="kpi">
            <div class="lbl">Precio para ML</div>
            @if ($aplicaPrecio && $precioFormula !== null)
                <div class="val" style="font-size:20px;">{{ $pesos($precioFormula) }}</div>
                <div class="sub">
                    @if ($preciosMl->count() === 1 && $preciosMl->first() === $precioFormula)
                        coincide con el de ML
                    @else
                        distinto al de ML
                    @endif
                </div>
            @else
                <div class="val" style="font-size:20px;">—</div>
                <div class="sub">
                    @if (! $producto)
                        sin referencia en Merlin
                    @elseif (! $aplicaPrecio)
                        no recibe precio: la marca no está en la lista
                    @else
                        Merlin manda $0
                    @endif
                </div>
            @endif
        </div>

        {{-- Lo pendiente según la última corrida y el catálogo. --}}
        <a class="kpi" href="{{ route('meli.inventario.pendientes', ['referencia' => $referencia]) }}">
            <div class="lbl">Pendiente</div>
            <div class="val" style="font-size:20px;">{{ $motivos->isEmpty() ? 'nada' : $motivos->count() }}</div>
            <div class="sub">
                {{ $motivos->isEmpty() ? 'cuadra en todo lo que se compara' : $motivos->map(fn ($m) => $etiquetas[$m] ?? $m)->implode(' · ') }}
            </div>
        </a>
    </div>

    {{-- Publicaciones --}}
    <div class="section-title" id="publicaciones">Publicaciones en Mercado Libre ({{ $publicaciones->total() }})</div>

    @if ($publicaciones->isEmpty())
        <div class="aa-empty">
            <span class="dot"></span>
            <span class="dot" style="background:var(--yellow);"></span>
            <span class="dot" style="background:var(--red);"></span>
            <div class="title">Sin publicaciones</div>
            <div class="sub">Esta referencia no está publicada en Mercado Libre. No se crea nada desde aquí.</div>
        </div>
    @else
        <div class="aa-table-wrap">
            <table class="aa-table">
                <thead>
                    <tr>
                        <th>Publicación</th>
                        <th>Bolsillo</th>
                        <th>Estado</th>
                        <th>Logística</th>
                        <th>Stock</th>
                        <th>Precio</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($publicaciones as $p)
                        <tr>
                            <td>
                                <span class="mono">{{ $p->item_id }}</span>
                                <div style="font-size:12px; color:var(--muted); margin-top:2px;">
                                    {{ \Illuminate\Support\Str::limit($p->titulo ?? '—', 46) }}
                                </div>
                            </td>
                            <td class="mono" style="color:var(--muted);">{{ $p->user_product_id ?? '—' }}</td>
                            <td style="font-size:13px; color:var(--ink-soft);">
                                {{ $p->status ?? '—' }}{{ $p->sub_status ? ' · '.$p->sub_status : '' }}
                                @if (! $p->sincronizable && $p->motivo_no_sincronizable)
                                    <div style="font-size:12px; color:var(--muted); margin-top:2px;">
                                        no se escribe: {{ \Illuminate\Support\Str::limit($p->motivo_no_sincronizable, 50) }}
                                    </div>
                                @endif
                            </td>
                            <td style="font-size:13px; color:var(--ink-soft);">{{ $p->esFull() ? 'Full' : ($p->logistic_type ?? '—') }}</td>
                            <td class="mono">{{ $p->cantidad_meli ?? '—' }}</td>
                            <td>
                                <span class="mono">{{ $p->precio_meli !== null ? $pesos((int) round((float) $p->precio_meli)) : '—' }}</span>
                                @if ($p->precio_promocion_meli !== null)
                                    <div style="font-size:12px; color:var(--muted); margin-top:2px;">
                                        en promoción a {{ $pesos((int) round((float) $p->precio_promocion_meli)) }}
                                    </div>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <x-aa-pager :paginador="$publicaciones" unidad="publicaciones" />
    @endif

    {{-- Actualizaciones --}}
    <div class="section-title" id="actualizaciones" style="margin-top:32px;">
        Actualizaciones en Mercado Libre ({{ $actualizaciones->total() }})
    </div>

    @if ($actualizaciones->isEmpty())
        <div class="aa-empty">
            <span class="dot"></span>
            <span class="dot" style="background:var(--yellow);"></span>
            <span class="dot" style="background:var(--red);"></span>
            <div class="title">Sin actualizaciones</div>
            <div class="sub">A esta referencia todavía no se le ha escrito nada en Mercado Libre.</div>
        </div>
    @else
        <div class="aa-table-wrap">
            <table class="aa-table">
                <thead>
                    <tr>
                        <th rowspan="2">Fecha</th>
                        <th rowspan="2">Hora</th>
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
                    @foreach ($actualizaciones as $s)
                        @include('meli.inventario._celdas-actualizacion', ['s' => $s, 'conReferencia' => false])
                    @endforeach
                </tbody>
            </table>
        </div>
        <x-aa-pager :paginador="$actualizaciones" unidad="actualizaciones" />
    @endif

    <div class="aa-hint" style="margin-top:12px;">
        Datos de Mercado Libre según el catálogo local
        @if ($catalogoAl)
            del <span class="mono">{{ \Illuminate\Support\Carbon::parse($catalogoAl)->local()->format('d/m/Y g:i a') }}</span>
        @endif
        . Lo pendiente sale de la corrida
        @if ($corrida)
            <a href="{{ route('meli.sincronizacion.show', $corrida) }}" class="mono">#{{ $corrida->id }}</a>
        @endif
        y del catálogo.
    </div>
@endsection
