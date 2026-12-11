<div class="space-y-6 p-4 sm:p-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-xl font-semibold">Seguimiento mensual del rutero</h1>
        <a href="{{ route('rutero.planes') }}" wire:navigate class="rounded-lg border px-3 py-2 text-sm font-semibold">
            Volver a planes
        </a>
    </div>

    <form wire:submit="consultar" class="flex flex-wrap items-start gap-4 rounded-lg border p-4">
        <div class="w-full sm:w-auto">
            <label for="seguimiento-mes" class="mb-1 block text-sm font-medium">Mes</label>
            <input id="seguimiento-mes" type="month" wire:model="mes" required
                max="{{ now('America/Bogota')->format('Y-m') }}"
                class="w-full rounded-lg border px-3 py-2 dark:bg-zinc-900">
            @error('mes') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
        </div>

        <div class="w-full sm:w-auto">
            <label for="seguimiento-asesor" class="mb-1 block text-sm font-medium">Asesor</label>
            <select id="seguimiento-asesor" wire:model="asesorId" required
                class="w-full rounded-lg border px-3 py-2 dark:bg-zinc-900">
                <option value="">Seleccione un asesor</option>
                @foreach ($asesores as $opcion)
                    <option value="{{ $opcion->id }}">{{ $opcion->codigo_asesor }} · {{ $opcion->name }}</option>
                @endforeach
            </select>
            @error('asesorId') <p class="mt-1 text-sm text-red-700">{{ $message }}</p> @enderror
        </div>

        <button type="submit" wire:loading.attr="disabled" wire:target="consultar"
            @disabled($asesores->isEmpty())
            class="rounded-lg bg-red-700 px-4 py-2 font-semibold text-white disabled:opacity-50 sm:mt-6">
            <span wire:loading.remove wire:target="consultar">Consultar</span>
            <span wire:loading wire:target="consultar">Consultando…</span>
        </button>
    </form>

    @if ($asesores->isEmpty())
        <p class="text-sm">No tiene asesores disponibles para consultar.</p>
    @endif

    @if ($errorConsulta)
        <p role="alert" class="rounded-lg border border-red-200 p-4 text-sm text-red-700">{{ $errorConsulta }}</p>
    @endif

    @if ($resultado && $asesor && ($fila = $resultado['resumen'][0] ?? null))
        @php
            [$codigo, $estado, $programados, $enFecha, $otraFecha, $cumplimiento, $ejecucion, $pendientes] = $fila;
        @endphp

        <div class="space-y-4" wire:loading.remove wire:target="consultar">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="font-semibold">{{ $codigo }} · {{ $asesor->name }}</h2>
                    <p class="text-sm">Mes {{ $mesConsultado }} · Corte {{ $resultado['corte'] }}</p>
                </div>
                <span class="rounded-full border px-3 py-1 text-sm font-medium">
                    {{ ucfirst(str_replace('_', ' ', $estado)) }}
                </span>
            </div>

            @if ($estado === 'borrador' || $estado === 'en_revision' || $estado === 'devuelto')
                <p class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-2 text-sm text-amber-900">
                    Resultados preliminares del plan.
                </p>
            @endif

            <dl class="grid grid-cols-2 gap-3 lg:grid-cols-3 xl:grid-cols-6">
                @foreach ([
                    ['Programaciones al corte', $programados],
                    ['Cubiertas en fecha', $enFecha],
                    ['Ejecutadas en otra fecha', $otraFecha],
                    ['Cumplimiento en fecha', $cumplimiento],
                    ['Ejecución mensual', $ejecucion],
                    ['Registros por verificar', $pendientes],
                ] as [$etiqueta, $valor])
                    <div class="rounded-lg border p-3">
                        <dt class="text-sm">{{ $etiqueta }}</dt>
                        <dd class="mt-1 text-xl font-bold tabular-nums">{{ $valor }}</dd>
                    </div>
                @endforeach
            </dl>

            <div class="overflow-x-auto rounded-lg border">
                <table class="w-full text-left text-sm">
                    <thead class="bg-zinc-50 dark:bg-zinc-900">
                        <tr>
                            <th scope="col" class="px-3 py-2">Municipio</th>
                            <th scope="col" class="px-3 py-2">Programado</th>
                            <th scope="col" class="px-3 py-2">Ejecutado</th>
                            <th scope="col" class="px-3 py-2">Diferencia (días)</th>
                            <th scope="col" class="px-3 py-2">Registros</th>
                            <th scope="col" class="px-3 py-2">Resultado</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        @forelse ($resultado['detalle'] as [$codigoFila, $fechaPlan, $fechaEjecucion, $municipio, $departamento, $dias, $cantidad, $situacion])
                            <tr>
                                <td class="px-3 py-2">{{ $municipio }} <span class="block text-xs">{{ $departamento }}</span></td>
                                <td class="whitespace-nowrap px-3 py-2">{{ $fechaPlan }}</td>
                                <td class="whitespace-nowrap px-3 py-2">{{ $fechaEjecucion }}</td>
                                <td class="px-3 py-2 tabular-nums">{{ is_int($dias) && $dias > 0 ? '+' . $dias : $dias }}</td>
                                <td class="px-3 py-2 tabular-nums">{{ $cantidad }}</td>
                                <td class="px-3 py-2">
                                    <span @class([
                                        'inline-flex rounded-full border px-2 py-1 text-xs font-medium',
                                        'border-green-300 text-green-800 dark:text-green-300' => $situacion === 'Cumplido en fecha',
                                        'border-amber-300 text-amber-800 dark:text-amber-300' => $situacion === 'Ejecutado en otra fecha',
                                        'border-red-200 text-red-800 dark:text-red-300' => $situacion === 'Sin actividad identificada',
                                    ])>{{ $situacion }}</span>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-3 py-5 text-center">Sin programación ni actividad identificada en el periodo.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</div>
