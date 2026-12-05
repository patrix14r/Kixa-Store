<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

// Usuarios de prueba con su rol
class UserSeeder extends Seeder
{
    public function run(): void
    {
        // Correos en minúsculas por Fortify

        // 1) Administradores
        $administradores = [
            ['name' => 'Administrador Kixa', 'email' => 'admin@kixa.com',     'password' => 'admin123'],
            ['name' => 'Chambergo',          'email' => 'chambergo@kixa.com', 'password' => 'admin123'],
        ];

        foreach ($administradores as $datos) {
            // Crea solo si no existe
            User::firstOrCreate(
                ['email' => $datos['email']],
                ['name' => $datos['name'], 'password' => $datos['password']],
            )->assignRole('admin');
        }

        // 2) Clientes con datos de entrega reales
        $clientes = [
            ['name' => 'Cliente Kixa',         'email' => 'cliente@kixa.com', 'dni' => '45871236', 'telefono' => '987123456', 'direccion' => 'Santa Anita, Av. Los Frutales 123, frente al parque'],
            ['name' => 'Junior Ramos Torres',  'email' => 'junior@kixa.com',  'dni' => '72514398', 'telefono' => '956478123', 'direccion' => 'Ate, Calle Las Begonias 456, Urb. Salamanca'],
            ['name' => 'Víctor Salazar Huamán', 'email' => 'victor@kixa.com',  'dni' => '70321587', 'telefono' => '912874563', 'direccion' => 'La Molina, Av. Javier Prado Este 5120, dpto. 302'],
            ['name' => 'María Quispe Flores',  'email' => 'maria@kixa.com',   'dni' => '46982731', 'telefono' => '934561287', 'direccion' => 'San Juan de Lurigancho, Jr. Los Jazmines 789, Mz. B Lt. 4'],
            ['name' => 'Lionel Messi',         'email' => 'messi@kixa.com',   'dni' => '41028710', 'telefono' => '910101010', 'direccion' => 'Miraflores, Av. José Larco 1010, dpto. 10'],
            ['name' => 'Jamal Musiala',        'email' => 'musiala@kixa.com', 'dni' => '74201042', 'telefono' => '942424242', 'direccion' => 'San Borja, Av. San Luis 2042, dpto. 402'],
        ];

        foreach ($clientes as $datos) {
            // Crea clientes y asigna su rol
            User::firstOrCreate(
                ['email' => $datos['email']],
                [...$datos, 'password' => 'cliente123'],
            )->assignRole('cliente');
        }
    }
}
