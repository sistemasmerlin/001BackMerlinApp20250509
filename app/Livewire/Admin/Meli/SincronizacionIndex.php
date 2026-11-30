<?php

namespace App\Livewire\Admin\Meli;

use App\Models\SincronizacionCorrida;
use App\Services\Inventario\SincronizadorDiario;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Mercado Libre - Sincronización')]
class SincronizacionIndex extends Component
{
    use WithPagination;

    private const MINUTOS_DE_MARGEN = 15;

    public int $perPage = 20;

    public function mount(): void
    {
        Gate::authorize('inventario.ver');
    }

    public function updatedPerPage(): void
    {
        if (! in_array($this->perPage, [20, 50, 100], true)) {
            $this->perPage = 20;
        }

        $this->resetPage();
    }

    public function actualizar(): void
    {
        Gate::authorize('inventario.ver');
    }

    /**
     * Consultar si existe una corrida en curso.
     */
    private function corridaEnCurso(): ?SincronizacionCorrida
    {
        return SincronizacionCorrida::query()
            ->where(
                'estado',
                SincronizacionCorrida::ESTADO_EN_CURSO
            )
            ->where(
                'iniciada_at',
                '>=',
                now()->subMinutes(15)
            )
            ->latest('id')
            ->first();
    }

    /**
     * Verificar si la corrida programada de hoy
     * se ejecutó correctamente.
     */
    private function programadaDeHoy(): ?array
    {
        $ahora = now(
            config('services.mercadolibre.sincronizacion.zona')
        );

        $hoyALaHora = $ahora->copy()->setTimeFromTimeString(
            config('services.mercadolibre.sincronizacion.hora')
        );

        if (
            $ahora->lt(
                $hoyALaHora->copy()
                    ->addMinutes(self::MINUTOS_DE_MARGEN)
            )
        ) {
            return null;
        }

        $corrida = SincronizacionCorrida::query()
            ->where(
                'origen',
                SincronizacionCorrida::ORIGEN_PROGRAMADA
            )
            ->where(
                'iniciada_at',
                '>=',
                $hoyALaHora->copy()->utc()
            )
            ->latest('id')
            ->first();

        if (! $corrida) {
            return [
                'estado' => 'faltante',
                'corrida' => null,
            ];
        }

        if (
            $corrida->estado ===
            SincronizacionCorrida::ESTADO_FALLIDA
        ) {
            return [
                'estado' => 'fallida',
                'corrida' => $corrida,
            ];
        }

        return null;
    }

    /**
     * Calcular la próxima sincronización programada.
     */
    private function proximaProgramada(): Carbon
    {
        $ahora = now(
            config('services.mercadolibre.sincronizacion.zona')
        );

        $hoy = $ahora->copy()->setTimeFromTimeString(
            config('services.mercadolibre.sincronizacion.hora')
        );

        return $ahora->lt($hoy)
            ? $hoy
            : $hoy->addDay();
    }

    public function render()
    {
        Gate::authorize('inventario.ver');

        // Última corrida que alcanzó a comparar el inventario.
        $ultima = SincronizacionCorrida::query()
            ->whereIn('estado', [
                SincronizacionCorrida::ESTADO_OK,
                SincronizacionCorrida::ESTADO_CON_ERRORES,
            ])
            ->with('usuario')
            ->latest('id')
            ->first();

        // Última corrida registrada, independientemente del estado.
        $masReciente = SincronizacionCorrida::query()
            ->latest('id')
            ->first();

        // Diferencias omitidas.
        $omitidos = collect(
            $ultima?->detalle['omitidos'] ?? []
        );

        $cambios = collect(
            $ultima?->detalle['cambios'] ?? []
        );

        $soloOmitidas = $omitidos
            ->pluck('referencia')
            ->unique()
            ->diff(
                $cambios->pluck('referencia')->unique()
            )
            ->count();

        // Referencias que realmente coinciden.
        $coinciden = $ultima
            ? $ultima->referencias_sin_cambio - $soloOmitidas
            : 0;

        // Historial paginado.
        $corridas = SincronizacionCorrida::query()
            ->with('usuario')
            ->latest('id')
            ->paginate(
                in_array($this->perPage, [20, 50, 100], true)
                    ? $this->perPage
                    : 20
            );

        return view('livewire.admin.meli.sincronizacion-index', [

            'ultima' => $ultima,

            'masReciente' => $masReciente
                && $masReciente->id !== $ultima?->id
                    ? $masReciente
                    : null,

            'omitidos' => $omitidos->count(),

            'coinciden' => $coinciden,

            'proxima' => $this->proximaProgramada(),

            'programadaDeHoy' => $this->programadaDeHoy(),

            'corridaEnCurso' => $this->corridaEnCurso() !== null,

            'escribeStock' => SincronizadorDiario::ESCRIBIR_EN_MELI,

            'escribePrecio' => SincronizadorDiario::ESCRIBIR_PRECIO_EN_MELI,

            'corridas' => $corridas,

        ]);
    }
}