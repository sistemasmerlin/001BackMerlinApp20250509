<?php

namespace App\Livewire\Admin\Rutero;

use App\Models\User;
use App\Services\Rutero\CoberturaMensualRutero;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Throwable;

class Seguimiento extends Component
{
    public string $mes = '';

    public string $asesorId = '';

    #[Locked]
    public ?string $mesConsultado = null;

    #[Locked]
    public ?int $asesorConsultadoId = null;

    public function mount(): void
    {
        $this->mes = now('America/Bogota')->format('Y-m');
    }

    public function consultar(): void
    {
        $this->reset('mesConsultado', 'asesorConsultadoId');
        $this->resetValidation();

        $datos = $this->validate([
            'mes' => ['required', 'date_format:Y-m'],
            'asesorId' => ['required', 'integer', 'min:1'],
        ]);

        if ($datos['mes'] > now('America/Bogota')->format('Y-m')) {
            $this->addError('mes', 'Seleccione el mes actual o uno anterior.');

            return;
        }

        $asesor = $this->asesoresVisibles()->whereKey($datos['asesorId'])->firstOrFail();
        $this->mesConsultado = $datos['mes'];
        $this->asesorConsultadoId = (int) $asesor->getKey();
    }

    public function render(): View
    {
        $asesores = $this->asesoresVisibles()->orderBy('name')->get(['id', 'name', 'codigo_asesor']);
        $asesor = null;
        $resultado = null;
        $errorConsulta = null;

        if ($this->asesorConsultadoId !== null && $this->mesConsultado !== null) {
            // Volver a comprobar el alcance en cada petición de Livewire.
            $asesor = $asesores->firstWhere('id', $this->asesorConsultadoId);
            abort_if($asesor === null, 403);

            $codigo = trim((string) $asesor->codigo_asesor);
            $codigoCompartido = User::query()
                ->whereRaw('TRIM(codigo_asesor) = ?', [$codigo])
                ->where('id', '<>', $asesor->getKey())
                ->exists();

            if ($codigoCompartido) {
                $errorConsulta = 'El código comercial está asignado a más de un usuario. Revise la asignación antes de consultar.';
            } else {
                try {
                    $resultado = app(CoberturaMensualRutero::class)->calcular($this->mesConsultado, $codigo);
                } catch (Throwable $e) {
                    report($e);
                    $errorConsulta = 'No fue posible consultar el seguimiento. Intente nuevamente.';
                }
            }
        }

        return view('livewire.admin.rutero.seguimiento', compact(
            'asesores', 'asesor', 'resultado', 'errorConsulta'
        ));
    }

    private function asesoresVisibles(): Builder
    {
        $usuario = auth()->user();
        abort_if($usuario === null, 403);

        $accesoGlobal = $usuario->hasAnyRole(Planes::ROLES_GLOBALES);
        abort_unless($accesoGlobal || $usuario->hasRole(Planes::ROL_LIDER), 403);

        return User::role('Asesor')
            ->whereNotNull('codigo_asesor')
            ->whereRaw("TRIM(codigo_asesor) <> ''")
            ->when(! $accesoGlobal, fn (Builder $query) => $query->whereIn(
                'users.id',
                DB::table('rutero_lider_asesor')
                    ->select('asesor_id')
                    ->where('lider_id', $usuario->getKey())
            ));
    }
}
