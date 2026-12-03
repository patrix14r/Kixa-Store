<?php

namespace Database\Seeders;

use App\Models\Marca;
use App\Models\Proveedor;
use Illuminate\Database\Seeder;

// Distribuidoras peruanas con sus marcas autorizadas
class ProveedorSeeder extends Seeder
{
    // RUC válido (módulo 11) y marcas que distribuye
    public const PROVEEDORES = [
        [
            'razon_social' => 'Equinox International S.A.C.',
            'ruc' => '20510364211',
            'contacto_nombre' => 'Carlos Mendoza',
            'telefono' => '987654321',
            'correo' => 'ventas@equinox.com.pe',
            'direccion' => 'Av. Javier Prado Este 4200, Santiago de Surco',
            'marcas' => ['Nike', 'Jordan'],
        ],
        [
            'razon_social' => 'Adidas Perú S.A.C.',
            'ruc' => '20503729815',
            'contacto_nombre' => 'Lucía Fernández',
            'telefono' => '912345678',
            'correo' => 'mayoristas@adidas.com.pe',
            'direccion' => 'Av. Víctor Andrés Belaúnde 147, San Isidro',
            'marcas' => ['Adidas'],
        ],
        [
            'razon_social' => 'Puma Perú S.A.C.',
            'ruc' => '20526548397',
            'contacto_nombre' => 'Roberto Vargas',
            'telefono' => '998877665',
            'correo' => 'pedidos@puma.com.pe',
            'direccion' => 'Av. El Derby 254, Santiago de Surco',
            'marcas' => ['Puma', 'Umbro'],
        ],
        [
            'razon_social' => 'Komax Perú S.A.C.',
            'ruc' => '20100123453',
            'contacto_nombre' => 'Gonzalo Alva',
            'telefono' => '976543210',
            'correo' => 'comercial@komax.com.pe',
            'direccion' => 'Av. Nicolás Arriola 2240, La Victoria',
            'marcas' => ['Vans', 'DC Shoes', 'Lacoste'],
        ],
        [
            'razon_social' => 'Triathon Sport S.A.C.',
            'ruc' => '20602345671',
            'contacto_nombre' => 'Mariana Quispe',
            'telefono' => '954321678',
            'correo' => 'logistica@triathon.com.pe',
            'direccion' => 'Av. La Marina 2355, San Miguel',
            'marcas' => ['New Balance', 'Reebok', 'Nike', 'Jordan', 'Adidas'],
        ],
    ];

    public function run(): void
    {
        $marcas = Marca::pluck('id', 'nombre');

        foreach (self::PROVEEDORES as $datos) {
            $proveedor = Proveedor::updateOrCreate(
                ['ruc' => $datos['ruc']],
                collect($datos)->except('marcas')->put('activo', true)->all()
            );

            // Asigna sus marcas en la pivote
            $proveedor->marcas()->sync($marcas->only($datos['marcas'])->values());
        }
    }
}
