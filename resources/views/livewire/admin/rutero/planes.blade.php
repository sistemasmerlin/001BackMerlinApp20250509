<div class="space-y-6 p-4 sm:p-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div class="flex flex-wrap items-center gap-3">
            <h1 class="text-xl font-semibold">Planes de ruta</h1>
            @if (\Illuminate\Support\Facades\Route::has('rutero.seguimiento'))
                <a href="{{ route('rutero.seguimiento') }}" wire:navigate
                    class="rounded-lg border px-3 py-2 text-sm font-semibold">
                    Seguimiento mensual
                </a>
            @endif
        </div>

        <div>
            <label for="mes-rutero" class="mb-1 block text-sm font-medium">
                Mes del plan
            </label>

            <input id="mes-rutero" type="month" wire:model.live="mes"
                class="rounded-lg border px-3 py-2 dark:bg-zinc-900">
        </div>
    </div>

    @if ($mensaje)
        <div role="status" class="rounded-lg border border-green-300 bg-green-50 p-4 font-medium text-green-800">
            {{ $mensaje }}
        </div>
    @endif

    @error('edicion')
        <p role="alert" class="text-sm font-semibold text-red-700">{{ $message }}</p>
    @enderror

    <div class="overflow-x-auto rounded-lg border">
        <table class="w-full text-left text-sm">
            <thead class="bg-zinc-50 dark:bg-zinc-900">
                <tr>
                    <th class="px-4 py-3">Asesor</th>
                    <th class="px-4 py-3">Estado</th>
                    <th class="px-4 py-3">Días programados</th>
                    <th class="px-4 py-3">Códigos de ciudad</th>
                    <th class="px-4 py-3">Visitas programadas</th>
                    <th class="px-4 py-3"><span class="sr-only">Acciones</span></th>
                </tr>
            </thead>

            <tbody class="divide-y">
                @forelse ($planes as $fila)
                    <tr wire:key="plan-rutero-{{ $fila->id }}">
                        <td class="px-4 py-3">
                            <span class="font-medium">{{ $fila->asesor }}</span>
                            <span class="block text-xs">{{ $fila->codigo_asesor }}</span>
                        </td>
                        <td class="px-4 py-3">
                            <span @class([
                                'inline-flex rounded-full px-3 py-1 text-xs font-semibold',
                                'bg-blue-100 text-blue-800' => $fila->estado === 'borrador',
                                'bg-amber-100 text-amber-800' => $fila->estado === 'en_revision',
                                'bg-green-100 text-green-800' => $fila->estado === 'aprobado',
                                'bg-red-100 text-red-800' => $fila->estado === 'devuelto',
                            ])>
                                {{ ucfirst(str_replace('_', ' ', $fila->estado)) }}
                            </span>
                        </td>
                        <td class="px-4 py-3">{{ $fila->dias_programados }}</td>
                        <td class="px-4 py-3 tabular-nums">
                            {{ $codigosCiudades->get($fila->id, '—') }}
                        </td>
                        <td class="px-4 py-3">{{ $fila->visitas_programadas }}</td>
                        <td class="px-4 py-3">
                            <button type="button" wire:click="abrirPlan({{ $fila->id }})"
                                wire:loading.attr="disabled" class="rounded-lg border px-3 py-1.5 font-medium">
                                Ver ruta
                            </button>
                            <button type="button" wire:click="descargarPdf({{ $fila->id }})"
                                wire:loading.attr="disabled"
                                class="mt-1 rounded-lg border border-red-700 px-3 py-1.5 font-semibold text-red-700 hover:bg-red-50">
                                <span wire:loading.remove wire:target="descargarPdf({{ $fila->id }})">PDF</span>
                                <span wire:loading wire:target="descargarPdf({{ $fila->id }})">Generando...</span>
                            </button>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-4 py-6 text-center">
                            No hay planes disponibles para este mes.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $planes->links() }}

    @if ($plan)
        <section class="space-y-4 rounded-lg border p-4" wire:key="detalle-ruta-{{ $plan->id }}">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <h2 class="font-semibold">{{ $plan->asesor }}</h2>
                    <p class="text-sm">Plan de {{ $mes }}</p>
                </div>

                <button type="button" wire:click="cerrarPlan" class="rounded-lg border px-3 py-1.5 text-sm">
                    Cerrar detalle
                </button>
            </div>


            <div class="rounded-lg border p-4">
                <div class="flex flex-wrap items-center justify-between gap-4">

                    <div>
                        <p class="text-xs font-semibold uppercase">
                            Estado del rutero
                        </p>

                        <p class="mt-1 text-lg font-bold">
                            {{ ucfirst(str_replace('_', ' ', $plan->estado)) }}
                        </p>

                        @if ($plan->enviado_revision_at)
                            <p class="mt-1 text-sm">
                                Enviado a revisión:
                                {{ \Carbon\Carbon::parse($plan->enviado_revision_at)->format('d/m/Y H:i') }}
                            </p>
                        @endif

                        @if ($plan->aprobado_at)
                            <p class="mt-1 text-sm text-green-700">
                                Aprobado el:
                                {{ \Carbon\Carbon::parse($plan->aprobado_at)->format('d/m/Y H:i') }}
                            </p>

                            <p class="text-sm text-green-700">
                                Aprobado por:
                                {{ $plan->nombre_aprobador ?? 'Usuario no disponible' }}
                            </p>
                        @endif
                    </div>

                    @if ($this->puedeAprobar() && $plan->estado === 'en_revision')
                        <button type="button" wire:click="aprobarPlan({{ $plan->id }})"
                            wire:confirm="¿Está seguro de aprobar este rutero comercial?" wire:loading.attr="disabled"
                            wire:target="aprobarPlan"
                            class="rounded-lg bg-green-700 px-5 py-2.5
                           font-semibold text-white hover:bg-green-800
                           disabled:opacity-50">

                            <span wire:loading.remove wire:target="aprobarPlan">
                                Aprobar ruta
                            </span>

                            <span wire:loading wire:target="aprobarPlan">
                                Aprobando...
                            </span>
                        </button>
                    @endif

                </div>

                @error('aprobacion')
                    <p class="mt-3 text-sm font-medium text-red-700">
                        {{ $message }}
                    </p>
                @enderror
            </div>

            @if ($this->puedeAprobar() && $plan->estado === 'en_revision')
                <section class="space-y-4 rounded-xl border border-red-200 p-5">
                    <div>
                        <h3 class="text-lg font-bold text-red-700">Agregar visita comercial</h3>
                        <p class="text-sm">Seleccione una fecha habilitada y consulte el cliente de este asesor por NIT.</p>
                    </div>
                    <div class="grid gap-4 md:grid-cols-2">
                        <div>
                            <label for="fecha-visita-rutero" class="mb-1 block text-sm font-semibold">Fecha de visita</label>
                            <select id="fecha-visita-rutero" wire:model="fechaVisita"
                                class="w-full rounded-lg border px-3 py-2 dark:bg-zinc-900">
                                <option value="">Seleccione una fecha</option>
                                @foreach ($fechasDisponibles as $fecha)
                                    <option value="{{ $fecha }}">
                                        {{ \Carbon\CarbonImmutable::parse($fecha)->locale('es')->isoFormat('dddd D [de] MMMM') }}
                                    </option>
                                @endforeach
                            </select>
                            @error('fechaVisita')
                                <p class="text-sm text-red-700">{{ $message }}</p>
                            @enderror
                        </div>
                        <form wire:submit="buscarPuntos">
                            <label for="nit-busqueda-rutero" class="mb-1 block text-sm font-semibold">NIT del cliente</label>
                            <div class="flex gap-2">
                                <input id="nit-busqueda-rutero" type="text" wire:model="nitBusqueda"
                                    placeholder="Ingrese NIT" maxlength="32"
                                    class="min-w-0 flex-1 rounded-lg border px-3 py-2 dark:bg-zinc-900">
                                <button type="submit" wire:loading.attr="disabled"
                                    class="rounded-lg bg-red-700 px-4 py-2 font-semibold text-white">
                                    <span wire:loading.remove wire:target="buscarPuntos">Buscar</span>
                                    <span wire:loading wire:target="buscarPuntos">Buscando...</span>
                                </button>
                            </div>
                        </form>
                    </div>
                    @error('nitBusqueda')
                        <p class="text-sm text-red-700">{{ $message }}</p>
                    @enderror
                    @if (!empty($puntosEncontrados))
                        <div class="space-y-3">
                            <h4 class="font-semibold">Puntos de envío disponibles</h4>
                            @foreach ($puntosEncontrados as $indice => $punto)
                                <label wire:key="punto-encontrado-{{ $plan->id }}-{{ $punto['nit'] }}-{{ $indice }}"
                                    class="flex cursor-pointer items-start gap-3 rounded-lg border p-3">
                                    <input type="radio" wire:model="puntoSeleccionado" value="{{ $indice }}" class="mt-1">
                                    <div>
                                        <p class="font-bold text-red-700">{{ $punto['razon_social'] }}</p>
                                        <p class="text-sm">NIT: {{ $punto['nit'] }}</p>
                                        <p class="text-sm">Sucursal: {{ $punto['id_sucursal'] }} · Punto: {{ $punto['punto_envio_id'] }}</p>
                                        <p class="text-sm">{{ $punto['codigo_departamento'] }}-{{ $punto['codigo_ciudad'] }} · {{ $punto['ciudad'] }} · {{ $punto['departamento'] }}</p>
                                        <p class="text-sm">{{ $punto['direccion'] ?: 'Sin dirección registrada' }}</p>
                                    </div>
                                </label>
                            @endforeach
                            @error('puntoSeleccionado')
                                <p class="text-sm text-red-700">{{ $message }}</p>
                            @enderror
                            <button type="button" wire:click="agregarVisita" wire:loading.attr="disabled"
                                class="rounded-lg bg-red-700 px-5 py-2.5 font-semibold text-white">
                                <span wire:loading.remove wire:target="agregarVisita">Agregar a la ruta</span>
                                <span wire:loading wire:target="agregarVisita">Guardando...</span>
                            </button>
                        </div>
                    @endif
                </section>
            @endif

            @forelse ($dias as $fecha => $ciudades)
                <details class="rounded-lg border p-3" wire:key="dia-ruta-{{ $fecha }}">
                    <summary class="cursor-pointer font-medium">
                        {{ \Carbon\CarbonImmutable::parse($fecha)->locale('es')->isoFormat('dddd D [de] MMMM') }}
                        · {{ $ciudades->count() }} {{ $ciudades->count() === 1 ? 'ciudad' : 'ciudades' }}
                    </summary>

                    @foreach ($ciudades as $ciudadId => $filas)
                        @php
                            $ciudad = $filas->first();
                            $paradas = $filas->whereNotNull('parada_id');
                        @endphp

                        <div class="mt-4" wire:key="ciudad-ruta-{{ $ciudadId }}">
                            <h3 class="font-semibold">
                                @if ($ciudad->codigo_departamento && $ciudad->codigo_ciudad)
                                    {{ $ciudad->codigo_departamento }}-{{ $ciudad->codigo_ciudad }} ·
                                @endif
                                {{ $ciudad->ciudad }} · {{ $ciudad->departamento }}
                            </h3>

                            <ul class="mt-1 divide-y">
                                @forelse ($paradas as $parada)
                                    <li class="py-2 text-sm">
                                        <strong>{{ $parada->razon_social }}</strong>
                                        <p>
                                            NIT {{ $parada->nit }}
                                            · Sucursal {{ $parada->id_sucursal }}
                                            · Punto {{ $parada->punto_envio_id }}
                                        </p>
                                        <p>{{ $parada->direccion ?: 'Sin dirección registrada' }}</p>
                                        @if ($this->puedeAprobar() && $plan->estado === 'en_revision')
                                            <button type="button" wire:click="retirarVisita({{ $parada->parada_id }})"
                                                wire:confirm="¿Retirar esta visita de la programación?"
                                                wire:loading.attr="disabled"
                                                class="mt-2 rounded-md border border-red-300 px-3 py-1 text-xs font-semibold text-red-700">
                                                Retirar visita
                                            </button>
                                        @endif
                                    </li>
                                @empty
                                    <li class="py-2 text-sm">Ciudad programada sin visitas seleccionadas.</li>
                                @endforelse
                            </ul>
                        </div>
                    @endforeach
                </details>
                @empty
                    <p class="text-sm">Este plan todavía no tiene ciudades programadas.</p>
                @endforelse

                <section class="space-y-4 rounded-xl border p-4">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <h3 class="text-lg font-bold text-red-700">Presupuesto de gastos</h3>
                        <div class="rounded-lg bg-red-700 px-5 py-3 text-white">
                            <p class="text-xs">TOTAL ESTIMADO</p>
                            <p class="text-xl font-bold">${{ number_format($resumenGastos['total_mes'], 2, ',', '.') }} COP</p>
                        </div>
                    </div>
                    <dl class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <dt class="text-sm">Gastos estimados de las semanas</dt>
                            <dd class="font-semibold">${{ number_format($resumenGastos['gastos_estimados'], 0, ',', '.') }} COP</dd>
                        </div>
                        <div>
                            <dt class="text-sm">Viáticos asignados</dt>
                            <dd class="font-semibold">${{ number_format($resumenGastos['viaticos_asignados'], 2, ',', '.') }} COP</dd>
                        </div>
                    </dl>
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead>
                                <tr class="border-b text-left">
                                    <th class="p-3">Concepto</th>
                                    <th class="p-3 text-right">Valor</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y">
                                @foreach ([
                                    'hospedaje' => 'Hospedaje',
                                    'alimentacion' => 'Alimentación',
                                    'transporte_intermunicipal' => 'Transporte intermunicipal',
                                    'transporte_urbano_combustible' => 'Transporte urbano / combustible',
                                ] as $campo => $nombre)
                                    <tr>
                                        <td class="p-3">{{ $nombre }}</td>
                                        <td class="p-3 text-right font-semibold">${{ number_format($gastos->sum($campo), 0, ',', '.') }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @php
                        $semanasGastos = $gastos->filter(fn ($dia) => $dia['total'] > 0)
                            ->groupBy(fn ($dia) => \Carbon\CarbonImmutable::parse($dia['fecha'])->startOfWeek(\Carbon\CarbonInterface::MONDAY)->toDateString());
                    @endphp
                    @if ($semanasGastos->isNotEmpty())
                        <h4 class="font-semibold">Gastos por semana</h4>
                        <div class="space-y-2">
                            @foreach ($semanasGastos as $lunes => $diasGasto)
                                <details class="rounded-lg border p-3" wire:key="gasto-semana-{{ $plan->id }}-{{ $lunes }}">
                                    <summary class="cursor-pointer font-medium">
                                        Semana del {{ \Carbon\CarbonImmutable::parse($lunes)->format('d/m/Y') }}
                                        · ${{ number_format($diasGasto->sum('total'), 0, ',', '.') }}
                                    </summary>
                                    <div class="mt-2 overflow-x-auto">
                                        <table class="w-full text-sm">
                                            <thead>
                                                <tr class="border-b text-left">
                                                    <th class="p-2">Fecha</th>
                                                    <th class="p-2 text-right">Hospedaje</th>
                                                    <th class="p-2 text-right">Alimentación</th>
                                                    <th class="p-2 text-right">Intermunicipal</th>
                                                    <th class="p-2 text-right">Urbano / combustible</th>
                                                    <th class="p-2 text-right">Total</th>
                                                </tr>
                                            </thead>
                                            <tbody class="divide-y">
                                                @foreach ($diasGasto as $gasto)
                                                    <tr>
                                                        <td class="p-2">{{ \Carbon\CarbonImmutable::parse($gasto['fecha'])->format('d/m') }}</td>
                                                        @foreach (['hospedaje', 'alimentacion', 'transporte_intermunicipal', 'transporte_urbano_combustible', 'total'] as $campo)
                                                            <td class="whitespace-nowrap p-2 text-right">${{ number_format($gasto[$campo], 0, ',', '.') }}</td>
                                                        @endforeach
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                </details>
                            @endforeach
                        </div>
                    @endif
                    <button type="button" wire:click="descargarPdf({{ $plan->id }})" wire:loading.attr="disabled"
                        class="rounded-lg border border-red-700 px-5 py-2 font-semibold text-red-700">
                        Descargar rutero completo en PDF
                    </button>
                </section>
            </section>
        @endif


    </div>
