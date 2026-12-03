<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Pivote: marcas que distribuye cada proveedor
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('marca_proveedor', function (Blueprint $table) {
            $table->foreignId('marca_id')->constrained('marcas')->cascadeOnDelete();
            $table->foreignId('proveedor_id')->constrained('proveedores')->cascadeOnDelete();
            $table->timestamps();

            // Una marca no se repite por proveedor
            $table->primary(['marca_id', 'proveedor_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marca_proveedor');
    }
};
