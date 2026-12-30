<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('venvia_pezzi', function (Blueprint $t) {
            $t->char('uid', 32)->nullable()->unique();
            $t->string('conflitto', 64)->nullable();
        });
        Schema::create('venvia_eventi', function (Blueprint $t) {
            $t->id();
            $t->char('uid', 32)->unique();
            $t->boolean('nostro');
            $t->unsignedBigInteger('remoto')->default(0);
            $t->boolean('inviato')->default(false);
            $t->string('tipo', 16);
            $t->char('pezzo', 32);
            $t->json('dati');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('venvia_eventi');
    }
};
