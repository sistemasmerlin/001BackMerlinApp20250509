{{-- cambio --- 14/10/2026: tabla de diferencias por bolsillo, compartida por Pendientes y el
     detalle de corrida. Una sola copia para que las dos pantallas no terminen distintas.

     Recibe $filas (paginador de FilasDeCorrida) y $productos (InventarioErp por referencia,
     con descripcion y precio_mas_iva).

     Stock y precio en la misma fila (pedido del 14/10/2026: una tabla, no dos). Las
     columnas de una diferencia que no existe van en "—": una fila con solo precio
     distinto, o una referencia que no recibe precio (marca fuera de
     PrecioMeli::MARCAS_CON_PRECIO). Vista de reporte: sin color, diferencias con signo. --}}
<div class="aa-table-wrap">
    <table class="aa-table">
        <thead>
            <tr>
                <th>Referencia</th>
                <th>Motivo</th>
                <th>Unid. Merlin</th>
                <th>Stock ML</th>
                <th>Dif. unidades</th>
                <th>Precio Merlin</th>
                <th>Nuevo precio</th>
                <th>Precio ML</th>
                <th>Dif. precio</th>
                <th>Publicación</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($filas as $fila)
                @php
                    $producto = $productos[$fila['referencia']] ?? null;
                    $stock = $fila['stock'];
                    $precio = $fila['precio'];
                    $pesos = fn (int $v) => '$ '.number_format($v, 0, ',', '.');
                    // Merlin − ML: positivo = ML tiene menos de lo que hay en bodega.
                    $difUnidades = isset($stock['merlin'], $stock['ml']) ? $stock['merlin'] - $stock['ml'] : null;
                    // Nuevo − ML: positivo = el precio en ML sube.
                    $difPrecio = isset($precio['nuevo']) ? $precio['nuevo'] - $precio['ml'] : null;
                @endphp
                <tr>
                    <td>
                        <a href="{{ route('meli.inventario.ficha', $fila['referencia']) }}" class="mono" style="font-weight:600; color:var(--ink);">{{ $fila['referencia'] }}</a>
                        <div style="font-size:12px; color:var(--muted); margin-top:2px;">
                            {{ \Illuminate\Support\Str::limit($fila['descripcion'] ?? $producto?->descripcion ?? '—', 40) }}
                        </div>
                    </td>
                    <td style="font-size:13px; color:var(--ink-soft);">
                        {{ collect($fila['motivos'])->map(fn ($m) => \App\Services\Inventario\FilasDeCorrida::ETIQUETAS[$m] ?? $m)->implode(' · ') }}
                        @if ($fila['error'])
                            <div style="font-size:12px; color:var(--muted); margin-top:2px;">
                                {{ \Illuminate\Support\Str::limit($fila['error'], 60) }}
                            </div>
                        @endif
                    </td>
                    <td class="mono">{{ $stock['merlin'] ?? '—' }}</td>
                    <td class="mono">{{ $stock['ml_texto'] ?? $stock['ml'] ?? '—' }}</td>
                    <td class="mono" style="font-weight:600;">
                        @if ($difUnidades === null || $difUnidades === 0)
                            —
                        @else
                            {{ $difUnidades > 0 ? '+'.$difUnidades : $difUnidades }}
                        @endif
                    </td>
                    <td class="mono" style="color:var(--muted);">
                        {{ $producto?->precio_mas_iva !== null ? $pesos((int) round((float) $producto->precio_mas_iva)) : '—' }}
                    </td>
                    <td class="mono">{{ isset($precio['nuevo']) ? $pesos($precio['nuevo']) : '—' }}</td>
                    <td>
                        @if ($precio)
                            <span class="mono">{{ $pesos($precio['ml']) }}</span>
                            {{-- Con promoción el comprador ve otro precio; el que se compara es
                                 el regular. Se dice para que nadie lo busque y no lo encuentre. --}}
                            @if (($precio['promocion'] ?? null) !== null)
                                <div style="font-size:12px; color:var(--muted); margin-top:2px;">
                                    en promoción a {{ $pesos((int) $precio['promocion']) }}
                                </div>
                            @endif
                            @foreach ($fila['otros_precios'] as $otro)
                                <div style="font-size:12px; color:var(--muted); margin-top:2px;">
                                    <span class="mono">{{ $otro['item_id'] }}</span>: {{ $pesos($otro['ml']) }}
                                </div>
                            @endforeach
                        @else
                            <span class="mono">—</span>
                        @endif
                    </td>
                    <td class="mono" style="font-weight:600;">
                        @if ($difPrecio === null || $difPrecio === 0)
                            —
                        @else
                            {{ ($difPrecio > 0 ? '+' : '−').$pesos(abs($difPrecio)) }}
                        @endif
                    </td>
                    <td>
                        {{-- La publicación escrita; los omitidos solo guardan el bolsillo. --}}
                        <span class="mono" @if (! $fila['item_id']) style="color:var(--muted);" @endif>{{ $fila['item_id'] ?? $fila['bolsillo'] ?? '—' }}</span>
                        @if ($fila['publicaciones'] > 1)
                            <div style="font-size:12px; color:var(--muted); margin-top:2px;">
                                {{ $fila['bolsillo'] ? 'bolsillo de' : '' }} {{ $fila['publicaciones'] }} publicaciones
                            </div>
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
