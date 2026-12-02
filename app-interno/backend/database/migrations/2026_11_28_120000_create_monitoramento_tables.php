<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('monitoramento_amostras', function (Blueprint $table) {
            $table->id();
            $table->string('servico', 32);
            $table->string('status', 10); // ok | atencao | critico
            $table->float('latencia_ms')->nullable();
            $table->json('metricas')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['servico', 'created_at']);
        });

        Schema::create('monitoramento_incidentes', function (Blueprint $table) {
            $table->id();
            $table->string('servico', 32);
            $table->string('nivel', 10); // atencao | critico
            $table->string('detalhe')->nullable();
            $table->timestamp('aberto_em')->useCurrent();
            $table->timestamp('resolvido_em')->nullable();

            $table->index(['servico', 'resolvido_em']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('monitoramento_incidentes');
        Schema::dropIfExists('monitoramento_amostras');
    }
};
