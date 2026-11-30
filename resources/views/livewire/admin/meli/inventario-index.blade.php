<div class="space-y-6">

    {{-- ============================================================
        ENCABEZADO
    ============================================================ --}}

    <div class="flex flex-col gap-4
                sm:flex-row sm:items-center sm:justify-between">

        <div>

            <p class="mb-1 text-xs font-medium uppercase
                      tracking-wider text-zinc-600
                      dark:text-zinc-400">

                Tecnología / Mercado Libre / Reportes

            </p>

            <h1 class="text-xl font-semibold
                       text-zinc-900 dark:text-white">

                Inventario Mercado Libre

            </h1>

            <p class="mt-1 text-sm text-zinc-600
                      dark:text-zinc-400">

                Consulta de existencias y precios entre
                Merlin y Mercado Libre, referencia por referencia.

            </p>

        </div>

        <button
            type="button"
            wire:click="actualizar"
            wire:loading.attr="disabled"
            wire:target="actualizar"
            class="inline-flex items-center justify-center gap-2
                   rounded-lg border border-zinc-200
                   px-4 py-2 text-sm font-medium
                   text-zinc-700 hover:bg-zinc-50
                   disabled:opacity-60
                   dark:border-zinc-800
                   dark:text-zinc-200
                   dark:hover:bg-zinc-900">

            <flux:icon
                name="arrow-path"
                wire:loading.class="animate-spin"
                wire:target="actualizar"
                class="h-4 w-4"
            />

            <span wire:loading.remove wire:target="actualizar">
                Actualizar
            </span>

            <span wire:loading wire:target="actualizar">
                Actualizando...
            </span>

        </button>

    </div>


    {{-- ============================================================
        INDICADORES GENERALES
    ============================================================ --}}

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">

        {{-- TOTAL INVENTARIO --}}

        <div class="rounded-xl border border-zinc-200
                    bg-white p-4 shadow-sm
                    dark:border-zinc-800 dark:bg-zinc-950">

            <div class="flex items-center justify-between">

                <p class="text-sm font-medium text-zinc-700
                          dark:text-zinc-300">

                    Total inventario Merlin

                </p>

                <flux:icon
                    name="cube"
                    class="h-5 w-5 text-zinc-500"
                />

            </div>

            <p class="mt-3 text-3xl font-semibold tracking-tight
                      text-zinc-900 dark:text-white">

                {{ number_format($totalInventario, 0, ',', '.') }}

            </p>

            <p class="mt-1 text-xs text-zinc-600
                      dark:text-zinc-400">

                Referencias registradas en el ERP local.

            </p>

        </div>


        {{-- FECHA CATÁLOGO --}}

        <div class="rounded-xl border border-zinc-200
                    bg-white p-4 shadow-sm
                    dark:border-zinc-800 dark:bg-zinc-950">

            <div class="flex items-center justify-between">

                <p class="text-sm font-medium text-zinc-700
                          dark:text-zinc-300">

                    Catálogo Mercado Libre

                </p>

                <flux:icon
                    name="clock"
                    class="h-5 w-5 text-zinc-500"
                />

            </div>

            @if ($catalogoAl)

                <p class="mt-3 text-xl font-semibold
                          text-zinc-900 dark:text-white">

                    {{ \Illuminate\Support\Carbon::parse($catalogoAl)
                        ->local()
                        ->format('d/m/Y') }}

                </p>

                <p class="mt-1 font-mono text-sm
                          text-zinc-700 dark:text-zinc-300">

                    {{ \Illuminate\Support\Carbon::parse($catalogoAl)
                        ->local()
                        ->format('g:i a') }}

                </p>

                <p class="mt-1 text-xs text-zinc-600
                          dark:text-zinc-400">

                    Última lectura registrada del catálogo.

                </p>

            @else

                <p class="mt-3 text-xl font-semibold
                          text-zinc-900 dark:text-white">

                    Sin información

                </p>

                <p class="mt-1 text-xs text-zinc-600
                          dark:text-zinc-400">

                    Todavía no se ha actualizado el catálogo.

                </p>

            @endif

        </div>

    </div>


    {{-- ============================================================
        FILTROS
    ============================================================ --}}

    <div class="rounded-xl border border-zinc-200
                bg-white p-4 shadow-sm
                dark:border-zinc-800 dark:bg-zinc-950">

        <div class="grid grid-cols-1 items-end gap-4
                    sm:grid-cols-2 xl:grid-cols-12">

            {{-- BUSCAR REFERENCIA --}}

            <div class="xl:col-span-4">

                <label
                    for="busqueda"
                    class="mb-1 block text-xs font-medium
                           text-zinc-700 dark:text-zinc-300">

                    Buscar por referencia

                </label>

                <div class="relative">

                    <input
                        id="busqueda"
                        type="search"
                        wire:model.live.debounce.400ms="busqueda"
                        placeholder="Ingrese referencia..."
                        autocomplete="off"
                        class="w-full rounded-lg border
                               border-zinc-200 bg-white
                               py-2 pl-10 pr-10 text-sm
                               text-zinc-900 outline-none
                               focus:border-zinc-400
                               focus:ring-2 focus:ring-zinc-200
                               dark:border-zinc-800
                               dark:bg-zinc-950
                               dark:text-white
                               dark:placeholder-zinc-500
                               dark:focus:border-zinc-600
                               dark:focus:ring-zinc-800"
                    >

                    <div class="pointer-events-none absolute
                                inset-y-0 left-0 flex items-center
                                pl-3">

                        <flux:icon
                            name="magnifying-glass"
                            class="h-4 w-4 text-zinc-500"
                        />

                    </div>

                    <div
                        wire:loading
                        wire:target="busqueda"
                        class="absolute inset-y-0 right-0
                               flex items-center pr-3">

                        <flux:icon
                            name="arrow-path"
                            class="h-4 w-4 animate-spin
                                   text-zinc-500"
                        />

                    </div>

                </div>

            </div>


            {{-- FILTRO MARCA --}}

            <div class="xl:col-span-3">

                <label
                    for="marca"
                    class="mb-1 block text-xs font-medium
                           text-zinc-700 dark:text-zinc-300">

                    Marca

                </label>

                <select
                    id="marca"
                    wire:model.live="marca"
                    class="w-full rounded-lg border
                           border-zinc-200 bg-white
                           px-3 py-2 text-sm text-zinc-900
                           outline-none
                           focus:border-zinc-400
                           focus:ring-2 focus:ring-zinc-200
                           dark:border-zinc-800
                           dark:bg-zinc-950
                           dark:text-white
                           dark:focus:border-zinc-600
                           dark:focus:ring-zinc-800">

                    <option value="">
                        Todas las marcas
                    </option>

                    @foreach ($marcas as $m)

                        <option value="{{ $m }}">
                            {{ $m }}
                        </option>

                    @endforeach

                </select>

            </div>


            {{-- FILTRO MERCADO LIBRE --}}

            <div class="xl:col-span-3">

                <label
                    for="enMl"
                    class="mb-1 block text-xs font-medium
                           text-zinc-700 dark:text-zinc-300">

                    En Mercado Libre

                </label>

                <select
                    id="enMl"
                    wire:model.live="enMl"
                    class="w-full rounded-lg border
                           border-zinc-200 bg-white
                           px-3 py-2 text-sm text-zinc-900
                           outline-none
                           focus:border-zinc-400
                           focus:ring-2 focus:ring-zinc-200
                           dark:border-zinc-800
                           dark:bg-zinc-950
                           dark:text-white
                           dark:focus:border-zinc-600
                           dark:focus:ring-zinc-800">

                    <option value="">
                        Todas las referencias
                    </option>

                    <option value="con">
                        Con publicación
                    </option>

                    <option value="sin">
                        Sin publicación
                    </option>

                </select>

            </div>


            {{-- REGISTROS POR PÁGINA --}}

            <div class="xl:col-span-2">

                <label
                    for="perPage"
                    class="mb-1 block text-xs font-medium
                           text-zinc-700 dark:text-zinc-300">

                    Ver registros

                </label>

                <select
                    id="perPage"
                    wire:model.live="perPage"
                    class="w-full rounded-lg border
                           border-zinc-200 bg-white
                           px-3 py-2 text-sm text-zinc-900
                           outline-none
                           dark:border-zinc-800
                           dark:bg-zinc-950 dark:text-white">

                    <option value="20">20</option>
                    <option value="50">50</option>
                    <option value="100">100</option>
                    <option value="250">250</option>

                </select>

            </div>

        </div>


        {{-- RESUMEN DE FILTROS --}}

        <div class="mt-4 flex flex-col gap-3
                    border-t border-zinc-100 pt-4
                    dark:border-zinc-800
                    sm:flex-row sm:items-center
                    sm:justify-between">

            <div class="text-sm text-zinc-600
                        dark:text-zinc-400">

                Total encontrados:

                <span class="font-semibold
                             text-zinc-900 dark:text-white">

                    {{ number_format(
                        $referencias->total(), 0, ',', '.'
                    ) }}

                </span>

                referencias

                @if ($hayFiltros)

                    <span class="ml-2 text-xs
                                 text-zinc-600
                                 dark:text-zinc-400">

                        · Filtros aplicados

                    </span>

                @endif

            </div>

            <div class="flex flex-wrap items-center gap-2">

                @if ($hayFiltros)

                    <button
                        type="button"
                        wire:click="limpiarFiltros"
                        class="inline-flex items-center gap-2
                               rounded-lg border border-zinc-200
                               px-3 py-2 text-xs font-medium
                               text-zinc-700 hover:bg-zinc-50
                               dark:border-zinc-800
                               dark:text-zinc-200
                               dark:hover:bg-zinc-900">

                        <flux:icon
                            name="x-mark"
                            class="h-4 w-4"
                        />

                        Limpiar filtros

                    </button>

                @endif

                <a
                    href="{{ route('meli.inventario.pendientes') }}"
                    class="inline-flex items-center gap-2
                           rounded-lg border border-zinc-200
                           px-3 py-2 text-xs font-medium
                           text-zinc-700 hover:bg-zinc-50
                           dark:border-zinc-800
                           dark:text-zinc-200
                           dark:hover:bg-zinc-900">

                    <flux:icon
                        name="exclamation-circle"
                        class="h-4 w-4"
                    />

                    Ver pendientes

                </a>

            </div>

        </div>

    </div>


    {{-- ============================================================
        TABLA DE INVENTARIO
    ============================================================ --}}

    <div class="overflow-hidden rounded-xl
                border border-zinc-200 bg-white shadow-sm
                dark:border-zinc-800 dark:bg-zinc-950">

        {{-- ENCABEZADO TABLA --}}

        <div class="border-b border-zinc-200 px-4 py-4
                    dark:border-zinc-800">

            <h2 class="text-base font-semibold
                       text-zinc-900 dark:text-white">

                Inventario por referencia

            </h2>

            <p class="mt-1 text-xs text-zinc-600
                      dark:text-zinc-400">

                Comparación de precios, existencias y publicaciones.

            </p>

        </div>


        <div class="overflow-x-auto">

            <table class="min-w-full text-left text-sm
                          text-zinc-700 dark:text-zinc-300">

                <thead class="bg-zinc-50 text-xs uppercase
                              text-zinc-700
                              dark:bg-zinc-900/50
                              dark:text-zinc-300">

                    <tr>

                        <th class="whitespace-nowrap px-4 py-3">
                            Referencia
                        </th>

                        <th class="whitespace-nowrap px-4 py-3">
                            Marca
                        </th>

                        <th class="whitespace-nowrap px-4 py-3
                                   text-right">
                            Precio Merlin
                        </th>

                        <th class="whitespace-nowrap px-4 py-3
                                   text-right">
                            Precio ML
                        </th>

                        <th class="whitespace-nowrap px-4 py-3
                                   text-right">
                            Unid. Merlin
                        </th>

                        <th class="whitespace-nowrap px-4 py-3
                                   text-right">
                            Stock ML
                        </th>

                        <th class="whitespace-nowrap px-4 py-3
                                   text-center">
                            Publicaciones
                        </th>

                        <th class="whitespace-nowrap px-4 py-3">
                            Actualizada
                        </th>

                        <th class="whitespace-nowrap px-4 py-3
                                   text-right">
                            Acciones
                        </th>

                    </tr>

                </thead>


                <tbody
                    wire:loading.class="opacity-50"
                    wire:target="busqueda,marca,enMl,perPage,limpiarFiltros,actualizar"
                    class="divide-y divide-zinc-100
                           dark:divide-zinc-800">

                    @forelse ($referencias as $referencia)

                        @php
                            $meli = $enMeli[$referencia->referencia] ?? null;

                            $ultima = $referencia->ultimaSincronizacion;
                        @endphp

                        <tr
                            wire:key="inventario-{{ $referencia->getKey() }}"
                            class="transition hover:bg-zinc-50
                                   dark:hover:bg-zinc-900/30">

                            {{-- REFERENCIA Y DESCRIPCIÓN --}}

                            <td class="px-4 py-3">

                                <a
                                    href="{{ route(
                                        'meli.inventario.ficha',
                                        $referencia->referencia
                                    ) }}"
                                    class="whitespace-nowrap font-mono
                                           font-semibold text-blue-700
                                           hover:underline
                                           dark:text-blue-400">

                                    {{ $referencia->referencia }}

                                </a>

                                <div
                                    title="{{ $referencia->descripcion }}"
                                    class="mt-1 min-w-48 max-w-xs
                                           text-xs text-zinc-600
                                           dark:text-zinc-400">

                                    {{ $referencia->descripcion ?? '—' }}

                                </div>

                            </td>


                            {{-- MARCA --}}

                            <td class="whitespace-nowrap px-4 py-3">

                                {{ $referencia->marca ?: '—' }}

                            </td>


                            {{-- PRECIO MERLIN --}}

                            <td class="whitespace-nowrap px-4 py-3
                                       text-right font-mono text-sm">

                                {{ $referencia->precio_mas_iva !== null
                                    ? '$ '.number_format(
                                        (float) $referencia->precio_mas_iva,
                                        0, ',', '.'
                                    )
                                    : '—' }}

                            </td>


                            {{-- PRECIO MERCADO LIBRE --}}

                            <td class="whitespace-nowrap px-4 py-3
                                       text-right font-mono text-sm">

                                @if ($meli && $meli['precios'] !== [])

                                    <div class="space-y-1">

                                        @foreach ($meli['precios'] as $precio)

                                            <div>

                                                $ {{ number_format(
                                                    $precio, 0, ',', '.'
                                                ) }}

                                            </div>

                                        @endforeach

                                    </div>

                                @else

                                    —

                                @endif

                            </td>


                            {{-- UNIDADES MERLIN --}}

                            <td class="whitespace-nowrap px-4 py-3
                                       text-right font-mono
                                       font-semibold text-zinc-900
                                       dark:text-white">

                                {{ number_format(
                                    $referencia->unidades, 0, ',', '.'
                                ) }}

                            </td>


                            {{-- STOCK MERCADO LIBRE --}}

                            <td class="whitespace-nowrap px-4 py-3
                                       text-right">

                                @if (!$meli || $meli['publicaciones'] === 0)

                                    <span class="text-xs text-zinc-600
                                                 dark:text-zinc-400">

                                        Sin publicación

                                    </span>

                                @else

                                    <div class="font-mono font-semibold
                                                text-zinc-900
                                                dark:text-white">

                                        @if ($meli['bolsillos'] !== [])

                                            {{ collect($meli['bolsillos'])
                                                ->map(fn ($stock) =>
                                                    number_format(
                                                        $stock, 0, ',', '.'
                                                    )
                                                )
                                                ->implode(' · ') }}

                                        @else

                                            —

                                        @endif

                                    </div>

                                    @if ($meli['full'] !== null)

                                        <div class="mt-1 text-xs
                                                    text-zinc-600
                                                    dark:text-zinc-400">

                                            +{{ number_format(
                                                $meli['full'], 0, ',', '.'
                                            ) }} en Full

                                        </div>

                                    @endif

                                @endif

                            </td>


                            {{-- PUBLICACIONES --}}

                            <td class="whitespace-nowrap px-4 py-3
                                       text-center">

                                <p class="font-mono font-medium">

                                    {{ number_format(
                                        $meli['publicaciones'] ?? 0,
                                        0, ',', '.'
                                    ) }}

                                </p>

                                @if ($meli && count($meli['bolsillos']) > 0)

                                    <p class="mt-1 text-xs
                                              text-zinc-600
                                              dark:text-zinc-400">

                                        En {{ count($meli['bolsillos']) }}

                                        {{ count($meli['bolsillos']) === 1
                                            ? 'bolsillo'
                                            : 'bolsillos' }}

                                    </p>

                                @endif

                            </td>


                            {{-- ÚLTIMA ACTUALIZACIÓN --}}

                            <td class="whitespace-nowrap px-4 py-3
                                       text-xs text-zinc-600
                                       dark:text-zinc-400">

                                @if ($ultima)

                                    <p class="font-mono font-medium
                                              text-zinc-800
                                              dark:text-zinc-200">

                                        {{ $ultima->created_at
                                            ?->local()
                                            ->format('d/m/Y') ?? '—' }}

                                    </p>

                                    <p class="mt-1">

                                        {{ $ultima->etiqueta() }}

                                    </p>

                                @else

                                    Nunca

                                @endif

                            </td>


                            {{-- ACCIONES --}}

                            <td class="whitespace-nowrap px-4 py-3
                                       text-right">

                                <a
                                    href="{{ route(
                                        'meli.inventario.ficha',
                                        $referencia->referencia
                                    ) }}"
                                    class="inline-flex items-center gap-1.5
                                           rounded-lg border
                                           border-zinc-200
                                           px-3 py-1.5 text-xs
                                           font-medium text-zinc-700
                                           hover:bg-zinc-50
                                           dark:border-zinc-700
                                           dark:text-zinc-200
                                           dark:hover:bg-zinc-900">

                                    <flux:icon
                                        name="eye"
                                        class="h-3.5 w-3.5"
                                    />

                                    Ver detalle

                                </a>

                            </td>

                        </tr>

                    @empty

                        {{-- =================================================
                            SIN RESULTADOS
                        ================================================= --}}

                        <tr>

                            <td colspan="9"
                                class="px-6 py-16 text-center">

                                <div class="mx-auto flex max-w-md
                                            flex-col items-center">

                                    <div class="mb-4 flex h-14 w-14
                                                items-center justify-center
                                                rounded-full bg-zinc-100
                                                dark:bg-zinc-900">

                                        <flux:icon
                                            :name="$hayFiltros
                                                ? 'magnifying-glass'
                                                : 'cube'"
                                            class="h-7 w-7 text-zinc-500"
                                        />

                                    </div>

                                    @if ($hayFiltros)

                                        <p class="font-semibold
                                                  text-zinc-900
                                                  dark:text-white">

                                            Sin coincidencias

                                        </p>

                                        <p class="mt-2 text-sm
                                                  text-zinc-600
                                                  dark:text-zinc-400">

                                            No se encontraron referencias
                                            con los filtros seleccionados.

                                        </p>

                                        <button
                                            type="button"
                                            wire:click="limpiarFiltros"
                                            class="mt-4 rounded-lg border
                                                   border-zinc-200
                                                   px-4 py-2 text-sm
                                                   font-medium
                                                   text-zinc-700
                                                   hover:bg-zinc-50
                                                   dark:border-zinc-800
                                                   dark:text-zinc-200
                                                   dark:hover:bg-zinc-900">

                                            Ver todo el inventario

                                        </button>

                                    @else

                                        <p class="font-semibold
                                                  text-zinc-900
                                                  dark:text-white">

                                            Sin datos del ERP

                                        </p>

                                        <p class="mt-2 text-sm
                                                  text-zinc-600
                                                  dark:text-zinc-400">

                                            La sincronización trae el
                                            inventario de Merlin.

                                            Todavía no hay referencias
                                            disponibles para consultar.

                                        </p>

                                        <a
                                            href="{{ route(
                                                'meli.sincronizacion.index'
                                            ) }}"
                                            wire:navigate
                                            class="mt-4 inline-flex
                                                   items-center gap-2
                                                   rounded-lg
                                                   bg-zinc-900
                                                   px-4 py-2 text-sm
                                                   font-medium text-white
                                                   hover:bg-zinc-800
                                                   dark:bg-white
                                                   dark:text-zinc-900">

                                            <flux:icon
                                                name="arrow-path"
                                                class="h-4 w-4"
                                            />

                                            Ir a sincronización

                                        </a>

                                    @endif

                                </div>

                            </td>

                        </tr>

                    @endforelse

                </tbody>

            </table>

        </div>


        {{-- ========================================================
            PIE DE TABLA
        ======================================================== --}}

        <div class="flex flex-col gap-2 border-t
                    border-zinc-200 px-4 py-3
                    text-xs text-zinc-600
                    dark:border-zinc-800
                    dark:text-zinc-400
                    sm:flex-row sm:items-center
                    sm:justify-between">

            <div>

                @if ($referencias->total() > 0)

                    Mostrando

                    <span class="font-semibold text-zinc-900
                                 dark:text-white">

                        {{ number_format(
                            $referencias->firstItem() ?? 0, 0, ',', '.'
                        ) }}

                        -

                        {{ number_format(
                            $referencias->lastItem() ?? 0, 0, ',', '.'
                        ) }}

                    </span>

                    de

                    <span class="font-semibold text-zinc-900
                                 dark:text-white">

                        {{ number_format(
                            $referencias->total(), 0, ',', '.'
                        ) }}

                    </span>

                    referencias.

                @else

                    0 referencias encontradas.

                @endif

            </div>

            <div class="flex items-center gap-2">

                <flux:icon
                    name="clock"
                    class="h-4 w-4"
                />

                Horario de Colombia (UTC-5)

            </div>

        </div>


        {{-- PAGINACIÓN --}}

        @if ($referencias->hasPages())

            <div class="border-t border-zinc-200
                        px-4 py-4 dark:border-zinc-800">

                {{ $referencias->links() }}

            </div>

        @endif

    </div>


    {{-- ============================================================
        INFORMACIÓN SOBRE LOS DATOS
    ============================================================ --}}

    <div class="flex items-start gap-3 rounded-xl
                border border-zinc-200 bg-zinc-50 p-4
                dark:border-zinc-800 dark:bg-zinc-900/30">

        <flux:icon
            name="information-circle"
            class="mt-0.5 h-5 w-5 shrink-0 text-zinc-600
                   dark:text-zinc-400"
        />

        <div class="space-y-2 text-sm text-zinc-700
                    dark:text-zinc-300">

            <p class="font-semibold text-zinc-900
                      dark:text-white">

                Información del inventario

            </p>

            <p>

                El stock y los precios de Mercado Libre corresponden
                al catálogo almacenado localmente.

                @if ($catalogoAl)

                    Última lectura registrada:

                    <span class="font-mono font-semibold">

                        {{ \Illuminate\Support\Carbon::parse($catalogoAl)
                            ->local()
                            ->format('d/m/Y g:i a') }}

                    </span>.

                @endif

            </p>

            <p>

                Cuando una referencia tiene varios bolsillos,
                las cantidades se muestran por separado.

                Las unidades almacenadas en Full se identifican
                independientemente.

            </p>

            <p>

                Las diferencias oficiales se pueden consultar en

                <a
                    href="{{ route('meli.inventario.pendientes') }}"
                    class="font-medium text-blue-700
                           hover:underline dark:text-blue-400">

                    Pendientes

                </a>.

            </p>

        </div>

    </div>

</div>