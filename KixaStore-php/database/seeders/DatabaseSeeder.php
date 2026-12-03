<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

// Llama a los seeders en orden
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RolSeeder::class,
            UserSeeder::class,
            CategoriaSeeder::class,
            MarcaSeeder::class,
            ProveedorSeeder::class,
            ProductoSeeder::class,
        ]);

        // Datos de demo solo fuera de los tests
        if (! app()->runningUnitTests()) {
            $this->call([
                AbastecimientoSeeder::class,
                PedidoSeeder::class,
            ]);
        }
    }
}
