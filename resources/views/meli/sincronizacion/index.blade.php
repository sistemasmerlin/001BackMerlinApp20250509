{{-- cambio --- 14/10/2026: pantalla de la sincronización. Responde "¿está funcionando?".

     Vista OPERATIVA, a diferencia de los reportes: el color guía la acción. El botón
     "Sincronizar ahora" va en amarillo porque es la acción de esta pantalla (en Inventario,
     que es reporte, iba neutro). El aviso de la corrida programada va en rojo porque hay
     algo que hacer en el servidor. El estado de cada corrida va en estado-pill (§8).

     Reúne lo que estaba repartido entre Inventario (botón, corrida en curso) y Diferencias
     (aviso de la programada, totales de la corrida). --}}
@extends('layouts.panel')

@section('title', 'Sincronización')

@section('contenido')
    @php
        $pill = fn (\App\Models\SincronizacionCorrida $c) => match (true) {
            $c->estado === \App\Models\SincronizacionCorrida::ESTADO_EN_CURSO => 'en-proceso',
            in_array($c->estado, [\App\Models\SincronizacionCorrida::ESTADO_CON_ERRORES, \App\Models\SincronizacionCorrida::ESTADO_FALLIDA], true) => 'error',
            $c->simulacion => '',
            default => 'finalizado',
        };
        $quien = fn (\App\Models\SincronizacionCorrida $c) => $c->origen === \App\Models\SincronizacionCorrida::ORIGEN_PROGRAMADA
            ? 'programada'
            : 'manual'.($c->usuario ? ' · '.$c->usuario->name : '');
    @endphp

    <div class="aa-head-row">
        <div>
            <div class="aa-eyebrow">MERCADO LIBRE / SINCRONIZACIÓN</div>
            <h1 class="aa-h1">Sincronización.</h1>
            <p class="aa-lead">
                La corrida de las {{ \App\Models\SincronizacionCorrida::horaProgramada() }} compara Merlin
                con Mercado Libre y escribe lo que tenga habilitado. Aquí se ve si está corriendo.
            </p>
        </div>

        {{-- Mientras otra corrida está en curso queda en ghost: una segunda solo
             duplicaría el reporte. --}}
        @can('inventario.sincronizar')
            @if ($corridaEnCurso)
                <span class="aa-btn ghost" title="Hay una corrida en curso">
                    <i class="bi bi-arrow-repeat"></i> Corrida en curso
                </span>
            @else
                <form method="POST" action="{{ route('meli.sincronizacion.ejecutar') }}" id="form-sincronizar">
                    @csrf
                    <button type="submit" class="aa-btn primary">
                        <i class="bi bi-arrow-repeat"></i> Sincronizar ahora
                    </button>
                </form>
            @endif
        @endcan
    </div>

    {{-- La corrida programada de hoy no ocurrió o falló. En rojo porque hay una acción
         pendiente en el servidor. --}}
    @if ($programadaDeHoy)
        <div class="aa-alert error" style="margin-bottom:16px;">
            @if ($programadaDeHoy['estado'] === 'faltante')
                La corrida programada de hoy a las <span class="mono">{{ \App\Models\SincronizacionCorrida::horaProgramada() }}</span>
                no se ejecutó. Revisa que el servidor tenga activa la tarea que corre
                <span class="mono">php artisan schedule:run</span> cada minuto. Mientras tanto se puede
                lanzar a mano con "Sincronizar ahora".
            @else
                La corrida programada de hoy a las <span class="mono">{{ \App\Models\SincronizacionCorrida::horaProgramada() }}</span>
                falló{{ $programadaDeHoy['corrida']->mensaje ? ': '.$programadaDeHoy['corrida']->mensaje : '' }}.
                Revisa la conexión con Merlin Admin y con Mercado Libre.
            @endif
        </div>
    @endif

    @if ($masReciente)
        <div class="aa-alert {{ $masReciente->estado === \App\Models\SincronizacionCorrida::ESTADO_FALLIDA ? 'error' : 'warn' }}" style="margin-bottom:16px;">
            La corrida <span class="mono">#{{ $masReciente->id }}</span> del
            <span class="mono">{{ $masReciente->iniciada_at->local()->format('d/m/Y g:i a') }}</span>
            está {{ $masReciente->etiqueta() }}{{ $masReciente->mensaje ? ': '.$masReciente->mensaje : '' }}.
            @if ($masReciente->estado === \App\Models\SincronizacionCorrida::ESTADO_EN_CURSO)
                Recarga cuando termine.
            @endif
        </div>
    @endif

    {{-- Estado: cómo terminó la última, cuándo es la próxima, qué escribe hoy. --}}
    <div class="kpi-row" style="margin-bottom:16px;">
        <div class="kpi">
            <div class="lbl">Última corrida</div>
            @if ($ultima)
                <div class="val" style="font-size:20px;">
                    <a href="{{ route('meli.sincronizacion.show', $ultima) }}" style="color:inherit;">#{{ $ultima->id }}</a>
                    &middot; {{ $ultima->iniciada_at->local()->format('d/m g:i a') }}
                </div>
                <div class="sub" style="display:flex; gap:8px; align-items:center; flex-wrap:wrap;">
                    {{ $quien($ultima) }}
                    <span class="estado-pill {{ $pill($ultima) }}"><span class="dot"></span>{{ $ultima->etiqueta() }}</span>
                </div>
            @else
                <div class="val" style="font-size:20px;">—</div>
                <div class="sub">ninguna corrida ha comparado todavía</div>
            @endif
        </div>
        <div class="kpi">
            <div class="lbl">Próxima programada</div>
            <div class="val" style="font-size:20px;">{{ $proxima->format('d/m g:i a') }}</div>
            <div class="sub">todos los días</div>
        </div>
        <div class="kpi">
            <div class="lbl">Qué escribe hoy</div>
            <div class="sub" style="display:grid; gap:6px; margin-top:8px;">
                <span>
                    <span class="estado-pill {{ $escribeStock ? 'en-proceso' : '' }}"><span class="dot"></span>stock</span>
                    {{ $escribeStock ? 'escribe en ML' : 'solo reporta' }}
                </span>
                {{-- El precio solo se compara: el camino de escritura todavía no existe, así que
                     la llave en true tampoco escribiría (CLAUDE.md, bloque de precio). --}}
                <span>
                    <span class="estado-pill"><span class="dot"></span>precio</span>
                    {{ $escribePrecio ? 'llave encendida, sin camino de escritura' : 'solo reporta' }}
                </span>
            </div>
        </div>
        <div class="kpi">
            <div class="lbl">Resultado</div>
            <div class="val">{{ $ultima ? number_format($ultima->bolsillos_escritos, 0, ',', '.') : '—' }}</div>
            <div class="sub">
                bolsillos escritos
                @if ($ultima)
                    &middot; <span class="mono">{{ $ultima->bolsillos_con_error }}</span> con error
                @endif
            </div>
        </div>
    </div>

    {{-- Totales de la última corrida. Los que tienen detalle llevan a Pendientes. --}}
    @if ($ultima)
        <div class="kpi-row">
            <div class="kpi">
                <div class="lbl">Productos de Merlin</div>
                <div class="val">{{ number_format($ultima->productos_erp, 0, ',', '.') }}</div>
            </div>
            <div class="kpi">
                <div class="lbl">Coinciden</div>
                <div class="val">{{ number_format($coinciden, 0, ',', '.') }}</div>
                <div class="sub">referencias</div>
            </div>
            <a class="kpi" href="{{ route('meli.inventario.pendientes') }}">
                <div class="lbl">Omitidos</div>
                <div class="val">{{ number_format($omitidos, 0, ',', '.') }}</div>
                <div class="sub">bolsillos con diferencia que no se escriben</div>
            </a>
            <a class="kpi" href="{{ route('meli.inventario.pendientes', ['motivo' => 'sin_publicacion']) }}">
                <div class="lbl">Sin publicación</div>
                <div class="val">{{ number_format($ultima->referencias_sin_publicacion, 0, ',', '.') }}</div>
                <div class="sub">referencias de Merlin</div>
            </a>
            <a class="kpi" href="{{ route('meli.inventario.pendientes', ['motivo' => 'sin_referencia']) }}">
                <div class="lbl">Sin referencia en Merlin</div>
                <div class="val">{{ number_format($ultima->publicaciones_sin_referencia_erp, 0, ',', '.') }}</div>
                <div class="sub">SKUs de Mercado Libre</div>
            </a>
        </div>
    @endif

    <div class="section-title">Corridas</div>

    @if ($corridas->isEmpty())
        <div class="aa-empty">
            <span class="dot"></span>
            <span class="dot" style="background:var(--yellow);"></span>
            <span class="dot" style="background:var(--red);"></span>
            <div class="title">Sin corridas</div>
            <div class="sub">Todavía no se ha corrido ninguna. Usa "Sincronizar ahora" o espera la programada.</div>
        </div>
    @else
        <div class="aa-table-wrap">
            <table class="aa-table">
                <thead>
                    <tr>
                        <th>Corrida</th>
                        <th>Fecha</th>
                        <th>Hora</th>
                        <th>Origen</th>
                        <th>Modo</th>
                        <th>Estado</th>
                        <th>Con diferencia</th>
                        <th>Escritos</th>
                        <th>Con error</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($corridas as $c)
                        <tr>
                            <td>
                                <a href="{{ route('meli.sincronizacion.show', $c) }}" class="mono" style="font-weight:600; color:var(--ink);">#{{ $c->id }}</a>
                            </td>
                            <td class="mono" style="font-size:12px; color:var(--muted); white-space:nowrap;">{{ $c->iniciada_at->local()->format('d/m/Y') }}</td>
                            <td class="mono" style="font-weight:600; white-space:nowrap;">{{ $c->iniciada_at->local()->format('g:i a') }}</td>
                            <td style="font-size:13px; color:var(--ink-soft);">{{ $quien($c) }}</td>
                            <td style="font-size:13px; color:var(--ink-soft);">{{ $c->simulacion ? 'simulación' : 'escritura' }}</td>
                            <td><span class="estado-pill {{ $pill($c) }}"><span class="dot"></span>{{ $c->etiqueta() }}</span></td>
                            <td class="mono">{{ $c->referencias_con_cambio }}</td>
                            <td class="mono">{{ $c->simulacion ? '—' : $c->bolsillos_escritos }}</td>
                            <td class="mono">{{ $c->simulacion ? '—' : $c->bolsillos_con_error }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <x-aa-pager :paginador="$corridas" unidad="corridas" />
    @endif

    {{-- Confirmación y espera de la corrida manual. Movido desde Inventario el 14/10/2026
         sin cambios. Va aquí y no en un @push porque layouts.panel no expone el stack. --}}
    @can('inventario.sincronizar')
        <script>
            (function () {
                var form = document.getElementById('form-sincronizar');

                if (!form) {
                    return;
                }

                form.addEventListener('submit', function (event) {
                    if (form.dataset.confirmado === '1') {
                        return;
                    }

                    event.preventDefault();

                    // La confirmación sigue a ESCRIBIR_EN_MELI. En solo lectura es neutra; en
                    // escritura va en rojo, como toda acción destructiva: impone el stock del
                    // ERP en cientos de publicaciones y no se deshace con otro clic.
                    var escribe = @json(\App\Services\Inventario\SincronizadorDiario::ESCRIBIR_EN_MELI);

                    Swal.fire(Object.assign({
                        showCancelButton: true,
                        cancelButtonText: 'Cancelar',
                        cancelButtonColor: '#8A8A8A',
                    }, escribe ? {
                        title: '¿Escribir en Mercado Libre?',
                        html: 'Se escribirá el stock del ERP en <b>todas las publicaciones con diferencia</b>.<br>'
                            + 'La corrida de las <b>{{ \App\Models\SincronizacionCorrida::horaProgramada() }}</b> sigue programada; esto la adelanta.',
                        icon: 'warning',
                        confirmButtonText: 'Sincronizar y escribir',
                        confirmButtonColor: '#E11D2E',
                    } : {
                        title: '¿Sincronizar ahora?',
                        html: 'La corrida de las <b>{{ \App\Models\SincronizacionCorrida::horaProgramada() }}</b> sigue programada; esto la adelanta.<br>'
                            + 'Tarda menos de un minuto y está en <b>solo lectura</b>: '
                            + 'no escribe nada en Mercado Libre.',
                        icon: 'question',
                        confirmButtonText: 'Sincronizar',
                    })).then(function (resultado) {
                        if (!resultado.isConfirmed) {
                            return;
                        }

                        // No se puede cerrar: si alguien recarga a mitad, la corrida sigue en
                        // el servidor y un segundo clic chocaría con ella.
                        Swal.fire({
                            title: 'Sincronizando…',
                            text: 'Consultando el ERP y Mercado Libre. No cierres esta ventana.',
                            allowOutsideClick: false,
                            allowEscapeKey: false,
                            showConfirmButton: false,
                            didOpen: function () {
                                Swal.showLoading();
                            },
                        });

                        form.dataset.confirmado = '1';
                        form.submit();
                    });
                });
            })();
        </script>
    @endcan
@endsection
