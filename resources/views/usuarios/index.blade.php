<x-layouts.app :title="__('Usuarios')">
    <div class="space-y-6">
        <div class="flex items-center justify-between">
            <h1 class="text-xl font-semibold text-zinc-800 dark:text-white">Usuarios</h1>

            <a href="#"
                class="inline-flex items-center rounded-md bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-500 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                + Nuevo Usuario
            </a>
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">

            <div class="rounded-xl border p-4 dark:border-zinc-700">
                <p class="text-sm text-zinc-500">Total usuarios</p>
                <p class="text-2xl font-bold">
                    {{ $totalUsuarios }}
                </p>
            </div>

            <div class="rounded-xl border p-4 dark:border-zinc-700">
                <p class="text-sm text-zinc-500">Usuarios activos</p>
                <p class="text-2xl font-bold text-green-600">
                    {{ $totalActivos }}
                </p>
            </div>

            <div class="rounded-xl border p-4 dark:border-zinc-700">
                <p class="text-sm text-zinc-500">Usuarios inactivos</p>
                <p class="text-2xl font-bold text-red-600">
                    {{ $totalInactivos }}
                </p>
            </div>

        </div>

        <div class="flex items-center gap-3">
            <label class="text-sm font-medium">Estado:</label>

            <select wire:model.live="filtroEstado"
                class="rounded-lg border border-zinc-300
               px-3 py-2 dark:bg-zinc-800
               dark:border-zinc-700">

                <option value="todos">Todos los usuarios</option>
                <option value="activos">Usuarios activos</option>
                <option value="inactivos">Usuarios inactivos</option>

            </select>
        </div>

        <div class="overflow-x-auto rounded-xl border border-zinc-200 dark:border-zinc-700">
            <table class="min-w-full divide-y divide-zinc-200 dark:divide-zinc-700">
                <thead class="bg-zinc-50 dark:bg-zinc-800">
                    <tr>
                        <th class="px-6 py-3 text-left text-sm font-medium text-zinc-600 dark:text-zinc-300">Nombre</th>
                        <th class="px-6 py-3 text-left text-sm font-medium text-zinc-600 dark:text-zinc-300">Email</th>
                        <th class="px-6 py-3 text-left text-sm font-medium text-zinc-600 dark:text-zinc-300">Rol</th>
                        <th class="px-6 py-3 text-right text-sm font-medium text-zinc-600 dark:text-zinc-300">Acciones
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                    <tr>
                        <td class="px-6 py-4 text-sm text-zinc-800 dark:text-zinc-200">Juan Pérez</td>
                        <td class="px-6 py-4 text-sm text-zinc-800 dark:text-zinc-200">juan@example.com</td>
                        <td class="px-6 py-4 text-sm text-zinc-800 dark:text-zinc-200">Administrador</td>
                        <td class="px-6 py-4 text-right">
                            <a href="#"
                                class="text-indigo-600 hover:underline bg-blue-500 hover:bg-blue-700">Editar</a>
                        </td>
                    </tr>
                    <!-- Repite o haz dinámico -->
                </tbody>
            </table>
        </div>
    </div>
</x-layouts.app>
