<?php

namespace App\Livewire\Admin\Usuarios;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Livewire\Component;
use Spatie\Permission\Models\Role;
use App\Exports\UsuariosExport;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;

class Index extends Component
{
    public $usuarios,
        $name,
        $email,
        $password,
        $cedula,
        $codigo_asesor,
        $nombre_asesor,
        $codigo_recibos,
        $categoria_asesor,
        $celular;

    #[Locked]
    public $usuario_id = null;

    // Nuevos campos opcionales
    public $tipo_ruta = null;
    public $valor_viaticos = null;

    public string $filtroEstado = 'todos';

    public $roles = [], $rolesSeleccionados = [];
    public $nuevaPassword;
    public $mostrarPassword = false;
    public bool $openModal = false;
    public bool $modoEditar = false;

    public function mount()
    {
        $this->usuarios = User::with('roles')->get();
        $this->roles = Role::all();
    }

    public function abrirModal()
    {
        $this->reset([
            'name',
            'email',
            'password',
            'cedula',
            'celular',
            'codigo_asesor',
            'nombre_asesor',
            'codigo_recibos',
            'rolesSeleccionados',
            'usuario_id',
            'categoria_asesor',
            'tipo_ruta',
            'valor_viaticos',
            'nuevaPassword',
            'mostrarPassword',
        ]);

        $this->resetValidation();

        $this->modoEditar = false;
        $this->openModal = true;
    }

