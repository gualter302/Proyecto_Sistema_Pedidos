<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Rol;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PersonalRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Gestión del personal del restaurante: cocina y repartidores (RF-07).
 *
 *   GET   /admin/personal                    index
 *   GET   /admin/personal/create             create
 *   POST  /admin/personal                    store
 *   GET   /admin/personal/{usuario}/edit     edit
 *   PUT   /admin/personal/{usuario}          update
 *   PATCH /admin/personal/{usuario}/estado   estado  (activar / desactivar)
 *
 * No hay "eliminar": un empleado se DESACTIVA (no puede entrar) y conserva su historial.
 *
 * {usuario} se busca con el global scope de User, así que un usuario de otro
 * restaurante da 404. Además comprobamos que sea personal gestionable: el admin
 * no edita clientes ni a otros admins desde esta pantalla.
 */
class PersonalController extends Controller
{
    public function index(): View
    {
        return view('admin.personal.index', [
            'personal' => User::whereIn('rol', Rol::personalGestionable())
                ->orderByDesc('activo')->orderBy('rol')->orderBy('name')
                ->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.personal.create', ['usuario' => new User(['rol' => Rol::Cocina])]);
    }

    public function store(PersonalRequest $request): RedirectResponse
    {
        // tenant_id lo pone BelongsToTenant; el correo se da por verificado porque lo crea el admin.
        $usuario = User::create($request->datos());
        $usuario->forceFill(['email_verified_at' => now()])->save();

        return redirect()->route('admin.personal.index')
            ->with('status', "{$usuario->rol->etiqueta()} «{$usuario->name}» creado. Ya puede iniciar sesión en este restaurante.");
    }

    public function edit(User $usuario): View
    {
        $this->soloPersonal($usuario);

        return view('admin.personal.edit', ['usuario' => $usuario]);
    }

    public function update(PersonalRequest $request, User $usuario): RedirectResponse
    {
        $this->soloPersonal($usuario);

        $usuario->update($request->datos());

        return redirect()->route('admin.personal.index')->with('status', "Datos de «{$usuario->name}» actualizados.");
    }

    public function estado(User $usuario): RedirectResponse
    {
        $this->soloPersonal($usuario);

        $usuario->update(['activo' => ! $usuario->activo]);

        return back()->with('status', $usuario->activo
            ? "«{$usuario->name}» fue activado."
            : "«{$usuario->name}» fue desactivado y ya no puede iniciar sesión.");
    }

    private function soloPersonal(User $usuario): void
    {
        abort_unless(in_array($usuario->rol, Rol::personalGestionable(), true), 404);
    }
}
