<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

// Clientes del panel (sin crear ni borrar)
class ClienteController extends Controller
{
    // Lista solo usuarios con rol cliente
    public function index(Request $request)
    {
        $buscar = trim((string) $request->query('buscar'));
        // Escapa comodines % y _ del LIKE
        $patron = addcslashes($buscar, '%_\\');

        $clientes = User::role('cliente')
            ->withCount('pedidos')
            ->when($buscar, fn ($q) => $q->where(fn ($sub) => $sub
                ->where('name', 'like', "%{$patron}%")
                ->orWhere('email', 'like', "%{$patron}%")
                ->orWhere('dni', 'like', "%{$patron}%")))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('admin.clientes.index', compact('clientes', 'buscar'));
    }

    // Muestra el cliente y sus pedidos
    public function show(User $cliente)
    {
        abort_if($cliente->esAdmin(), 404);

        $pedidos = $cliente->pedidos()->with('items.producto')->latest()->get();

        return view('admin.clientes.show', compact('cliente', 'pedidos'));
    }

    // Formulario de edición del cliente
    public function edit(User $cliente)
    {
        abort_if($cliente->esAdmin(), 404);

        return view('admin.clientes.edit', compact('cliente'));
    }

    // Actualiza los datos del cliente
    public function update(Request $request, User $cliente)
    {
        abort_if($cliente->esAdmin(), 404);

        $datos = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', Rule::unique('users', 'email')->ignore($cliente)],
            'dni' => ['nullable', 'regex:/^[0-9]{8}$/'],
            'telefono' => ['nullable', 'regex:/^[0-9]{9}$/'],
        ], [
            'dni.regex' => 'El DNI debe tener exactamente 8 dígitos.',
            'telefono.regex' => 'El celular debe tener exactamente 9 dígitos.',
        ]);

        $cliente->update($datos);

        return redirect()->route('admin.clientes.index')->with('exito', "Datos de {$cliente->name} actualizados.");
    }
}
