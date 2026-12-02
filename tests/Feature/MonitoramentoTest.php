<?php

namespace Tests\Feature;

use App\Mail\AlertaMail;
use App\Models\MonitoramentoAmostra;
use App\Models\MonitoramentoIncidente;
use App\Support\Monitoramento\Sondas;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class MonitoramentoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app['env'] = 'local'; // painel e carga só existem em ambiente local
        Cache::store('file')->flush();
        config([
            'monitoramento.alerta_emails' => 'devops@cadimov.local',
            'monitoramento.metrics_token' => 'segredo',
        ]);
    }

    /** Troca as sondas reais (que falam com Docker) por resultados fixos. */
    private function sondasFalsas(array $resultados): void
    {
        $this->app->instance(Sondas::class, new class($resultados) extends Sondas
        {
            public function __construct(private array $resultados) {}

            public function executar(): array
            {
                return $this->resultados;
            }
        });
    }

    private function resultado(string $status, ?float $ms = 12.0, array $metricas = []): array
    {
        return ['status' => $status, 'latencia_ms' => $ms, 'metricas' => $metricas];
    }

    public function test_coletar_grava_amostra_e_nao_alerta_quando_tudo_ok(): void
    {
        Mail::fake();
        $this->sondasFalsas(['api' => $this->resultado(Sondas::OK)]);

        $this->artisan('monitoramento:coletar')->assertSuccessful();

        $this->assertDatabaseHas('monitoramento_amostras', ['servico' => 'api', 'status' => 'ok']);
        $this->assertDatabaseCount('monitoramento_incidentes', 0);
        Mail::assertNothingSent();
    }

    public function test_servico_que_cai_abre_incidente_e_manda_email_depois_resolve(): void
    {
        Mail::fake();

        $this->sondasFalsas(['redis' => $this->resultado(Sondas::OK)]);
        $this->artisan('monitoramento:coletar');

        $this->sondasFalsas(['redis' => $this->resultado(Sondas::CRITICO, null)]);
        $this->artisan('monitoramento:coletar'); // 1ª falha: ainda não confirma
        Mail::assertNothingSent();

        $this->artisan('monitoramento:coletar'); // 2ª seguida: confirma
        $this->assertDatabaseHas('monitoramento_incidentes', ['servico' => 'redis', 'nivel' => 'critico', 'resolvido_em' => null]);
        Mail::assertSent(AlertaMail::class, fn (AlertaMail $m) => $m->hasTo('devops@cadimov.local') && str_contains($m->titulo, 'CRÍTICO'));

        $this->sondasFalsas(['redis' => $this->resultado(Sondas::OK)]);
        $this->artisan('monitoramento:coletar'); // volta ao normal: imediato
        $this->assertNotNull(MonitoramentoIncidente::first()->resolvido_em);
        Mail::assertSent(AlertaMail::class, fn (AlertaMail $m) => str_contains($m->titulo, 'normalizado'));
    }

    public function test_painel_so_abre_em_ambiente_local(): void
    {
        $this->get('/monitoramento')->assertOk();
        $this->getJson('/monitoramento/estado')->assertOk()->assertJsonPath('situacao', 'desconhecido');

        $this->app['env'] = 'production';
        $this->get('/monitoramento')->assertForbidden();
        $this->getJson('/monitoramento/estado')->assertForbidden();
    }

    public function test_estado_mostra_a_pior_situacao(): void
    {
        MonitoramentoAmostra::create(['servico' => 'api', 'status' => 'ok', 'latencia_ms' => 10]);
        MonitoramentoAmostra::create(['servico' => 'redis', 'status' => 'critico', 'latencia_ms' => null]);

        $this->getJson('/monitoramento/estado')->assertOk()->assertJsonPath('situacao', 'critico');
    }

    public function test_painel_lista_no_banner_os_servicos_configurados(): void
    {
        $this->get('/monitoramento')->assertOk()->assertSee('MariaDB')->assertSee('MinIO (arquivos)');
    }

    public function test_dados_traz_estado_series_e_incidentes_e_recusa_fora_do_local(): void
    {
        MonitoramentoAmostra::create(['servico' => 'api', 'status' => 'ok', 'latencia_ms' => 10]);
        MonitoramentoAmostra::create(['servico' => 'redis', 'status' => 'critico', 'latencia_ms' => null]);
        MonitoramentoIncidente::create(['servico' => 'redis', 'nivel' => 'critico', 'detalhe' => 'sem resposta', 'aberto_em' => now()]);

        $resposta = $this->getJson('/monitoramento/dados?horas=1')->assertOk();
        $resposta->assertJsonPath('situacao', 'critico');
        $resposta->assertJsonCount(1, 'series.api');
        $resposta->assertJsonCount(1, 'incidentes');
        $this->assertSame([], $resposta->json('series.dns')); // serviço sem amostra: série vazia, nunca ausente

        $this->app['env'] = 'production';
        $this->getJson('/monitoramento/dados')->assertForbidden();
    }

    public function test_recursos_devolve_containers_e_processos_mesmo_sem_docker(): void
    {
        $this->getJson('/monitoramento/recursos')->assertOk()->assertJsonStructure(['containers', 'processos']);

        $this->app['env'] = 'production';
        $this->getJson('/monitoramento/recursos')->assertForbidden();
    }

    public function test_metrics_exige_token(): void
    {
        MonitoramentoAmostra::create(['servico' => 'fila', 'status' => 'ok', 'latencia_ms' => 5, 'metricas' => ['fila_pendente' => 3]]);

        $this->get('/api/monitoramento/metrics')->assertUnauthorized();
        $this->get('/api/monitoramento/metrics', ['Authorization' => 'Bearer errado'])->assertUnauthorized();

        $this->get('/api/monitoramento/metrics', ['Authorization' => 'Bearer segredo'])
            ->assertOk()
            ->assertSee('cadimov_servico_status{servico="fila"} 0', false)
            ->assertSee('cadimov_servico_metrica{servico="fila",nome="fila_pendente"} 3', false);
    }

    public function test_metrics_some_sem_token_configurado(): void
    {
        config(['monitoramento.metrics_token' => '']);

        $this->get('/api/monitoramento/metrics')->assertNotFound();
    }

    public function test_carga_recusa_fora_do_ambiente_local(): void
    {
        $this->app['env'] = 'production';

        $this->artisan('monitoramento:carga', ['cenario' => 'flood'])->assertFailed();
    }
}
