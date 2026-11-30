{{-- cambio --- 14/10/2026: una fila de actualización en Mercado Libre, compartida por el
     Historial y la ficha de referencia. Una sola copia para que las dos no terminen
     distintas.

     Recibe $s (InventarioSincronizacion, con 'usuario' y 'corrida.usuario' cargados),
     $conReferencia (la ficha no la repite) y, si $conReferencia, $producto.

     Había y quedó van en columnas separadas, unidades y precio aparte: una escritura puede
     ser de una, de la otra o de las dos. Si no se escribió nada, quedó lo que había. --}}
@php
    $unidadesAntes = $s->unidadesAntes();
    $unidadesDespues = $s->unidadesDespues();
    $precioAntes = $s->precioAntes();
    $precioDespues = $s->precioDespues();
    $escribio = $s->escribioAlgo();
@endphp
<tr>
    <td class="mono" style="font-size:12px; color:var(--muted); white-space:nowrap;">
        {{ $s->created_at->local()->format('d/m/Y') }}
    </td>
    <td class="mono" style="font-weight:600; white-space:nowrap;">
        {{ $s->created_at->local()->format('g:i a') }}
    </td>
    @if ($conReferencia)
        <td>
            <a href="{{ route('meli.inventario.ficha', $s->referencia) }}" class="mono" style="font-weight:600; color:var(--ink);">{{ $s->referencia }}</a>
            <div style="font-size:12px; color:var(--muted); margin-top:2px;">
                {{ \Illuminate\Support\Str::limit($producto?->descripcion ?? '—', 40) }}
            </div>
        </td>
    @endif
    <td style="font-size:13px; color:var(--ink-soft);">{{ $s->tipoDeCambio() }}</td>
    <td class="mono col-num">{{ $unidadesDespues === null ? '—' : ($unidadesAntes ?? '—') }}</td>
    <td class="mono col-num">
        @if ($unidadesDespues === null)
            —
        @elseif (! $escribio)
            {{ $unidadesAntes ?? '—' }}
            <div style="font-size:12px; color:var(--muted); margin-top:2px;">se intentó {{ $unidadesDespues }}</div>
        @else
            <span style="font-weight:600;">{{ $unidadesDespues }}</span>
        @endif
    </td>
    <td class="mono col-num">{{ $precioDespues === null ? '—' : ($precioAntes ?? '—') }}</td>
    <td class="mono col-num">
        @if ($precioDespues === null)
            —
        @elseif (! $escribio)
            {{ $precioAntes ?? '—' }}
            <div style="font-size:12px; color:var(--muted); margin-top:2px;">se intentó $ {{ number_format($precioDespues, 0, ',', '.') }}</div>
        @else
            <span style="font-weight:600;">$ {{ number_format($precioDespues, 0, ',', '.') }}</span>
        @endif
    </td>
    <td style="font-size:13px; color:var(--ink-soft);">
        {{ $s->etiqueta() }}
        @if ($s->fallo() && $s->mensaje)
            <div style="font-size:12px; color:var(--muted); margin-top:2px;">{{ \Illuminate\Support\Str::limit($s->mensaje, 60) }}</div>
        @elseif ($escribio && $s->sinEscribir() > 0)
            <div style="font-size:12px; color:var(--muted); margin-top:2px;">{{ $s->sinEscribir() }} sin escribir</div>
        @elseif ($s->confirmadoEnMeli())
            <div style="font-size:12px; color:var(--muted); margin-top:2px;">confirmado en MELI</div>
        @endif
    </td>
    <td style="font-size:13px; color:var(--ink-soft);">
        @if ($s->corrida_id)
            <a href="{{ route('meli.sincronizacion.show', $s->corrida_id) }}" style="color:inherit;">{{ $s->origen() }}</a>
        @else
            {{ $s->origen() }}
        @endif
        <div style="font-size:12px; color:var(--muted); margin-top:2px;">
            {{ $s->quien() }}{{ $s->entorno ? ' · '.$s->entorno : '' }}
        </div>
    </td>
</tr>