    public function actualizarUsuario()
    {
        $this->normalizarCamposOpcionales();

        $this->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email,' . $this->usuario_id,
            'cedula' => 'required|unique:users,cedula,' . $this->usuario_id,
            'celular' => 'nullable|string|max:20',
            'codigo_asesor' => 'required|unique:users,codigo_asesor,' . $this->usuario_id,
            'nombre_asesor' => 'nullable|string|max:255',
            'codigo_recibos' => 'required|unique:users,codigo_recibos,' . $this->usuario_id,
            'categoria_asesor' => 'required|in:senior,master',
            'tipo_ruta' => 'nullable|in:ciudad,pueblos',
            'valor_viaticos' => 'nullable|numeric|min:0|max:9999999999.99|decimal:0,2',
            'nuevaPassword' => 'nullable|min:6',
        ]);

        $usuario = User::findOrFail($this->usuario_id);

        $usuario->update([
            'name' => $this->name,
            'email' => $this->email,
            'cedula' => $this->cedula,
            'celular' => $this->celular,
            'codigo_asesor' => $this->codigo_asesor,
            'nombre_asesor' => $this->nombre_asesor,
            'codigo_recibos' => $this->codigo_recibos,
            'categoria_asesor' => $this->categoria_asesor,
            'tipo_ruta' => $this->tipo_ruta,
            'valor_viaticos' => $this->valor_viaticos,
        ]);

        if (!empty($this->nuevaPassword)) {
            $usuario->update([
                'password' => Hash::make($this->nuevaPassword),
            ]);
        }

        $nombresRoles = Role::whereIn(
            'id',
            $this->rolesSeleccionados
        )->pluck('name')->toArray();

        $usuario->syncRoles($nombresRoles);

        $this->reset([
            'openModal',
            'modoEditar',
            'usuario_id',
            'rolesSeleccionados',
            'tipo_ruta',
            'valor_viaticos',
            'nuevaPassword',
            'mostrarPassword',
        ]);

        session()->flash(
            'success',
            'Usuario actualizado correctamente'
        );

        return redirect(request()->header('Referer'));
    }

    public function editarUsuario($id)
    {
        $usuario = User::with('roles')->findOrFail($id);

        $this->resetValidation();

        $this->usuario_id = $usuario->id;
        $this->name = $usuario->name;
        $this->email = $usuario->email;
        $this->cedula = $usuario->cedula;
        $this->celular = $usuario->celular;
        $this->codigo_asesor = $usuario->codigo_asesor;
        $this->nombre_asesor = $usuario->nombre_asesor;
        $this->codigo_recibos = $usuario->codigo_recibos;
        $this->categoria_asesor = $usuario->categoria_asesor;

        // Cargar nuevos campos
        $this->tipo_ruta = $usuario->tipo_ruta;
        $this->valor_viaticos = $usuario->valor_viaticos;

        $this->rolesSeleccionados = $usuario->roles
            ->pluck('id')
            ->toArray();

        $this->password = null;
        $this->nuevaPassword = null;
        $this->mostrarPassword = false;

        $this->modoEditar = true;
        $this->openModal = true;
    }

    public function guardarUsuario()
    {
        if ($this->modoEditar) {
            return $this->actualizarUsuario();
        }

        $this->normalizarCamposOpcionales();

        $this->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            'password' => 'required|min:6',
            'cedula' => 'required|unique:users,cedula',
            'celular' => 'nullable|string|max:20',
            'codigo_asesor' => 'required|unique:users,codigo_asesor',
            'nombre_asesor' => 'nullable|string|max:255',
            'codigo_recibos' => 'required|unique:users,codigo_recibos',
            'categoria_asesor' => 'required|in:senior,master',
            'tipo_ruta' => 'nullable|in:ciudad,pueblos',
            'valor_viaticos' => 'nullable|numeric|min:0|max:9999999999.99|decimal:0,2',
        ]);

        $data = [
            'name' => $this->name,
            'email' => $this->email,
            'cedula' => $this->cedula,
            'celular' => $this->celular,
            'codigo_asesor' => $this->codigo_asesor,
            'nombre_asesor' => $this->nombre_asesor,
            'codigo_recibos' => $this->codigo_recibos,
            'categoria_asesor' => $this->categoria_asesor,
            'tipo_ruta' => $this->tipo_ruta,
            'valor_viaticos' => $this->valor_viaticos,
            'password' => Hash::make($this->password),
        ];

        $usuario = User::create($data);

        $nombresRoles = Role::whereIn(
            'id',
            $this->rolesSeleccionados
        )->pluck('name')->toArray();

        $usuario->syncRoles($nombresRoles);

        $this->reset([
            'openModal',
            'modoEditar',
            'usuario_id',
            'name',
            'email',
            'password',
            'cedula',
            'celular',
            'codigo_asesor',
            'nombre_asesor',
            'codigo_recibos',
            'categoria_asesor',
            'tipo_ruta',
            'valor_viaticos',
            'rolesSeleccionados',
            'nuevaPassword',
            'mostrarPassword',
        ]);

        session()->flash(
            'success',
            'Usuario creado correctamente'
        );

        $this->usuarios = User::with('roles')->get();

        return redirect(request()->header('Referer'));
    }

    private function normalizarCamposOpcionales(): void
    {
        if ($this->tipo_ruta === '') {
            $this->tipo_ruta = null;
        }

        if ($this->valor_viaticos === '') {
            $this->valor_viaticos = null;
        }
    }

    public function eliminarUsuario($id)
    {
        $usuario = User::findOrFail($id);

        if (auth()->id() === $usuario->id) {
            session()->flash(
                'error',
                'No puedes eliminar tu propio usuario.'
            );

            return;
        }

        $usuario->delete();

        $this->usuarios = User::with('roles')->get();

        session()->flash(
            'success',
            'Usuario eliminado correctamente.'
        );
    }

    public function exportarExcel(): BinaryFileResponse
    {
        $nombreArchivo = 'informe_usuarios_'
            . now()->format('Y_m_d_His')
            . '.xlsx';

        return Excel::download(
            new UsuariosExport(
                auth()->user()?->name ?? 'Sistema'
            ),
            $nombreArchivo
        );
    }

    public function cambiarEstadoUsuario(int $id)
    {
        abort_unless(
            auth()->user()->can('Administrar usuarios'),
            403
        );

        if ((int) auth()->id() === $id) {
            session()->flash(
                'error',
                'No puedes inactivar tu propio usuario.'
            );

            return;
        }

        $activo = DB::transaction(function () use ($id) {

            $usuario = User::lockForUpdate()->findOrFail($id);

            $usuario->activo = !$usuario->activo;
            $usuario->save();

            // Revocar tokens de la aplicación móvil.
            if (!$usuario->activo) {
                $usuario->tokens()->delete();
            }

            return $usuario->activo;
        });

        $this->usuarios = User::with('roles')->get();

        session()->flash(
            'success',
            $activo
                ? 'Usuario activado correctamente.'
                : 'Usuario inactivado correctamente.'
        );
    }

    public function render()
    {
        return view('livewire.admin.usuarios.index', [

            'usuarios' => User::with('roles')
                ->orderBy('name')
                ->get(),

            'roles' => Role::all(),

            'totalUsuarios' => User::count(),

            'totalActivos' => User::where('activo', true)->count(),

            'totalInactivos' => User::where('activo', false)->count(),

        ]);
    }
}
