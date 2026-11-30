<div class="space-y-6"
    @if ($corridaEnCurso)
        wire:poll.15s
    @endif
>

    @php
        $estadoClase = fn ($c) => match (true) {

            $c->estado ===
                \App\Models\SincronizacionCorrida::ESTADO_EN_CURSO
                => 'bg-amber-100 text-amber-800
                    dark:bg-amber-900/30 dark:text-amber-300',

            in_array($c->estado, [
                \App\Models\SincronizacionCorrida::ESTADO_CON_ERRORES,
                \App\Models\SincronizacionCorrida::ESTADO_FALLIDA,
            ], true)
                => 'bg-rose-100 text-rose-800
                    dark:bg-rose-900/30 dark:text-rose-300',

            $c->simulacion
                => 'bg-zinc-100 text-zinc-700
                    dark:bg-zinc-800 dark:text-zinc-300',

            default
                => 'bg-emerald-100 text-emerald-800
                    dark:bg-emerald-900/30 dark:text-emerald-300',
        };

        $quien = fn ($c) =>
            $c->origen ===
                \App\Models\SincronizacionCorrida::ORIGEN_PROGRAMADA
                    ? 'Programada'
                    : 'Manual'.(
                        $c->usuario
                            ? ' · '.$c->usuario->name
                            : ''
                    );

        $horaProgramada =
            \App\Models\SincronizacionCorrida::horaProgramada();
    @endphp


    {{-- ============================================================
        ENCABEZADO
    ============================================================ --}}

    <div class="flex flex-col gap-4
                xl:flex-row xl:items-center xl:justify-between">

        <div>

            <p class="mb-1 text-xs font-medium uppercase
                      tracking-wider text-zinc-600
                      dark:text-zinc-400">

                Tecnología / Mercado Libre

            </p>

            <h1 class="text-xl font-semibold
                       text-zinc-900 dark:text-white">

                Sincronización Mercado Libre

            </h1>

            <p class="mt-1 text-sm text-zinc-600
                      dark:text-zinc-400">

                Control y seguimiento de la sincronización de
                inventario entre Merlin y Mercado Libre.

            </p>

        </div>

        <div class="flex flex-wrap items-center gap-2">

            {{-- ACTUALIZAR --}}

            <button
                type="button"
                wire:click="actualizar"
                wire:loading.attr="disabled"
                wire:target="actualizar"
                class="inline-flex items-center justify-center
                       gap-2 rounded-lg border border-zinc-200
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


            {{-- SINCRONIZACIÓN MANUAL --}}

            @can('inventario.sincronizar')

                @if ($corridaEnCurso)

                    <button
                        type="button"
                        disabled
                        class="inline-flex items-center gap-2
                               rounded-lg border border-amber-200
                               bg-amber-50 px-4 py-2
                               text-sm font-medium text-amber-800
                               cursor-not-allowed
                               dark:border-amber-900/40
                               dark:bg-amber-900/20
                               dark:text-amber-300">

                        <flux:icon
                            name="arrow-path"
                            class="h-4 w-4 animate-spin"
                        />

                        Corrida en curso

                    </button>

                @else

                    <div x-data="{
                        enviando: false,
                        confirmar: false
                    }">

                        <button
                            type="button"
                            @click="confirmar = true"
                            class="inline-flex items-center
                                   justify-center gap-2
                                   rounded-lg bg-yellow-400
                                   px-4 py-2 text-sm
                                   font-semibold text-zinc-900
                                   hover:bg-yellow-500">

                            <flux:icon
                                name="arrow-path"
                                class="h-4 w-4"
                            />

                            Sincronizar ahora

                        </button>


                        {{-- MODAL DE CONFIRMACIÓN --}}

                        <div
                            x-show="confirmar"
                            x-cloak
                            x-on:keydown.escape.window="
                                if (!enviando) confirmar = false
                            "
                            class="fixed inset-0 z-50
                                   flex items-center justify-center
                                   p-4">

                            {{-- FONDO --}}

                            <div
                                class="absolute inset-0
                                       bg-black/50 backdrop-blur-sm"
                                @click="
                                    if (!enviando) confirmar = false
                                ">
                            </div>


                            {{-- CONTENIDO --}}

                            <div class="relative z-10 w-full
                                        max-w-lg rounded-2xl
                                        border border-zinc-200
                                        bg-white p-6 shadow-2xl
                                        dark:border-zinc-800
                                        dark:bg-zinc-950">

                                {{-- CONFIRMACIÓN --}}

                                <div x-show="!enviando">

                                    <div class="mb-4 flex h-12 w-12
                                                items-center
                                                justify-center
                                                rounded-full
                                                bg-amber-100
                                                dark:bg-amber-900/30">

                                        <flux:icon
                                            name="exclamation-triangle"
                                            class="h-6 w-6
                                                   text-amber-600
                                                   dark:text-amber-400"
                                        />

                                    </div>

                                    <h2 class="text-lg font-semibold
                                               text-zinc-900
                                               dark:text-white">

                                        {{ $escribeStock
                                            ? '¿Escribir en Mercado Libre?'
                                            : '¿Sincronizar ahora?' }}

                                    </h2>

                                    <div class="mt-3 space-y-3
                                                text-sm text-zinc-600
                                                dark:text-zinc-300">

                                        @if ($escribeStock)

                                            <p>
                                                Se escribirá el stock
                                                del ERP en todas las
                                                publicaciones que
                                                presenten diferencias
                                                y sean elegibles
                                                para actualización.
                                            </p>

                                            <div class="rounded-lg
                                                        bg-rose-50
                                                        border
                                                        border-rose-200
                                                        p-3
                                                        text-rose-700
                                                        dark:bg-rose-900/20
                                                        dark:border-rose-900/40
                                                        dark:text-rose-300">

                                                Esta operación modifica
                                                el inventario publicado
                                                en Mercado Libre.

                                            </div>

                                        @else

                                            <p>
                                                La sincronización
                                                comparará el inventario
                                                de Merlin con Mercado
                                                Libre sin escribir stock.
                                            </p>

                                        @endif

                                        <p>
                                            La corrida programada
                                            de las

                                            <strong>
                                                {{ $horaProgramada }}
                                            </strong>

                                            se mantiene activa.
                                        </p>

                                    </div>

                                    <form
                                        method="POST"
                                        action="{{ route('meli.sincronizacion.ejecutar') }}"
                                        @submit="
                                            if (enviando) {
                                                $event.preventDefault();
                                            } else {
                                                enviando = true;
                                            }
                                        "
                                        class="mt-6 flex flex-wrap
                                               justify-end gap-2">

                                        @csrf

                                        <button
                                            type="button"
                                            @click="confirmar = false"
                                            class="rounded-lg border
                                                   border-zinc-200
                                                   px-4 py-2 text-sm
                                                   font-medium
                                                   text-zinc-700
                                                   hover:bg-zinc-50
                                                   dark:border-zinc-800
                                                   dark:text-zinc-200
                                                   dark:hover:bg-zinc-900">

                                            Cancelar

                                        </button>

                                        <button
                                            type="submit"
                                            :disabled="enviando"
                                            @class([
                                                'rounded-lg px-4 py-2
                                                 text-sm font-semibold
                                                 text-white
                                                 disabled:opacity-60',

                                                'bg-rose-600 hover:bg-rose-700'
                                                    => $escribeStock,

                                                'bg-zinc-900 hover:bg-zinc-800
                                                 dark:bg-white
                                                 dark:text-zinc-900'
                                                    => !$escribeStock,
                                            ])>

                                            {{ $escribeStock
                                                ? 'Sincronizar y escribir'
                                                : 'Sincronizar' }}

                                        </button>

                                    </form>

                                </div>


                                {{-- PROCESANDO --}}

                                <div
                                    x-show="enviando"
                                    class="py-8 text-center">

                                    <flux:icon
                                        name="arrow-path"
                                        class="mx-auto h-12 w-12
                                               animate-spin
                                               text-zinc-500"
                                    />

                                    <h2 class="mt-5 text-lg
                                               font-semibold
                                               text-zinc-900
                                               dark:text-white">

                                        Sincronizando...

                                    </h2>

                                    <p class="mt-2 text-sm
                                              text-zinc-600
                                              dark:text-zinc-400">

                                        Consultando el ERP y
                                        Mercado Libre.

                                    </p>

                                    <p class="mt-1 text-xs
                                              text-zinc-600
                                              dark:text-zinc-400">

                                        No cierre ni recargue esta
                                        ventana mientras termina
                                        el proceso.

                                    </p>

                                </div>

                            </div>

                        </div>

                    </div>

                @endif

            @endcan

        </div>

    </div>


    {{-- ============================================================
        MENSAJES DE SESIÓN
    ============================================================ --}}

    @if (session()->has('estado'))

        <div class="rounded-lg border border-emerald-200
                    bg-emerald-50 px-4 py-3
                    text-sm text-emerald-800
                    dark:border-emerald-900/40
                    dark:bg-emerald-900/20
                    dark:text-emerald-300">

            {{ session('estado') }}

        </div>

    @endif

    @if (session()->has('error'))

        <div class="rounded-lg border border-rose-200
                    bg-rose-50 px-4 py-3
                    text-sm text-rose-800
                    dark:border-rose-900/40
                    dark:bg-rose-900/20
                    dark:text-rose-300">

            {{ session('error') }}

        </div>

    @endif


    {{-- ============================================================
        ALERTA DE CORRIDA PROGRAMADA
    ============================================================ --}}

    @if ($programadaDeHoy)

        <div class="flex items-start gap-3 rounded-xl
                    border border-rose-200 bg-rose-50 p-4
                    dark:border-rose-900/40
                    dark:bg-rose-900/20">

            <flux:icon
                name="exclamation-circle"
                class="h-5 w-5 shrink-0
                       text-rose-600 dark:text-rose-400"
            />

            <div>

                <h3 class="text-sm font-semibold
                           text-rose-800 dark:text-rose-200">

                    Problema con la sincronización programada

                </h3>

                <div class="mt-1 text-sm text-rose-700
                            dark:text-rose-300">

                    @if ($programadaDeHoy['estado'] === 'faltante')

                        <p>
                            La corrida programada de hoy a las
                            <strong>{{ $horaProgramada }}</strong>
                            no se ejecutó.
                        </p>

                        <p class="mt-1">
                            Revise que el servidor tenga activa
                            la tarea:
                        </p>

                        <code class="mt-2 inline-block rounded
                                     bg-rose-100 px-2 py-1
                                     font-mono text-xs
                                     dark:bg-rose-950">

                            php artisan schedule:run

                        </code>

                        <p class="mt-2">
                            Mientras tanto puede ejecutar
                            la sincronización manualmente
                            si tiene el permiso correspondiente.
                        </p>

                    @else

                        <p>
                            La corrida programada de hoy
                            a las {{ $horaProgramada }} falló.
                        </p>

                        @if ($programadaDeHoy['corrida']->mensaje)

                            <p class="mt-1">
                                {{ $programadaDeHoy['corrida']->mensaje }}
                            </p>

                        @endif

                        <p class="mt-1">
                            Revise la conexión con Merlin Admin
                            y Mercado Libre.
                        </p>

                    @endif

                </div>

            </div>

        </div>

    @endif


    {{-- ============================================================
        ALERTA DE ÚLTIMA CORRIDA
    ============================================================ --}}

    @if ($masReciente)

        <div @class([
            'flex items-start gap-3 rounded-xl border p-4 text-sm',

            'border-rose-200 bg-rose-50 text-rose-800
             dark:border-rose-900/40 dark:bg-rose-900/20
             dark:text-rose-300'
                => $masReciente->estado ===
                    \App\Models\SincronizacionCorrida::ESTADO_FALLIDA,

            'border-amber-200 bg-amber-50 text-amber-800
             dark:border-amber-900/40 dark:bg-amber-900/20
             dark:text-amber-300'
                => $masReciente->estado !==
                    \App\Models\SincronizacionCorrida::ESTADO_FALLIDA,
        ])>

            <flux:icon
                name="exclamation-triangle"
                class="h-5 w-5 shrink-0"
            />

            <div>

                <p class="font-medium">

                    Corrida #{{ $masReciente->id }}
                    · {{ $masReciente->etiqueta() }}

                </p>

                <p class="mt-1">

                    Iniciada el

                    {{ $masReciente->iniciada_at
                        ?->copy()
                        ->timezone('America/Bogota')
                        ->format('d/m/Y g:i a') ?? '—' }}

                </p>

                @if ($masReciente->mensaje)

                    <p class="mt-1">
                        {{ $masReciente->mensaje }}
                    </p>

                @endif

                @if ($corridaEnCurso)

                    <p class="mt-2 text-xs">

                        La información se actualizará
                        automáticamente cada 15 segundos.

                    </p>

                @elseif (
                    $masReciente->estado ===
                    \App\Models\SincronizacionCorrida::ESTADO_EN_CURSO
                )

                    <p class="mt-2 text-xs">

                        La corrida superó el tiempo de espera.
                        Revise su estado antes de ejecutar otra.

                    </p>

                @endif

            </div>

        </div>

    @endif


    {{-- ============================================================
        ESTADO GENERAL
    ============================================================ --}}

    <div class="grid grid-cols-1 gap-4
                sm:grid-cols-2 xl:grid-cols-4">

        {{-- ÚLTIMA CORRIDA --}}

        <div class="rounded-xl border border-zinc-200
                    bg-white p-4 shadow-sm
                    dark:border-zinc-800 dark:bg-zinc-950">

            <div class="flex items-center justify-between">

                <p class="text-sm font-medium
                          text-zinc-600 dark:text-zinc-400">

                    Última corrida

                </p>

                <flux:icon
                    name="clock"
                    class="h-5 w-5 text-zinc-500"
                />

            </div>

            @if ($ultima)

                <div class="mt-3 text-xl font-semibold
                            text-zinc-900 dark:text-white">

                    <a href="{{ route('meli.sincronizacion.show', $ultima) }}"
                        class="hover:underline">

                        #{{ $ultima->id }}

                    </a>

                    ·

                    {{ $ultima->iniciada_at
                        ?->copy()
                        ->timezone('America/Bogota')
                        ->format('d/m g:i a') ?? '—' }}

                </div>

                <div class="mt-2 flex flex-wrap
                            items-center gap-2">

                    <span class="text-xs text-zinc-600
                                 dark:text-zinc-400">

                        {{ $quien($ultima) }}

                    </span>

                    <span class="rounded-full px-2 py-1
                                 text-xs font-medium
                                 {{ $estadoClase($ultima) }}">

                        {{ $ultima->etiqueta() }}

                    </span>

                </div>

            @else

                <p class="mt-3 text-2xl font-semibold
                          text-zinc-900 dark:text-white">

                    —

                </p>

                <p class="mt-1 text-xs text-zinc-600
                          dark:text-zinc-400">

                    Ninguna corrida ha comparado todavía.

                </p>

            @endif

        </div>


        {{-- PRÓXIMA PROGRAMADA --}}

        <div class="rounded-xl border border-zinc-200
                    bg-white p-4 shadow-sm
                    dark:border-zinc-800 dark:bg-zinc-950">

            <div class="flex items-center justify-between">

                <p class="text-sm font-medium
                          text-zinc-600 dark:text-zinc-400">

                    Próxima programada

                </p>

                <flux:icon
                    name="calendar-days"
                    class="h-5 w-5 text-zinc-500"
                />

            </div>

            <div class="mt-3 text-xl font-semibold
                        text-zinc-900 dark:text-white">

                {{ $proxima->format('d/m/Y') }}

            </div>

            <div class="mt-1 text-sm font-medium
                        text-zinc-700 dark:text-zinc-300">

                {{ $proxima->format('g:i a') }}

            </div>

            <p class="mt-1 text-xs text-zinc-600
                      dark:text-zinc-400">

                Todos los días · Hora de Colombia

            </p>

        </div>


        {{-- CONFIGURACIÓN DE ESCRITURA --}}

        <div class="rounded-xl border border-zinc-200
                    bg-white p-4 shadow-sm
                    dark:border-zinc-800 dark:bg-zinc-950">

            <div class="flex items-center justify-between">

                <p class="text-sm font-medium
                          text-zinc-600 dark:text-zinc-400">

                    Configuración de escritura

                </p>

                <flux:icon
                    name="cog-6-tooth"
                    class="h-5 w-5 text-zinc-500"
                />

            </div>

            <div class="mt-4 space-y-3">

                {{-- STOCK --}}

                <div class="flex items-center justify-between gap-2">

                    <span class="text-sm font-medium
                                 text-zinc-800 dark:text-zinc-200">

                        Stock

                    </span>

                    <span @class([
                        'rounded-full px-2 py-1 text-xs font-medium',

                        'bg-emerald-100 text-emerald-800
                         dark:bg-emerald-900/30 dark:text-emerald-300'
                            => $escribeStock,

                        'bg-zinc-100 text-zinc-700
                         dark:bg-zinc-800 dark:text-zinc-300'
                            => !$escribeStock,
                    ])>

                        {{ $escribeStock
                            ? 'Escritura activa'
                            : 'Solo lectura' }}

                    </span>

                </div>

                <div class="border-t border-zinc-100
                            dark:border-zinc-800"></div>

                {{-- PRECIO --}}

                <div class="flex items-center justify-between gap-2">

                    <span class="text-sm font-medium
                                 text-zinc-800 dark:text-zinc-200">

                        Precio

                    </span>

                    <span class="rounded-full bg-zinc-100
                                 px-2 py-1 text-xs font-medium
                                 text-zinc-700 dark:bg-zinc-800
                                 dark:text-zinc-300">

                        Solo lectura

                    </span>

                </div>

                @if ($escribePrecio)

                    <p class="text-xs text-amber-700
                              dark:text-amber-400">

                        Escritura de precios habilitada en
                        configuración, pero sin implementación.

                    </p>

                @endif

            </div>

        </div>


        {{-- RESULTADOS DE ESCRITURA --}}

        <div class="rounded-xl border border-zinc-200
                    bg-white p-4 shadow-sm
                    dark:border-zinc-800 dark:bg-zinc-950">

            <div class="flex items-center justify-between">

                <p class="text-sm font-medium
                          text-zinc-600 dark:text-zinc-400">

                    Bolsillos escritos

                </p>

                <flux:icon
                    name="cube"
                    class="h-5 w-5 text-zinc-500"
                />

            </div>

            <div class="mt-3 text-3xl font-semibold
                        text-zinc-900 dark:text-white">

                {{ $ultima
                    ? number_format(
                        $ultima->bolsillos_escritos, 0, ',', '.'
                    )
                    : '—' }}

            </div>

            @if ($ultima)

                <p @class([
                    'mt-1 text-xs',

                    'text-rose-600 dark:text-rose-400'
                        => $ultima->bolsillos_con_error > 0,

                    'text-zinc-600 dark:text-zinc-400'
                        => $ultima->bolsillos_con_error == 0,
                ])>

                    {{ number_format(
                        $ultima->bolsillos_con_error, 0, ',', '.'
                    ) }}

                    con error

                </p>

            @endif

        </div>

    </div>


    {{-- ============================================================
        RESULTADOS DE LA ÚLTIMA CORRIDA
    ============================================================ --}}

    @if ($ultima)

        <div class="space-y-3">

            <div>

                <h2 class="text-base font-semibold
                           text-zinc-900 dark:text-white">

                    Resultado de la última corrida

                </h2>

                <p class="mt-1 text-xs text-zinc-600
                          dark:text-zinc-400">

                    Comparación de inventario entre Merlin
                    y Mercado Libre.

                </p>

            </div>

            @php
                $indicadores = [

                    [
                        'titulo' => 'Productos de Merlin',
                        'valor' => $ultima->productos_erp,
                        'descripcion' => 'Productos del ERP',
                        'icono' => 'cube',
                        'url' => null,
                    ],

                    [
                        'titulo' => 'Coinciden',
                        'valor' => $coinciden,
                        'descripcion' => 'Referencias sin diferencia',
                        'icono' => 'check-circle',
                        'url' => null,
                    ],

                    [
                        'titulo' => 'Omitidos',
                        'valor' => $omitidos,
                        'descripcion' => 'Bolsillos no escritos',
                        'icono' => 'exclamation-circle',
                        'url' => route('meli.inventario.pendientes'),
                    ],

                    [
                        'titulo' => 'Sin publicación',
                        'valor' => $ultima->referencias_sin_publicacion,
                        'descripcion' => 'Referencias de Merlin',
                        'icono' => 'document-magnifying-glass',
                        'url' => route(
                            'meli.inventario.pendientes',
                            ['motivo' => 'sin_publicacion']
                        ),
                    ],

                    [
                        'titulo' => 'Sin referencia en Merlin',
                        'valor' => $ultima->publicaciones_sin_referencia_erp,
                        'descripcion' => 'SKUs de Mercado Libre',
                        'icono' => 'link-slash',
                        'url' => route(
                            'meli.inventario.pendientes',
                            ['motivo' => 'sin_referencia']
                        ),
                    ],

                ];
            @endphp

            <div class="grid grid-cols-1 gap-4
                        sm:grid-cols-2 xl:grid-cols-5">

                @foreach ($indicadores as $indicador)

                    <div class="relative rounded-xl
                                border border-zinc-200
                                bg-white p-4 shadow-sm
                                dark:border-zinc-800
                                dark:bg-zinc-950
                                {{ $indicador['url']
                                    ? 'transition hover:border-zinc-400'
                                    : '' }}">

                        @if ($indicador['url'])

                            <a
                                href="{{ $indicador['url'] }}"
                                aria-label="{{ $indicador['titulo'] }}"
                                class="absolute inset-0 rounded-xl">
                            </a>

                        @endif

                        <div class="flex items-start
                                    justify-between gap-2">

                            <p class="text-sm font-medium
                                      text-zinc-600
                                      dark:text-zinc-400">

                                {{ $indicador['titulo'] }}

                            </p>

                            <flux:icon
                                :name="$indicador['icono']"
                                class="h-5 w-5 shrink-0
                                       text-zinc-500"
                            />

                        </div>

                        <div class="mt-3 text-3xl font-semibold
                                    tracking-tight text-zinc-900
                                    dark:text-white">

                            {{ number_format(
                                $indicador['valor'], 0, ',', '.'
                            ) }}

                        </div>

                        <p class="mt-1 text-xs text-zinc-600
                                  dark:text-zinc-400">

                            {{ $indicador['descripcion'] }}

                        </p>

                        @if ($indicador['url'])

                            <div class="mt-3 flex items-center
                                        gap-1 text-xs font-medium
                                        text-blue-600
                                        dark:text-blue-400">

                                Ver pendientes

                                <flux:icon
                                    name="arrow-right"
                                    class="h-3 w-3"
                                />

                            </div>

                        @endif

                    </div>

                @endforeach

            </div>

        </div>

    @endif


    {{-- ============================================================
        HISTORIAL DE SINCRONIZACIONES
    ============================================================ --}}

    <div class="overflow-hidden rounded-xl
                border border-zinc-200 bg-white shadow-sm
                dark:border-zinc-800 dark:bg-zinc-950">

        {{-- ENCABEZADO TABLA --}}

        <div class="flex flex-col gap-3 border-b
                    border-zinc-200 px-4 py-4
                    dark:border-zinc-800
                    sm:flex-row sm:items-center
                    sm:justify-between">

            <div>

                <h2 class="text-base font-semibold
                           text-zinc-900 dark:text-white">

                    Historial de sincronizaciones

                </h2>

                <p class="mt-1 text-xs text-zinc-600
                          dark:text-zinc-400">

                    Consulte las corridas automáticas y manuales.

                </p>

            </div>

            <div class="flex items-center gap-2">

                <label for="perPage"
                    class="text-xs font-medium
                           text-zinc-600 dark:text-zinc-400">

                    Registros:

                </label>

                <select
                    id="perPage"
                    wire:model.live="perPage"
                    class="rounded-lg border border-zinc-200
                           bg-white px-3 py-2 text-sm
                           text-zinc-900 outline-none
                           dark:border-zinc-800
                           dark:bg-zinc-950 dark:text-white">

                    <option value="20">20</option>
                    <option value="50">50</option>
                    <option value="100">100</option>

                </select>

            </div>

        </div>


        {{-- TABLA --}}

        <div class="overflow-x-auto">

            <table class="min-w-full text-left text-sm
                          text-zinc-700 dark:text-zinc-300">

                <thead class="bg-zinc-50 text-xs uppercase
                              text-zinc-600
                              dark:bg-zinc-900/50
                              dark:text-zinc-300">

                    <tr>

                        <th class="whitespace-nowrap px-4 py-3">
                            Corrida
                        </th>

                        <th class="whitespace-nowrap px-4 py-3">
                            Fecha
                        </th>

                        <th class="whitespace-nowrap px-4 py-3">
                            Hora
                        </th>

                        <th class="whitespace-nowrap px-4 py-3">
                            Origen
                        </th>

                        <th class="whitespace-nowrap px-4 py-3">
                            Modo
                        </th>

                        <th class="whitespace-nowrap px-4 py-3">
                            Estado
                        </th>

                        <th class="whitespace-nowrap px-4 py-3
                                   text-right">
                            Con diferencia
                        </th>

                        <th class="whitespace-nowrap px-4 py-3
                                   text-right">
                            Escritos
                        </th>

                        <th class="whitespace-nowrap px-4 py-3
                                   text-right">
                            Con error
                        </th>

                        <th class="whitespace-nowrap px-4 py-3
                                   text-right">
                            Acciones
                        </th>

                    </tr>

                </thead>

                <tbody
                    wire:loading.class="opacity-50"
                    wire:target="perPage,actualizar"
                    class="divide-y divide-zinc-100
                           dark:divide-zinc-800">

                    @forelse ($corridas as $c)

                        <tr
                            wire:key="corrida-{{ $c->id }}"
                            class="transition hover:bg-zinc-50
                                   dark:hover:bg-zinc-900/30">

                            {{-- CORRIDA --}}

                            <td class="whitespace-nowrap
                                       px-4 py-3">

                                <a
                                    href="{{ route('meli.sincronizacion.show', $c) }}"
                                    class="font-mono font-semibold
                                           text-blue-600
                                           hover:underline
                                           dark:text-blue-400">

                                    #{{ $c->id }}

                                </a>

                            </td>


                            {{-- FECHA --}}

                            <td class="whitespace-nowrap
                                       px-4 py-3 font-mono text-xs">

                                {{ $c->iniciada_at
                                    ?->copy()
                                    ->timezone('America/Bogota')
                                    ->format('d/m/Y') ?? '—' }}

                            </td>


                            {{-- HORA --}}

                            <td class="whitespace-nowrap
                                       px-4 py-3 font-mono text-xs">

                                {{ $c->iniciada_at
                                    ?->copy()
                                    ->timezone('America/Bogota')
                                    ->format('g:i a') ?? '—' }}

                            </td>


                            {{-- ORIGEN --}}

                            <td class="whitespace-nowrap px-4 py-3">

                                {{ $quien($c) }}

                            </td>


                            {{-- MODO --}}

                            <td class="whitespace-nowrap px-4 py-3">

                                <span @class([
                                    'rounded-full px-2 py-1
                                     text-xs font-medium',

                                    'bg-zinc-100 text-zinc-700
                                     dark:bg-zinc-800
                                     dark:text-zinc-300'
                                        => $c->simulacion,

                                    'bg-blue-100 text-blue-800
                                     dark:bg-blue-900/30
                                     dark:text-blue-300'
                                        => !$c->simulacion,
                                ])>

                                    {{ $c->simulacion
                                        ? 'Simulación'
                                        : 'Escritura' }}

                                </span>

                            </td>


                            {{-- ESTADO --}}

                            <td class="whitespace-nowrap px-4 py-3">

                                <span class="inline-flex items-center
                                             gap-1.5 rounded-full
                                             px-2.5 py-1
                                             text-xs font-medium
                                             {{ $estadoClase($c) }}">

                                    @if (
                                        $c->estado ===
                                        \App\Models\SincronizacionCorrida::ESTADO_EN_CURSO
                                    )

                                        <flux:icon
                                            name="arrow-path"
                                            class="h-3 w-3 animate-spin"
                                        />

                                    @else

                                        <span class="h-1.5 w-1.5
                                                     rounded-full
                                                     bg-current">
                                        </span>

                                    @endif

                                    {{ $c->etiqueta() }}

                                </span>

                            </td>


                            {{-- CON DIFERENCIA --}}

                            <td class="whitespace-nowrap px-4 py-3
                                       text-right font-mono">

                                {{ number_format(
                                    $c->referencias_con_cambio, 0, ',', '.'
                                ) }}

                            </td>


                            {{-- ESCRITOS --}}

                            <td class="whitespace-nowrap px-4 py-3
                                       text-right font-mono">

                                {{ $c->simulacion
                                    ? '—'
                                    : number_format(
                                        $c->bolsillos_escritos, 0, ',', '.'
                                    ) }}

                            </td>


                            {{-- ERRORES --}}

                            <td @class([
                                'whitespace-nowrap px-4 py-3
                                 text-right font-mono',

                                'font-semibold text-rose-600
                                 dark:text-rose-400'
                                    => !$c->simulacion
                                        && $c->bolsillos_con_error > 0,
                            ])>

                                {{ $c->simulacion
                                    ? '—'
                                    : number_format(
                                        $c->bolsillos_con_error, 0, ',', '.'
                                    ) }}

                            </td>


                            {{-- ACCIONES --}}

                            <td class="whitespace-nowrap
                                       px-4 py-3 text-right">

                                <a
                                    href="{{ route('meli.sincronizacion.show', $c) }}"
                                    class="inline-flex items-center
                                           gap-1.5 rounded-lg
                                           border border-zinc-200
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

                        <tr>

                            <td colspan="10"
                                class="px-6 py-14 text-center">

                                <div class="mx-auto flex
                                            max-w-md flex-col
                                            items-center">

                                    <div class="mb-3 flex h-14 w-14
                                                items-center
                                                justify-center
                                                rounded-full
                                                bg-zinc-100
                                                dark:bg-zinc-900">

                                        <flux:icon
                                            name="arrow-path"
                                            class="h-7 w-7
                                                   text-zinc-500"
                                        />

                                    </div>

                                    <p class="font-medium
                                              text-zinc-900
                                              dark:text-zinc-200">

                                        Sin sincronizaciones registradas

                                    </p>

                                    <p class="mt-2 text-sm
                                              text-zinc-600
                                              dark:text-zinc-400">

                                        Todavía no se ha ejecutado
                                        ninguna corrida.

                                        Puede ejecutar una sincronización
                                        manual, si tiene autorización,
                                        o esperar la programada.

                                    </p>

                                </div>

                            </td>

                        </tr>

                    @endforelse

                </tbody>

            </table>

        </div>


        {{-- RESUMEN --}}

        <div class="flex flex-col gap-2 border-t
                    border-zinc-200 px-4 py-3
                    text-xs text-zinc-600
                    dark:border-zinc-800 dark:text-zinc-400
                    sm:flex-row sm:items-center
                    sm:justify-between">

            <div>

                Total de corridas:

                <span class="font-semibold text-zinc-800
                             dark:text-zinc-200">

                    {{ number_format(
                        $corridas->total(), 0, ',', '.'
                    ) }}

                </span>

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

        @if ($corridas->hasPages())

            <div class="border-t border-zinc-200
                        px-4 py-4 dark:border-zinc-800">

                {{ $corridas->links() }}

            </div>

        @endif

    </div>

</div>