<div class="space-y-6">
    <div>
        <h1 class="text-xl font-semibold text-zinc-900 dark:text-white">
            Fletes por empaque
        </h1>
        <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">
            Compare el flete oficial del pedido con la prueba por unidades de envío.
            Los valores de la prueba son informativos.
        </p>
    </div>

    <form wire:submit.prevent="buscar"
          class="space-y-4 rounded-xl border border-zinc-200 bg-white p-5 shadow-sm dark:border-zinc-800 dark:bg-zinc-950">
        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
            <div class="md:col-span-2">
                <label for="flete-busqueda" class="mb-2 block text-sm font-medium text-zinc-700 dark:text-zinc-200">
                    Buscar pedido, cliente, asesor o destino
                </label>
                <input id="flete-busqueda" type="search" wire:model="busqueda" maxlength="150"
                       placeholder="Pedido SIESA, ID, orden de compra, NIT, cliente, asesor, ciudad…"
                       class="w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 dark:border-zinc-700 dark:bg-zinc-900 dark:text-white">
            </div>
            <div>
                <label for="flete-inicio" class="mb-2 block text-sm font-medium text-zinc-700 dark:text-zinc-200">Desde</label>
                <input id="flete-inicio" type="date" wire:model="fechaInicial"
                       class="w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 dark:border-zinc-700 dark:bg-zinc-900 dark:text-white">
            </div>
            <div>
                <label for="flete-fin" class="mb-2 block text-sm font-medium text-zinc-700 dark:text-zinc-200">Hasta</label>
                <input id="flete-fin" type="date" wire:model="fechaFinal"
                       class="w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 dark:border-zinc-700 dark:bg-zinc-900 dark:text-white">
            </div>
            <div>
                <label for="flete-ayuda" class="mb-2 block text-sm font-medium text-zinc-700 dark:text-zinc-200">Ayuda de flete</label>
                <select id="flete-ayuda" wire:model="ayuda"
                        class="w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 dark:border-zinc-700 dark:bg-zinc-900 dark:text-white">
                    <option value="todos">Todos</option>
                    <option value="si">Con ayuda</option>
                    <option value="no">Sin ayuda</option>
                </select>
            </div>
            <div>
                <label for="flete-pagina" class="mb-2 block text-sm font-medium text-zinc-700 dark:text-zinc-200">Registros por página</label>
                <select id="flete-pagina" wire:model="porPagina"
                        class="w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 dark:border-zinc-700 dark:bg-zinc-900 dark:text-white">
                    @foreach ([25, 50, 100, 250] as $cantidad)
                        <option value="{{ $cantidad }}">{{ $cantidad }}</option>
                    @endforeach
                </select>
            </div>
            <div class="flex flex-wrap items-end gap-3 md:col-span-2">
                <button type="submit" wire:loading.attr="disabled"
                        class="rounded-lg bg-zinc-900 px-5 py-2 text-sm font-medium text-white disabled:opacity-50 dark:bg-white dark:text-zinc-900">
                    Buscar
                </button>
                <button type="button" wire:click="limpiar" wire:loading.attr="disabled"
                        class="rounded-lg border border-zinc-300 px-5 py-2 text-sm text-zinc-700 disabled:opacity-50 dark:border-zinc-700 dark:text-zinc-200">
                    Limpiar filtros
                </button>
                <span wire:loading class="text-sm text-zinc-500">Consultando…</span>
            </div>
        </div>
        <p class="text-xs text-zinc-500 dark:text-zinc-400">
            Fechas del pedido. Al ingresar se consulta el mes actual; limpiar muestra todas las fechas.
            Solo aparecen pedidos con un registro de flete por empaque guardado.
        </p>
        @if ($errors->any())
            <div role="alert" class="rounded-lg bg-rose-50 p-3 text-sm text-rose-700">
                {{ $errors->first() }}
            </div>
        @endif
    </form>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
        <div class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-950">
            <p class="text-xs text-zinc-500 dark:text-zinc-400">Pedidos / unidades de envío</p>
            <p class="mt-2 text-xl font-semibold text-zinc-900 dark:text-white">
                {{ number_format((float) $resumen->registros, 0, ',', '.') }} /
                {{ number_format((float) $resumen->unidades, 0, ',', '.') }}
            </p>
        </div>
        <div class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-950">
            <p class="text-xs text-zinc-500 dark:text-zinc-400">Flete oficial</p>
            <p class="mt-2 text-xl font-semibold text-zinc-900 dark:text-white">$ {{ number_format((float) $resumen->oficial, 2, ',', '.') }}</p>
        </div>
        <div class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-950">
            <p class="text-xs text-zinc-500 dark:text-zinc-400">Prueba por empaque</p>
            <p class="mt-2 text-xl font-semibold text-zinc-900 dark:text-white">$ {{ number_format((float) $resumen->prueba, 2, ',', '.') }}</p>
        </div>
        <div class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-950">
            <p class="text-xs text-zinc-500 dark:text-zinc-400">Prueba sin ayuda</p>
            <p class="mt-2 text-xl font-semibold text-zinc-900 dark:text-white">$ {{ number_format((float) $resumen->sin_ayuda, 2, ',', '.') }}</p>
        </div>
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 dark:border-emerald-900 dark:bg-zinc-950">
            <p class="text-xs text-emerald-700 dark:text-emerald-400">Ayuda calculada</p>
            <p class="mt-2 text-xl font-semibold text-emerald-700 dark:text-emerald-400">$ {{ number_format((float) $resumen->ayuda, 2, ',', '.') }}</p>
        </div>
    </div>

    <section class="overflow-hidden rounded-xl border border-zinc-200 bg-white shadow-sm dark:border-zinc-800 dark:bg-zinc-950">
        <div class="border-b border-zinc-200 p-4 dark:border-zinc-800">
            <h2 class="font-semibold text-zinc-900 dark:text-white">Registros de flete</h2>
            <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                Unidades = total de cajas o líos. El cobro indicado por el porcentaje corresponde a la prueba.
                Los totales superiores incluyen todos los resultados filtrados.
            </p>
        </div>
        <div class="overflow-x-auto" wire:loading.class="opacity-50">
            <table class="w-full whitespace-nowrap text-left text-sm">
                <thead class="bg-zinc-50 text-xs uppercase text-zinc-500 dark:bg-zinc-900 dark:text-zinc-400">
                    <tr>
                        <th class="px-4 py-3">Fecha / pedido</th>
                        <th class="px-4 py-3">Cliente / asesor</th>
                        <th class="px-4 py-3">Destino</th>
                        <th class="px-4 py-3 text-right">Mínimo por unidad</th>
                        <th class="px-4 py-3 text-right">Unidades</th>
                        <th class="px-4 py-3">Ayuda / cobro</th>
                        <th class="px-4 py-3 text-right">Sin ayuda</th>
                        <th class="px-4 py-3 text-right">Prueba a cobrar</th>
                        <th class="px-4 py-3 text-right">Flete oficial</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-100 text-zinc-700 dark:divide-zinc-800 dark:text-zinc-200">
                    @forelse ($registros as $fila)
                        @php
                            $unidades = (int) $fila->cajas + (int) $fila->lios;
                            $nota = trim((string) $fila->documento_siesa);
                            $tieneDocumento = preg_match('/^[A-Za-z0-9]+-\d+$/', $nota) === 1;
                        @endphp
                        <tr wire:key="flete-empaque-{{ $fila->id }}" class="hover:bg-zinc-50 dark:hover:bg-zinc-900">
                            <td class="px-4 py-3 align-top">
                                <div>{{ $fila->fecha_pedido ? \Carbon\Carbon::parse($fila->fecha_pedido)->format('d/m/Y H:i') : 'Sin fecha' }}</div>
                                <div class="mt-1 font-semibold">{{ $tieneDocumento ? $nota : 'Sin número SIESA' }}</div>
                                @if (!$tieneDocumento && $nota !== '')
                                    <div class="mt-1 max-w-xs whitespace-normal text-xs text-zinc-500">{{ $nota }}</div>
                                @endif
                                @can('Administrar pedidos')
                                    <a href="{{ route('admin.pedidos.detalle', $fila->pedido_id) }}" wire:navigate
                                       class="mt-1 inline-block text-xs text-blue-600 underline dark:text-blue-400">
                                        Ver pedido #{{ $fila->pedido_id }}
                                    </a>
                                @else
                                    <div class="mt-1 text-xs text-zinc-500">Pedido #{{ $fila->pedido_id }}</div>
                                @endcan
                                <div class="mt-1 text-xs text-zinc-500">OC: {{ $fila->orden_compra }}</div>
                            </td>
                            <td class="px-4 py-3 align-top">
                                <div class="max-w-xs whitespace-normal font-medium">{{ $fila->razon_social }}</div>
                                <div class="mt-1 text-xs text-zinc-500">NIT: {{ $fila->nit }}</div>
                                <div class="mt-2 max-w-xs whitespace-normal text-xs">{{ $fila->codigo_asesor }} · {{ $fila->nombre_asesor }}</div>
                            </td>
                            <td class="px-4 py-3 align-top">
                                <div>{{ $fila->ciudad }}</div>
                                <div class="mt-1 text-xs text-zinc-500">{{ $fila->departamento }}</div>
                            </td>
                            <td class="px-4 py-3 text-right align-top">$ {{ number_format((float) $fila->valor_minimo, 2, ',', '.') }}</td>
                            <td class="px-4 py-3 text-right align-top font-semibold">{{ number_format($unidades, 0, ',', '.') }}</td>
                            <td class="px-4 py-3 align-top">
                                @if ($fila->aplica_ayuda_flete)
                                    <span class="rounded-full bg-emerald-100 px-2 py-1 text-xs text-emerald-800">Con ayuda</span>
                                @else
                                    <span class="rounded-full bg-zinc-100 px-2 py-1 text-xs text-zinc-700">Sin ayuda</span>
                                @endif
                                <div class="mt-2 text-xs">Cobro: {{ number_format((float) $fila->porcentaje_cobrado, 2, ',', '.') }} %</div>
                            </td>
                            <td class="px-4 py-3 text-right align-top">$ {{ number_format((float) $fila->valor_sin_ayuda, 2, ',', '.') }}</td>
                            <td class="px-4 py-3 text-right align-top font-semibold">$ {{ number_format((float) $fila->valor_con_ayuda, 2, ',', '.') }}</td>
                            <td class="px-4 py-3 text-right align-top">$ {{ number_format((float) $fila->flete_oficial, 2, ',', '.') }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="px-4 py-10 text-center text-zinc-500 dark:text-zinc-400">
                                No hay registros de flete por empaque para estos filtros.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-zinc-200 p-4 dark:border-zinc-800">{{ $registros->links() }}</div>
    </section>
</div>
