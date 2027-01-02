<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('venvia_pezzi', function (Blueprint $t): void {
            $t->id();
            $t->char('uid', 32)->unique();
            $t->string('codice', 32)->unique();
            $t->unsignedInteger('product_id')->index();
            $t->string('condizione', 16)->default('used');
            $t->string('tipo_seriale', 16)->default('nessuno');
            $t->string('seriale', 64)->nullable()->index();
            $t->string('grado', 16)->nullable();
            $t->text('note')->nullable();
            $t->decimal('costo', 12, 4)->default(0);
            $t->decimal('spese', 12, 4)->default(0);
            $t->string('regime_iva', 16)->default('margine');
            $t->string('canale', 16)->default('entrambi');
            $t->string('stato', 16)->default('lavorazione')->index();
            $t->string('vendita_uid', 64)->nullable()->index();
            $t->string('vendita_rif', 64)->nullable();
            $t->string('conflitto_uid', 64)->nullable()->index();
            $t->string('conflitto_rif', 64)->nullable();
            $t->timestamps();
        });

        Schema::create('venvia_eventi', function (Blueprint $t): void {
            $t->id();
            $t->char('uid', 32)->unique();
            $t->boolean('nostro');
            $t->boolean('inviato')->default(false);
            $t->char('sito', 32)->nullable();
            $t->unsignedBigInteger('numero_remoto')->nullable();
            $t->string('tipo', 16);
            $t->char('pezzo_uid', 32)->index();
            $t->json('dati');
            $t->timestamp('creato')->useCurrent();
            $t->index(['nostro', 'inviato']);
            $t->index(['sito', 'numero_remoto']);
        });

        Schema::create('venvia_stato', function (Blueprint $t): void {
            $t->string('nome', 32)->primary();
            $t->text('valore')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('venvia_stato');
        Schema::dropIfExists('venvia_eventi');
        Schema::dropIfExists('venvia_pezzi');
    }
};
