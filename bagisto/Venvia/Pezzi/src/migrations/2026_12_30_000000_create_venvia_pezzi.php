<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('venvia_pezzi', function (Blueprint $t) {
            $t->id();
            $t->string('codice', 32)->unique();
            $t->unsignedInteger('product_id')->index();
            $t->string('seriale', 64)->nullable();
            $t->string('grado', 16)->nullable();
            $t->decimal('costo', 12, 4)->default(0);
            $t->string('stato', 16)->default('disponibile');
            $t->string('vendita', 64)->nullable()->index();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('venvia_pezzi');
    }
};
