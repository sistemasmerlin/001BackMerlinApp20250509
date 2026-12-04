@props([
    'paginador',
    'unidad' => 'registros',
])

@if ($paginador->total() > 0)

    <div class="mt-4 space-y-3">

        <div class="rounded-xl border border-zinc-200
                    bg-white px-4 py-3
                    dark:border-zinc-800 dark:bg-zinc-950">

            <div class="text-sm text-zinc-600 dark:text-zinc-400">

                Mostrando

                <span class="font-semibold text-zinc-900 dark:text-white">
                    {{ number_format($paginador->firstItem() ?? 0, 0, ',', '.') }}
                </span>

                a

                <span class="font-semibold text-zinc-900 dark:text-white">
                    {{ number_format($paginador->lastItem() ?? 0, 0, ',', '.') }}
                </span>

                de

                <span class="font-semibold text-zinc-900 dark:text-white">
                    {{ number_format($paginador->total(), 0, ',', '.') }}
                </span>

                {{ $unidad }}.

            </div>

            @if ($paginador->hasPages())

                <div class="mt-3 border-t border-zinc-200
                            pt-3 dark:border-zinc-800">

                    {{ $paginador->links() }}

                </div>

            @endif

        </div>

    </div>

@endif