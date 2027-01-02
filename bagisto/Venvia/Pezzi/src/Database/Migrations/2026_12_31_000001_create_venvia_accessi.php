<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Collega ogni ruolo Venvia a quello di Bagisto, anche se poi viene rinominato.
        Schema::create('venvia_ruoli', function (Blueprint $t): void {
            $t->string('codice', 32)->primary();
            $t->unsignedInteger('role_id')->unique();
        });

        // Nome ed email restano scritti qui: la riga deve valere anche dopo l'eliminazione dell'utente.
        Schema::create('venvia_registro', function (Blueprint $t): void {
            $t->id();
            $t->timestamp('quando')->index();
            $t->unsignedInteger('admin_id')->nullable()->index();
            $t->string('utente');
            $t->string('azione');
            $t->boolean('riuscita');
            $t->text('dettagli')->nullable();
            $t->string('ip', 45)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('venvia_registro');
        Schema::dropIfExists('venvia_ruoli');
    }
};
