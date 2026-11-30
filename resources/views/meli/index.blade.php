{{-- Estado de la conexión con Mercado Libre.
     Vista de reporte: tono neutro, sin chips de color, datos técnicos en mono.
     Lo que sí lleva color es la alerta de cuenta caída, porque ahí hay una
     acción que tomar y no es un dato más de la tabla. --}}


@section('title', 'Mercado Libre')

@section('contenido')
    @php
        $caidas = $cuentas->reject(fn ($cuenta) => $cuenta->estaActiva());
    @endphp

    <div class="aa-head-row">
        <div>
            <div class="aa-eyebrow">MERCADO LIBRE / CONEXIÓN</div>
            <h1 class="aa-h1">Conexión.</h1>
            <p class="aa-lead">Cuentas de Mercado Libre autorizadas para operar desde Merlin.</p>
        </div>

        @can('meli.conectar')
            @if ($credencialesListas)
                <a href="{{ route('meli.conectar') }}" class="aa-btn primary">
                    {{ $cuentas->isEmpty() ? 'Conectar cuenta' : 'Conectar otra cuenta' }}
                </a>
            @else
                <span class="aa-btn ghost">Conectar cuenta</span>
            @endif
        @endcan
    </div>

    @unless ($credencialesListas)
        <div class="aa-alert warn" style="margin-bottom:24px;">
            Faltan credenciales en el <span class="mono">.env</span>:
            <span class="mono">MELI_APP_ID</span>, <span class="mono">MELI_SECRET_KEY</span> y
            <span class="mono">MELI_REDIRECT_URI</span>. Sin ellas no se puede iniciar la
            autorización.
        </div>
    @endunless

    @if ($caidas->isNotEmpty())
        <div class="aa-alert error" style="margin-bottom:24px;">
            {{ $caidas->count() }} cuenta(s) dejaron de operar y necesitan que alguien vuelva a
            autorizarlas. Mercado Libre revoca credenciales sin avisar: cambio de contraseña del
            vendedor, desvinculación de dispositivos o cuatro meses sin uso.
        </div>
    @endif

    @if ($cuentas->isEmpty())
        <div class="aa-empty">
            <span class="dot"></span>
            <span class="dot" style="background:var(--yellow);"></span>
            <span class="dot" style="background:var(--red);"></span>
            <div class="title">Sin cuentas conectadas</div>
            <div class="sub">
                Autoriza una cuenta para que Merlin pueda leer y actualizar sus publicaciones.
            </div>
        </div>
    @else
        <div class="aa-table-wrap">
            <table class="aa-table">
                <thead>
                    <tr>
                        <th>Vendedor</th>
                        <th>Seller ID</th>
                        <th>Estado</th>
                        <th>Token vence</th>
                        <th>Última sincronización</th>
                        <th>Autorizó</th>
                        <th class="col-accion">Acción</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($cuentas as $cuenta)
                        <tr>
                            <td>{{ $cuenta->nickname ?? '—' }}</td>
                            <td class="mono" style="font-weight:600;">{{ $cuenta->seller_id }}</td>
                            <td style="font-size:13px; color:var(--ink-soft);">
                                @switch($cuenta->estado)
                                    @case(\App\Models\MeliCuenta::ESTADO_ACTIVA)
                                        activa
                                        @break
                                    @case(\App\Models\MeliCuenta::ESTADO_REQUIERE_REAUTORIZACION)
                                        requiere reautorización
                                        @break
                                    @case(\App\Models\MeliCuenta::ESTADO_REVOCADA)
                                        revocada
                                        @break
                                    @default
                                        {{ $cuenta->estado }}
                                @endswitch

                                @if ($cuenta->ultimo_error)
                                    <div style="font-size:12px; color:var(--muted); margin-top:2px;">
                                        {{ $cuenta->ultimo_error }}
                                    </div>
                                @endif
                            </td>
                            <td class="mono" style="font-size:12.5px;">
                                {{-- cambio --- 01/10/2026: ->local() muestra en hora de Colombia; la fecha se guarda en UTC y salía 5 horas adelantada --}}
                                {{ $cuenta->expires_at->local()->format('d/m/Y H:i') }}
                                @if ($cuenta->necesitaRefresco())
                                    <div style="font-size:12px; color:var(--muted); margin-top:2px;">
                                        se refresca en la próxima llamada
                                    </div>
                                @endif
                            </td>
                            <td style="font-size:12px; color:var(--muted);">
                                {{-- cambio --- 01/10/2026: ->local() muestra en hora de Colombia; la fecha se guarda en UTC y salía 5 horas adelantada --}}
                                {{ $cuenta->ultima_sincronizacion_at?->local()->format('d/m/Y H:i') ?? 'nunca' }}
                            </td>
                            <td style="font-size:12px; color:var(--muted);">
                                {{ $cuenta->conectadoPor?->name ?? '—' }}
                            </td>
                            <td class="col-accion">
                                @can('meli.conectar')
                                    @if ($credencialesListas)
                                        <a href="{{ route('meli.conectar') }}" class="aa-btn sm">
                                            Reautorizar
                                        </a>
                                    @endif
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endsection
