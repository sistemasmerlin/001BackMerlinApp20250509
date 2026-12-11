<div class="space-y-6">

    @php
        $etiquetas = \App\Services\Inventario\FilasDeCorrida::ETIQUETAS;

        $fechaCorrida = $corrida->iniciada_at
            ?->copy()
            ->timezone('America/Bogota')
            ->format('d/m/Y g:i a') ?? '—';
    @endphp

    {{-- ============================================================
        ENCABEZADO
    ============================================================ --}}

    <div class="flex flex-col gap-4
                sm:flex-row sm:items-center sm:justify-between">

        <div>

            <p class="mb-1 text-xs font-medium uppercase
                      tracking-wider text-zinc-600
                      dark:text-zinc-400">

                Tecnología / Mercado Libre / Sincronización

            </p>

            <h1 class="text-xl font-semibold
                       text-zinc-900 dark:text-white">

                Detalle de corrida #{{ $corrida->id }}

            </h1>

            <p class="mt-1 text-sm text-zinc-600
                      dark:text-zinc-400">

                Resultado histórico de la comparación entre
                Merlin y Mercado Libre.

            </p>

        </div>

        <div class="flex flex-wrap items-center gap-2">

            <button
                type="button"
                wire:click="actualizar"
                wire:loading.attr="disabled"
                wire:target="actualizar"
                class="inline-flex items-center gap-2
                       rounded-lg border border-zinc-200
                       px-4 py-2 text-sm font-medium
                       text-zinc-700 hover:bg-zinc-50
                       disabled:opacity-60
                       dark:border-zinc-700
                       dark:text-zinc-200
                       dark:hover:bg-zinc-900">

                <flux:icon
                    name="arrow-path"
                    class="h-4 w-4"
                    wire:loading.class="animate-spin"
                    wire:target="actualizar"
                />

                Actualizar

            </button>

            <a
                href="{{ route('meli.sincronizacion.index') }}"
                wire:navigate
                class="inline-flex items-center gap-2
                       rounded-lg border border-zinc-200
                       px-4 py-2 text-sm font-medium
                       text-zinc-700 hover:bg-zinc-50
                       dark:border-zinc-700
                       dark:text-zinc-200
                       dark:hover:bg-zinc-900">

                <flux:icon
                    name="arrow-left"
                    class="h-4 w-4"
                />

                Volver a sincronización

            </a>

        </div>

    </div>


    {{-- ============================================================
        INFORMACIÓN GENERAL DE LA CORRIDA
    ============================================================ --}}

    <div class="rounded-xl border border-zinc-200
                bg-white p-4 shadow-sm
                dark:border-zinc-800 dark:bg-zinc-950">

        <div class="grid grid-cols-1 gap-4
                    sm:grid-cols-2 xl:grid-cols-4">

            {{-- FECHA --}}

            <div>

                <p class="text-xs font-medium text-zinc-600
                          dark:text-zinc-400">

                    Fecha de ejecución

                </p>

                <p class="mt-2 font-mono text-sm font-semibold
                          text-zinc-900 dark:text-white">

                    {{ $fechaCorrida }}

                </p>

            </div>


            {{-- ORIGEN --}}

            <div>

                <p class="text-xs font-medium text-zinc-600
                          dark:text-zinc-400">

                    Origen

                </p>

                <p class="mt-2 text-sm font-semibold
                          text-zinc-900 dark:text-white">

                    @if (
                        $corrida->origen ===
                        \App\Models\SincronizacionCorrida::ORIGEN_MANUAL
                    )

                        Manual

                    @else

                        Programada

                    @endif

                </p>

                @if ($corrida->usuario)

                    <p class="mt-1 text-xs text-zinc-600
                              dark:text-zinc-400">

                        {{ $corrida->usuario->name }}

                    </p>

                @endif

            </div>


            {{-- ESTADO --}}

            <div>

                <p class="text-xs font-medium text-zinc-600
                          dark:text-zinc-400">

                    Estado

                </p>

                <div class="mt-2">

                    <span @class([
                        'inline-flex items-center gap-1.5
                         rounded-full px-2.5 py-1
                         text-xs font-medium',

                        'bg-emerald-100 text-emerald-800
                         dark:bg-emerald-900/30 dark:text-emerald-300'
                            => $corrida->estado ===
                                \App\Models\SincronizacionCorrida::ESTADO_OK,

                        'bg-rose-100 text-rose-800
                         dark:bg-rose-900/30 dark:text-rose-300'
                            => in_array($corrida->estado, [
                                \App\Models\SincronizacionCorrida::ESTADO_FALLIDA,
                                \App\Models\SincronizacionCorrida::ESTADO_CON_ERRORES,
                            ], true),

                        'bg-amber-100 text-amber-800
                         dark:bg-amber-900/30 dark:text-amber-300'
                            => $corrida->estado ===
                                \App\Models\SincronizacionCorrida::ESTADO_EN_CURSO,
                    ])>

                        <span class="h-1.5 w-1.5
                                     rounded-full bg-current">
                        </span>

                        {{ $corrida->etiqueta() }}

                    </span>

                </div>

            </div>


            {{-- MODO --}}

            <div>

                <p class="text-xs font-medium text-zinc-600
                          dark:text-zinc-400">

                    Modo de ejecución

                </p>

                <div class="mt-2">

                    <span @class([
                        'rounded-full px-2.5 py-1
                         text-xs font-medium',

                        'bg-zinc-100 text-zinc-700
                         dark:bg-zinc-800 dark:text-zinc-300'
                            => $corrida->simulacion,

                        'bg-blue-100 text-blue-800
                         dark:bg-blue-900/30 dark:text-blue-300'
                            => !$corrida->simulacion,
                    ])>

                        {{ $corrida->simulacion
                            ? 'Simulación'
                            : 'Escritura' }}

                    </span>

                </div>

                @if ($corrida->simulacion)

                    <p class="mt-2 text-xs text-zinc-600
                              dark:text-zinc-400">

                        No se escribió en Mercado Libre.

                    </p>

                @endif

            </div>

        </div>

        @if ($corrida->mensaje)

            <div class="mt-4 rounded-lg border
                        border-zinc-200 bg-zinc-50 p-3
                        text-sm text-zinc-700
                        dark:border-zinc-800
                        dark:bg-zinc-900
                        dark:text-zinc-300">

                {{ $corrida->mensaje }}

            </div>

        @endif

    </div>


    {{-- ============================================================
        INDICADORES DE LA CORRIDA
    ============================================================ --}}

    @php
        $indicadores = [
            [
                'titulo' => 'Productos de Merlin',
                'valor' => $corrida->productos_erp,
                'descripcion' => 'Referencias del ERP',
            ],
            [
                'titulo' => 'Con diferencia',
                'valor' => $corrida->referencias_con_cambio,
                'descripcion' => 'Referencias con diferencias',
            ],
            [
                'titulo' => 'Bolsillos escritos',
                'valor' => $corrida->simulacion
                    ? null
                    : $corrida->bolsillos_escritos,
                'descripcion' => $corrida->bolsillos_con_error.' con error',
            ],
            [
                'titulo' => 'Sin publicación',
                'valor' => $corrida->referencias_sin_publicacion,
                'descripcion' => 'Referencias de Merlin',
            ],
            [
                'titulo' => 'Sin referencia en Merlin',
                'valor' => $corrida->publicaciones_sin_referencia_erp,
                'descripcion' => 'SKUs de Mercado Libre',
            ],
        ];
    @endphp

    <div class="grid grid-cols-1 gap-4
                sm:grid-cols-2 xl:grid-cols-5">

        @foreach ($indicadores as $indicador)

            <div class="rounded-xl border border-zinc-200
                        bg-white p-4 shadow-sm
                        dark:border-zinc-800 dark:bg-zinc-950">

                <p class="text-sm font-medium
                          text-zinc-600 dark:text-zinc-400">

                    {{ $indicador['titulo'] }}

                </p>

                <p class="mt-3 text-3xl font-semibold
                          tracking-tight text-zinc-900
                          dark:text-white">

                    {{ $indicador['valor'] !== null
                        ? number_format(
                            $indicador['valor'], 0, ',', '.'
                        )
                        : '—' }}

                </p>

                <p class="mt-1 text-xs text-zinc-600
                          dark:text-zinc-400">

                    {{ $indicador['descripcion'] }}

                </p>

            </div>

        @endforeach

    </div>


    {{-- ============================================================
        FILTROS POR MOTIVO
    ============================================================ --}}

    <div>

        <h2 class="text-base font-semibold
                   text-zinc-900 dark:text-white">

            Bolsillos con diferencia de unidades o precio

        </h2>

        <p class="mt-1 text-sm text-zinc-600
                  dark:text-zinc-400">

            Incluye diferencias escritas, omitidas y fallidas
            durante esta corrida.

        </p>

    </div>

    @if ($total > 0)

        <div class="grid grid-cols-2 gap-3
                    md:grid-cols-3 xl:grid-cols-5">

            {{-- TODOS --}}

            <button
                type="button"
                wire:click="filtrarMotivo('')"
                @class([
                    'rounded-xl border bg-white p-4 text-left
                     shadow-sm transition
                     dark:bg-zinc-950',

                    'border-blue-500 ring-1 ring-blue-500'
                        => $motivoActivo === null,

                    'border-zinc-200 hover:border-zinc-400
                     dark:border-zinc-800'
                        => $motivoActivo !== null,
                ])>

                <p class="text-sm font-medium text-zinc-600
                          dark:text-zinc-400">

                    Todos

                </p>

                <p class="mt-2 text-2xl font-semibold
                          text-zinc-900 dark:text-white">

                    {{ number_format($total, 0, ',', '.') }}

                </p>

            </button>

            {{-- MOTIVOS --}}

            @foreach ($conteo as $clave => $n)

                <button
                    type="button"
                    wire:key="motivo-corrida-{{ $clave }}"
                    wire:click="filtrarMotivo('{{ $clave }}')"
                    @class([
                        'rounded-xl border bg-white p-4 text-left
                         shadow-sm transition
                         dark:bg-zinc-950',

                        'border-blue-500 ring-1 ring-blue-500'
                            => $motivoActivo === $clave,

                        'border-zinc-200 hover:border-zinc-400
                         dark:border-zinc-800'
                            => $motivoActivo !== $clave,
                    ])>

                    <p class="text-sm font-medium
                              text-zinc-600 dark:text-zinc-400">

                        {{ ucfirst($etiquetas[$clave] ?? $clave) }}

                    </p>

                    <p class="mt-2 text-2xl font-semibold
                              text-zinc-900 dark:text-white">

                        {{ number_format($n, 0, ',', '.') }}

                    </p>

                </button>

            @endforeach

        </div>


        {{-- ========================================================
            BÚSQUEDA
        ======================================================== --}}

        <div class="rounded-xl border border-zinc-200
                    bg-white p-4 shadow-sm
                    dark:border-zinc-800 dark:bg-zinc-950">

            <div class="grid grid-cols-1 items-end gap-4
                        sm:grid-cols-2 xl:grid-cols-12">

                {{-- REFERENCIA --}}

                <div class="xl:col-span-6">

                    <label
                        for="busqueda-corrida"
                        class="mb-1 block text-xs font-medium
                               text-zinc-700 dark:text-zinc-300">

                        Buscar por referencia

                    </label>

                    <div class="relative">

                        <input
                            id="busqueda-corrida"
                            type="search"
                            wire:model.live.debounce.400ms="busqueda"
                            placeholder="Ingrese referencia..."
                            autocomplete="off"
                            class="w-full rounded-lg
                                   border border-zinc-200
                                   bg-white py-2 pl-10 pr-3
                                   text-sm text-zinc-900
                                   outline-none
                                   dark:border-zinc-700
                                   dark:bg-zinc-950
                                   dark:text-white"
                        >

                        <div class="pointer-events-none absolute
                                    inset-y-0 left-0
                                    flex items-center pl-3">

                            <flux:icon
                                name="magnifying-glass"
                                class="h-4 w-4 text-zinc-500"
                            />

                        </div>

                    </div>

                </div>


                {{-- REGISTROS POR PÁGINA --}}

                <div class="xl:col-span-3">

                    <label
                        for="perPage-corrida"
                        class="mb-1 block text-xs font-medium
                               text-zinc-700 dark:text-zinc-300">

                        Registros por página

                    </label>

                    <select
                        id="perPage-corrida"
                        wire:model.live="perPage"
                        class="w-full rounded-lg
                               border border-zinc-200
                               bg-white px-3 py-2
                               text-sm text-zinc-900
                               dark:border-zinc-700
                               dark:bg-zinc-950
                               dark:text-white">

                        <option value="20">20</option>
                        <option value="50">50</option>
                        <option value="100">100</option>
                        <option value="250">250</option>

                    </select>

                </div>


                {{-- LIMPIAR --}}

                <div class="xl:col-span-3">

                    <button
                        type="button"
                        wire:click="limpiarFiltros"
                        class="inline-flex w-full items-center
                               justify-center gap-2
                               rounded-lg border border-zinc-200
                               px-4 py-2 text-sm font-medium
                               text-zinc-700 hover:bg-zinc-50
                               dark:border-zinc-700
                               dark:text-zinc-200
                               dark:hover:bg-zinc-900">

                        <flux:icon
                            name="x-mark"
                            class="h-4 w-4"
                        />

                        Limpiar filtros

                    </button>

                </div>

            </div>

        </div>

    @endif


    {{-- ============================================================
        RESULTADOS
    ============================================================ --}}

    @if ($filas->isEmpty())

        <div class="rounded-xl border border-zinc-200
                    bg-white px-6 py-14 text-center
                    dark:border-zinc-800 dark:bg-zinc-950">

            <flux:icon
                name="information-circle"
                class="mx-auto mb-3 h-10 w-10 text-zinc-500"
            />

            @if ($total > 0)

                <p class="font-semibold
                          text-zinc-900 dark:text-white">

                    Sin coincidencias

                </p>

                <p class="mt-2 text-sm text-zinc-600
                          dark:text-zinc-400">

                    No se encontraron diferencias
                    con los filtros seleccionados.

                </p>

                <button
                    type="button"
                    wire:click="limpiarFiltros"
                    class="mt-4 rounded-lg border
                           border-zinc-200 px-4 py-2
                           text-sm font-medium
                           text-zinc-700 hover:bg-zinc-50
                           dark:border-zinc-700
                           dark:text-zinc-200
                           dark:hover:bg-zinc-900">

                    Ver toda la corrida

                </button>

            @elseif (in_array($corrida->estado, [
                \App\Models\SincronizacionCorrida::ESTADO_OK,
                \App\Models\SincronizacionCorrida::ESTADO_CON_ERRORES,
            ], true))

                <p class="font-semibold
                          text-zinc-900 dark:text-white">

                    Sin diferencias registradas

                </p>

                <p class="mt-2 text-sm text-zinc-600
                          dark:text-zinc-400">

                    Esta corrida no registró bolsillos
                    con diferencias de unidades o precios.

                </p>

            @else

                <p class="font-semibold
                          text-zinc-900 dark:text-white">

                    Sin resultados de comparación

                </p>

                <p class="mt-2 text-sm text-zinc-600
                          dark:text-zinc-400">

                    La corrida todavía no tiene resultados
                    disponibles para consultar.

                </p>

            @endif

        </div>

    @else

        {{-- TOTAL DE RESULTADOS --}}

        <div class="flex flex-wrap items-center
                    justify-between gap-2
                    text-sm text-zinc-600
                    dark:text-zinc-400">

            <div>

                <strong class="text-zinc-900 dark:text-white">

                    {{ number_format(
                        $filas->total(), 0, ',', '.'
                    ) }}

                </strong>

                {{ $filas->total() === 1
                    ? 'bolsillo'
                    : 'bolsillos' }}

                @if ($motivoActivo)

                    · {{ $etiquetas[$motivoActivo] ?? $motivoActivo }}

                @endif

            </div>

            <span class="text-xs">

                Mayor diferencia primero

            </span>

        </div>


        {{-- ========================================================
            TABLA COMPARTIDA CON PENDIENTES
        ======================================================== --}}

        <div
            wire:loading.class="opacity-50"
            wire:target="busqueda,motivo,perPage,filtrarMotivo,limpiarFiltros,actualizar">

            @include(
                'livewire.admin.meli.partials.tabla-diferencias',
                [
                    'filas' => $filas,
                    'productos' => $productos,
                ]
            )

        </div>


        {{-- PAGINACIÓN --}}

        <div class="rounded-xl border border-zinc-200
                    bg-white p-4
                    dark:border-zinc-800 dark:bg-zinc-950">

            <p class="text-sm text-zinc-600
                      dark:text-zinc-400">

                Mostrando

                <strong>
                    {{ $filas->firstItem() ?? 0 }}
                    -
                    {{ $filas->lastItem() ?? 0 }}
                </strong>

                de

                <strong>
                    {{ number_format(
                        $filas->total(), 0, ',', '.'
                    ) }}
                </strong>

                bolsillos.

            </p>

            @if ($filas->hasPages())

                <div class="mt-3">

                    {{ $filas->links() }}

                </div>

            @endif

        </div>

    @endif


    {{-- ============================================================
        INFORMACIÓN HISTÓRICA
    ============================================================ --}}

    <div class="flex items-start gap-3
                rounded-xl border border-zinc-200
                bg-zinc-50 p-4
                dark:border-zinc-800 dark:bg-zinc-900/30">

        <flux:icon
            name="information-circle"
            class="mt-0.5 h-5 w-5 shrink-0
                   text-zinc-600 dark:text-zinc-400"
        />

        <div class="space-y-2 text-sm
                    text-zinc-700 dark:text-zinc-300">

            <p class="font-semibold
                      text-zinc-900 dark:text-white">

                Información histórica de la corrida

            </p>

            <p>

                Los resultados corresponden a la corrida del

                <strong class="font-mono">
                    {{ $fechaCorrida }}
                </strong>.

                Representan lo que había en Mercado Libre
                al momento de la comparación, no el inventario actual.

            </p>

            <p>

                El precio Merlin corresponde al precio actual
                registrado en el ERP.

            </p>

            @if (! array_key_exists(
                'precios',
                $corrida->detalle ?? []
            ))

                <p>

                    Esta corrida no contiene información
                    de comparación de precios.

                </p>

            @endif

        </div>

    </div>

</div>