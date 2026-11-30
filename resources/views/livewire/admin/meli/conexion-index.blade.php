<div class="space-y-6">

    {{-- ============================================================
        ENCABEZADO
    ============================================================ --}}

    <div class="flex flex-col gap-4
                sm:flex-row sm:items-center sm:justify-between">

        <div>
            <p class="mb-1 text-xs font-medium uppercase tracking-wider
                      text-zinc-500 dark:text-zinc-400">

                Tecnología / Mercado Libre

            </p>

            <h1 class="text-xl font-semibold text-zinc-900 dark:text-white">
                Conexión Mercado Libre
            </h1>

            <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">
                Administra las cuentas autorizadas para operar desde Merlin.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">

            {{-- ACTUALIZAR --}}

            <button
                type="button"
                wire:click="actualizar"
                wire:loading.attr="disabled"
                wire:target="actualizar"
                class="inline-flex items-center justify-center gap-2
                       rounded-lg border border-zinc-200
                       px-4 py-2 text-sm font-medium text-zinc-700
                       hover:bg-zinc-50 disabled:opacity-60
                       dark:border-zinc-800 dark:text-zinc-200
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

            {{-- CONECTAR CUENTA --}}

            @can('meli.conectar')

                @if ($credencialesListas)

                    <a
                        href="{{ route('meli.conectar') }}"
                        class="inline-flex items-center justify-center
                               gap-2 rounded-lg bg-zinc-900
                               px-4 py-2 text-sm font-medium text-white
                               hover:bg-zinc-800 dark:bg-white
                               dark:text-zinc-900 dark:hover:bg-zinc-200">

                        <flux:icon name="plus" class="h-4 w-4" />

                        {{ $cuentas->isEmpty()
                            ? 'Conectar cuenta'
                            : 'Conectar otra cuenta' }}

                    </a>

                @else

                    <button
                        type="button"
                        disabled
                        class="inline-flex cursor-not-allowed
                               items-center justify-center gap-2
                               rounded-lg bg-zinc-100 px-4 py-2
                               text-sm font-medium text-zinc-400
                               dark:bg-zinc-900 dark:text-zinc-600">

                        <flux:icon name="plus" class="h-4 w-4" />

                        Conectar cuenta

                    </button>

                @endif

            @endcan

        </div>

    </div>


    {{-- ============================================================
        MENSAJES DE SESIÓN
    ============================================================ --}}

    @if (session()->has('success'))

        <div class="rounded-lg border border-emerald-200
                    bg-emerald-50 px-4 py-3 text-sm text-emerald-800
                    dark:border-emerald-900/40 dark:bg-emerald-900/20
                    dark:text-emerald-200">

            {{ session('success') }}

        </div>

    @endif

    @if (session()->has('error'))

        <div class="rounded-lg border border-rose-200
                    bg-rose-50 px-4 py-3 text-sm text-rose-800
                    dark:border-rose-900/40 dark:bg-rose-900/20
                    dark:text-rose-200">

            {{ session('error') }}

        </div>

    @endif


    {{-- ============================================================
        INDICADORES
    ============================================================ --}}

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">

        {{-- TOTAL CUENTAS --}}

        <div class="rounded-xl border border-zinc-200
                    bg-white p-4 shadow-sm
                    dark:border-zinc-800 dark:bg-zinc-950">

            <div class="flex items-center justify-between">

                <p class="text-sm font-medium text-zinc-500
                          dark:text-zinc-400">

                    Total cuentas

                </p>

                <flux:icon
                    name="users"
                    class="h-5 w-5 text-zinc-400"
                />

            </div>

            <div class="mt-3 text-3xl font-semibold
                        tracking-tight text-zinc-900 dark:text-white">

                {{ number_format($totalCuentas, 0, ',', '.') }}

            </div>

            <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                Cuentas registradas
            </p>

        </div>


        {{-- CUENTAS ACTIVAS --}}

        <div class="rounded-xl border border-zinc-200
                    bg-white p-4 shadow-sm
                    dark:border-zinc-800 dark:bg-zinc-950">

            <div class="flex items-center justify-between">

                <p class="text-sm font-medium text-zinc-500
                          dark:text-zinc-400">

                    Cuentas activas

                </p>

                <flux:icon
                    name="link"
                    class="h-5 w-5 text-zinc-400"
                />

            </div>

            <div class="mt-3 text-3xl font-semibold
                        tracking-tight text-zinc-900 dark:text-white">

                {{ number_format($totalActivas, 0, ',', '.') }}

            </div>

            <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                Cuentas operativas
            </p>

        </div>


        {{-- CUENTAS CAÍDAS --}}

        <div class="rounded-xl border border-zinc-200
                    bg-white p-4 shadow-sm
                    dark:border-zinc-800 dark:bg-zinc-950">

            <div class="flex items-center justify-between">

                <p class="text-sm font-medium text-zinc-500
                          dark:text-zinc-400">

                    Reautorización

                </p>

                <flux:icon
                    name="exclamation-triangle"
                    class="h-5 w-5 text-zinc-400"
                />

            </div>

            <div @class([
                'mt-3 text-3xl font-semibold tracking-tight',
                'text-rose-600 dark:text-rose-400' => $totalCaidas > 0,
                'text-zinc-900 dark:text-white' => $totalCaidas === 0,
            ])>

                {{ number_format($totalCaidas, 0, ',', '.') }}

            </div>

            <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                Cuentas que requieren atención
            </p>

        </div>

    </div>


    {{-- ============================================================
        ALERTA DE CREDENCIALES
    ============================================================ --}}

    @unless ($credencialesListas)

        <div class="flex items-start gap-3 rounded-xl
                    border border-amber-200 bg-amber-50 p-4
                    dark:border-amber-900/40 dark:bg-amber-900/20">

            <flux:icon
                name="exclamation-triangle"
                class="mt-0.5 h-5 w-5 shrink-0
                       text-amber-600 dark:text-amber-400"
            />

            <div>

                <p class="text-sm font-semibold text-amber-800
                          dark:text-amber-200">

                    Credenciales no configuradas

                </p>

                <p class="mt-1 text-sm text-amber-700
                          dark:text-amber-300">

                    Faltan credenciales en el archivo
                    <span class="font-mono">.env</span>:

                    <span class="font-mono">MELI_APP_ID</span>,
                    <span class="font-mono">MELI_SECRET_KEY</span> y
                    <span class="font-mono">MELI_REDIRECT_URI</span>.

                    Sin ellas no se puede iniciar la autorización.

                </p>

            </div>

        </div>

    @endunless


    {{-- ============================================================
        ALERTA DE CUENTAS CAÍDAS
    ============================================================ --}}

    @if ($totalCaidas > 0)

        <div class="flex items-start gap-3 rounded-xl
                    border border-rose-200 bg-rose-50 p-4
                    dark:border-rose-900/40 dark:bg-rose-900/20">

            <flux:icon
                name="exclamation-circle"
                class="mt-0.5 h-5 w-5 shrink-0
                       text-rose-600 dark:text-rose-400"
            />

            <div>

                <p class="text-sm font-semibold
                          text-rose-800 dark:text-rose-200">

                    {{ $totalCaidas }}
                    {{ $totalCaidas === 1
                        ? 'cuenta requiere atención'
                        : 'cuentas requieren atención' }}

                </p>

                <p class="mt-1 text-sm text-rose-700 dark:text-rose-300">

                    Las cuentas indicadas dejaron de operar y necesitan
                    una nueva autorización.

                    Mercado Libre puede revocar las credenciales por
                    cambios de contraseña, desvinculación de dispositivos
                    o períodos prolongados sin uso.

                </p>

            </div>

        </div>

    @endif


    {{-- ============================================================
        TABLA DE CUENTAS
    ============================================================ --}}

    <div class="overflow-hidden rounded-xl border border-zinc-200
                bg-white shadow-sm dark:border-zinc-800
                dark:bg-zinc-950">

        {{-- ENCABEZADO TABLA --}}

        <div class="border-b border-zinc-200 px-4 py-4
                    dark:border-zinc-800">

            <h2 class="text-sm font-semibold
                       text-zinc-900 dark:text-white">

                Cuentas autorizadas

            </h2>

            <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                Estado de conexión y vigencia de las credenciales.
            </p>

        </div>


        <div class="overflow-x-auto">

            <table class="min-w-full text-left text-sm
                          text-zinc-700 dark:text-zinc-300">

                <thead class="bg-zinc-50 text-xs uppercase
                              text-zinc-600 dark:bg-zinc-900/50
                              dark:text-zinc-300">

                    <tr>

                        <th class="whitespace-nowrap px-4 py-3">
                            Vendedor
                        </th>

                        <th class="whitespace-nowrap px-4 py-3">
                            Seller ID
                        </th>

                        <th class="whitespace-nowrap px-4 py-3">
                            Estado
                        </th>

                        <th class="whitespace-nowrap px-4 py-3">
                            Vencimiento token
                        </th>

                        <th class="whitespace-nowrap px-4 py-3">
                            Última sincronización
                        </th>

                        <th class="whitespace-nowrap px-4 py-3">
                            Autorizado por
                        </th>

                        <th class="whitespace-nowrap px-4 py-3 text-right">
                            Acciones
                        </th>

                    </tr>

                </thead>


                <tbody
                    wire:loading.class="opacity-50"
                    wire:target="actualizar"
                    class="divide-y divide-zinc-100
                           dark:divide-zinc-800">

                    @forelse ($cuentas as $cuenta)

                        <tr
                            wire:key="meli-cuenta-{{ $cuenta->getKey() }}"
                            class="transition hover:bg-zinc-50
                                   dark:hover:bg-zinc-900/30">

                            {{-- VENDEDOR --}}

                            <td class="whitespace-nowrap px-4 py-4">

                                <div class="flex items-center gap-3">

                                    <div class="flex h-10 w-10 shrink-0
                                                items-center justify-center
                                                rounded-lg bg-zinc-100
                                                dark:bg-zinc-900">

                                        <flux:icon
                                            name="building-storefront"
                                            class="h-5 w-5 text-zinc-500
                                                   dark:text-zinc-400"
                                        />

                                    </div>

                                    <div>

                                        <p class="font-semibold
                                                  text-zinc-900
                                                  dark:text-white">

                                            {{ $cuenta->nickname ?? '—' }}

                                        </p>

                                        <p class="text-xs text-zinc-500
                                                  dark:text-zinc-400">

                                            Mercado Libre

                                        </p>

                                    </div>

                                </div>

                            </td>


                            {{-- SELLER ID --}}

                            <td class="whitespace-nowrap px-4 py-4
                                       font-mono text-xs font-medium">

                                {{ $cuenta->seller_id }}

                            </td>


                            {{-- ESTADO --}}

                            <td class="px-4 py-4">

                                <div class="flex items-center gap-2
                                            whitespace-nowrap">

                                    @switch($cuenta->estado)

                                        @case(\App\Models\MeliCuenta::ESTADO_ACTIVA)

                                            <flux:icon
                                                name="check-circle"
                                                class="h-4 w-4 text-zinc-500"
                                            />

                                            <span>Activa</span>

                                            @break

                                        @case(\App\Models\MeliCuenta::ESTADO_REQUIERE_REAUTORIZACION)

                                            <flux:icon
                                                name="exclamation-circle"
                                                class="h-4 w-4 text-zinc-500"
                                            />

                                            <span>
                                                Requiere reautorización
                                            </span>

                                            @break

                                        @case(\App\Models\MeliCuenta::ESTADO_REVOCADA)

                                            <flux:icon
                                                name="x-circle"
                                                class="h-4 w-4 text-zinc-500"
                                            />

                                            <span>Revocada</span>

                                            @break

                                        @default

                                            {{ $cuenta->estado }}

                                    @endswitch

                                </div>

                                @if ($cuenta->ultimo_error)

                                    <p class="mt-1 max-w-xs break-words
                                              text-xs text-zinc-500
                                              dark:text-zinc-400">

                                        {{ $cuenta->ultimo_error }}

                                    </p>

                                @endif

                            </td>


                            {{-- VENCIMIENTO TOKEN --}}

                            <td class="whitespace-nowrap px-4 py-4">

                                <p class="font-mono text-xs">

                                    {{ $cuenta->expires_at
                                        ?->copy()
                                        ->timezone('America/Bogota')
                                        ->format('d/m/Y H:i') ?? '—' }}

                                </p>

                                @if ($cuenta->expires_at && $cuenta->necesitaRefresco())

                                    <p class="mt-1 text-xs text-zinc-500
                                              dark:text-zinc-400">

                                        Se refresca en la próxima llamada

                                    </p>

                                @endif

                            </td>


                            {{-- ÚLTIMA SINCRONIZACIÓN --}}

                            <td class="whitespace-nowrap px-4 py-4
                                       font-mono text-xs text-zinc-500
                                       dark:text-zinc-400">

                                {{ $cuenta->ultima_sincronizacion_at
                                    ?->copy()
                                    ->timezone('America/Bogota')
                                    ->format('d/m/Y H:i') ?? 'Nunca' }}

                            </td>


                            {{-- AUTORIZADO POR --}}

                            <td class="whitespace-nowrap px-4 py-4
                                       text-xs text-zinc-500
                                       dark:text-zinc-400">

                                {{ $cuenta->conectadoPor?->name ?? '—' }}

                            </td>


                            {{-- ACCIONES --}}

                            <td class="whitespace-nowrap px-4 py-4
                                       text-right">

                                @can('meli.conectar')

                                    @if ($credencialesListas)

                                        <a
                                            href="{{ route('meli.conectar') }}"
                                            class="inline-flex items-center
                                                   justify-center gap-2
                                                   rounded-lg border
                                                   border-zinc-200
                                                   px-3 py-1.5 text-xs
                                                   font-medium text-zinc-700
                                                   hover:bg-zinc-50
                                                   dark:border-zinc-700
                                                   dark:text-zinc-200
                                                   dark:hover:bg-zinc-900">

                                            <flux:icon
                                                name="arrow-path"
                                                class="h-3.5 w-3.5"
                                            />

                                            Reautorizar

                                        </a>

                                    @else

                                        <span class="text-xs text-zinc-400">
                                            No disponible
                                        </span>

                                    @endif

                                @else

                                    <span class="text-xs text-zinc-400">
                                        Sin permisos
                                    </span>

                                @endcan

                            </td>

                        </tr>

                    @empty

                        {{-- SIN CUENTAS --}}

                        <tr>

                            <td colspan="7" class="px-6 py-16 text-center">

                                <div class="mx-auto flex max-w-md
                                            flex-col items-center">

                                    <div class="mb-4 flex h-14 w-14
                                                items-center justify-center
                                                rounded-full bg-zinc-100
                                                dark:bg-zinc-900">

                                        <flux:icon
                                            name="link"
                                            class="h-7 w-7 text-zinc-400"
                                        />

                                    </div>

                                    <p class="font-medium text-zinc-900
                                              dark:text-zinc-200">

                                        Sin cuentas conectadas

                                    </p>

                                    <p class="mt-2 text-sm text-zinc-500
                                              dark:text-zinc-400">

                                        Autoriza una cuenta para que Merlin
                                        pueda leer y actualizar sus
                                        publicaciones en Mercado Libre.

                                    </p>

                                    @can('meli.conectar')

                                        @if ($credencialesListas)

                                            <a
                                                href="{{ route('meli.conectar') }}"
                                                class="mt-5 inline-flex
                                                       items-center gap-2
                                                       rounded-lg bg-zinc-900
                                                       px-4 py-2 text-sm
                                                       font-medium text-white
                                                       hover:bg-zinc-800
                                                       dark:bg-white
                                                       dark:text-zinc-900
                                                       dark:hover:bg-zinc-200">

                                                <flux:icon
                                                    name="plus"
                                                    class="h-4 w-4"
                                                />

                                                Conectar primera cuenta

                                            </a>

                                        @endif

                                    @endcan

                                </div>

                            </td>

                        </tr>

                    @endforelse

                </tbody>

            </table>

        </div>


        {{-- PIE DE TABLA --}}

        <div class="flex flex-col gap-2 border-t border-zinc-200
                    px-4 py-3 text-xs text-zinc-500
                    dark:border-zinc-800 dark:text-zinc-400
                    sm:flex-row sm:items-center sm:justify-between">

            <div>

                Total de cuentas registradas:

                <span class="font-semibold text-zinc-700
                             dark:text-zinc-200">

                    {{ number_format($totalCuentas, 0, ',', '.') }}

                </span>

            </div>

            <div class="flex items-center gap-2">

                <flux:icon name="clock" class="h-3.5 w-3.5" />

                Horario de Colombia (UTC-5)

            </div>

        </div>

    </div>

</div>