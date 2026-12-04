<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Marca;
use App\Models\Proveedor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

// CRUD 3: proveedores
class ProveedorController extends Controller
{
    // Lista proveedores con buscador y paginación
    public function index(Request $request)
    {
        $buscar = trim((string) $request->query('buscar', ''));
        // Escapa comodines % y _ del LIKE
        $patron = addcslashes($buscar, '%_\\');

        $proveedores = Proveedor::with(['marcas' => fn ($q) => $q->orderBy('nombre')])
            ->withCount('productos')
            ->when($buscar !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('razon_social', 'like', "%{$patron}%")
                ->orWhere('ruc', 'like', "%{$patron}%")))
            ->orderBy('razon_social')
            ->paginate(10)
            ->withQueryString();

        return view('admin.proveedores.index', compact('proveedores', 'buscar'));
    }

    // Muestra el formulario vacío
    public function create()
    {
        return view('admin.proveedores.create', [
            'proveedor' => new Proveedor(['activo' => true]),
            'marcas' => $this->marcasDisponibles(),
            'marcasElegidas' => [],
        ]);
    }

    // Guarda un nuevo proveedor
    public function store(Request $request)
    {
        $datos = $this->validar($request);

        // Guarda proveedor y marcas juntos
        DB::transaction(function () use ($datos) {
            $proveedor = Proveedor::create(collect($datos)->except('marcas')->all());
            $proveedor->marcas()->sync($datos['marcas']);
        });

        return redirect()->route('admin.proveedores.index')->with('exito', 'Proveedor creado correctamente.');
    }

    // Muestra el formulario de edición
    public function edit(Proveedor $proveedor)
    {
        return view('admin.proveedores.edit', [
            'proveedor' => $proveedor,
            'marcas' => $this->marcasDisponibles(),
            'marcasElegidas' => $proveedor->marcas()->pluck('marcas.id')->all(),
        ]);
    }

    // Actualiza el proveedor
    public function update(Request $request, Proveedor $proveedor)
    {
        $datos = $this->validar($request, $proveedor);

        // Actualiza datos y reemplaza marcas
        DB::transaction(function () use ($datos, $proveedor) {
            $proveedor->update(collect($datos)->except('marcas')->all());
            $proveedor->marcas()->sync($datos['marcas']);
        });

        return redirect()->route('admin.proveedores.index')->with('exito', 'Proveedor actualizado correctamente.');
    }

    // Activa o desactiva (baja lógica)
    public function estado(Proveedor $proveedor)
    {
        $proveedor->update(['activo' => ! $proveedor->activo]);

        $texto = $proveedor->activo ? 'activado' : 'desactivado';

        return back()->with('exito', "Proveedor {$proveedor->razon_social} {$texto}.");
    }

    // Reglas de validación compartidas
    private function validar(Request $request, ?Proveedor $proveedor = null): array
    {
        $datos = $request->validate([
            'razon_social' => ['required', 'string', 'max:100'],
            'ruc' => ['required', 'digits:11', Rule::unique('proveedores', 'ruc')->ignore($proveedor)],
            'contacto_nombre' => ['nullable', 'string', 'max:80'],
            'telefono' => ['nullable', 'digits:9'],
            'correo' => ['nullable', 'email', 'max:100'],
            'direccion' => ['nullable', 'string', 'max:200'],
            'marcas' => ['required', 'array', 'min:1'],
            'marcas.*' => ['integer', 'distinct', Rule::exists('marcas', 'id')->where('activo', true)],
        ], [
            'marcas.required' => 'Elige al menos una marca que distribuya el proveedor.',
            'marcas.min' => 'Elige al menos una marca que distribuya el proveedor.',
            'marcas.*.exists' => 'Una de las marcas no existe o está inactiva.',
        ]);
        $datos['activo'] = $request->boolean('activo');

        return $datos;
    }

    // Marcas activas para los checkboxes
    private function marcasDisponibles()
    {
        return Marca::activos()->orderBy('nombre')->get();
    }
}
