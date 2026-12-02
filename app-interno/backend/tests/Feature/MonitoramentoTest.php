<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\MonitoramentoController;
use App\Mail\NotificacaoMail;
use App\Models\MonitoramentoAmostra;
use App\Models\MonitoramentoIncidente;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\Monitoramento\Recursos;
use App\Support\Monitoramento\Sondas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\CriaTabelasEmail;
use Tests\TestCase;

class MonitoramentoTest extends TestCase
{
    use CriaTabelasEmail;

    private object $sondas;

    protected function setUp(): void
    {
        parent::setUp();
        $this->criarTabelasEmail();
        (require database_path('migrations/2026_11_28_120000_create_monitoramento_tables.php'))->up();

        config(['status.alerta_dev' => 'dev@exemplo.com', 'status.falhas_para_alertar' => 2, 'monitoramento.servicos' => ['api' => 'API', 'dns' => 'DNS']]);
        foreach (['api', 'dns'] as $servico) {
            Cache::store('file')->forget("monitoramento:{$servico}");
        }

        $this->sondas = new class extends Sondas
        {
            public array $resposta = [];

            public function executar(): array
            {
                return $this->resposta;
            }
        };
        $this->app->instance(Sondas::class, $this->sondas);
    }

    private function leitura(string $status, ?float $ms = 20.0): array
    {
        return ['api' => ['status' => $status, 'latencia_ms' => $ms, 'metricas' => ['x' => 1]]];
    }

    public function test_primeira_leitura_saudavel_grava_amostra_sem_alertar(): void
    {
        Mail::fake();
        $this->sondas->resposta = $this->leitura('ok');

        $this->artisan('monitoramento:coletar')->assertSuccessful();

        $this->assertSame(1, MonitoramentoAmostra::count());
        Mail::assertNothingSent();
        $this->assertSame(0, MonitoramentoIncidente::count());
    }

    public function test_critico_so_alerta_na_segunda_amostra_seguida_e_normaliza_na_hora(): void
    {
        Mail::fake();
        $this->sondas->resposta = $this->leitura('ok');
        $this->artisan('monitoramento:coletar');

        $this->sondas->resposta = $this->leitura('critico', null);
        $this->artisan('monitoramento:coletar');
        Mail::assertNothingSent(); // 1 falha só: oscilação

        $this->artisan('monitoramento:coletar');
        Mail::assertSent(NotificacaoMail::class, fn ($m) => str_contains($m->assunto, 'CRÍTICO'));
        $incidente = MonitoramentoIncidente::firstOrFail();
        $this->assertSame('critico', $incidente->nivel);
        $this->assertNull($incidente->resolvido_em);

        $this->sondas->resposta = $this->leitura('ok');
        $this->artisan('monitoramento:coletar');
        Mail::assertSent(NotificacaoMail::class, fn ($m) => str_contains($m->assunto, 'normalizado'));
        $this->assertNotNull($incidente->fresh()->resolvido_em);
    }

    public function test_primeira_leitura_ruim_confirma_na_hora(): void
    {
        Mail::fake();
        $this->sondas->resposta = $this->leitura('atencao', 900.0);

        $this->artisan('monitoramento:coletar');

        Mail::assertSent(NotificacaoMail::class, fn ($m) => str_contains($m->assunto, 'ATENÇÃO'));
        $this->assertSame('atencao', MonitoramentoIncidente::firstOrFail()->nivel);
    }

    public function test_metrics_exige_token_e_some_quando_desligado(): void
    {
        MonitoramentoAmostra::create(['servico' => 'api', 'status' => 'atencao', 'latencia_ms' => 12.5, 'metricas' => ['conexoes' => 3]]);

        config(['monitoramento.metrics_token' => '']);
        $this->getJson('/api/monitoramento/metrics')->assertNotFound();

        config(['monitoramento.metrics_token' => 'segredo']);
        $this->getJson('/api/monitoramento/metrics')->assertUnauthorized();
        $this->getJson('/api/monitoramento/metrics', ['Authorization' => 'Bearer errado'])->assertUnauthorized();

        $texto = $this->get('/api/monitoramento/metrics', ['Authorization' => 'Bearer segredo'])->assertOk()->getContent();
        $this->assertStringContainsString('cadimov_servico_status{servico="api"} 1', $texto);
        $this->assertStringContainsString('cadimov_servico_latencia_ms{servico="api"} 12.5', $texto);
        $this->assertStringContainsString('cadimov_servico_metrica{servico="api",nome="conexoes"} 3', $texto);
    }

    public function test_painel_so_para_super_admin_e_situacao_reflete_o_pior_servico(): void
    {
        MonitoramentoAmostra::create(['servico' => 'api', 'status' => 'ok', 'latencia_ms' => 10]);
        MonitoramentoAmostra::create(['servico' => 'dns', 'status' => 'critico', 'latencia_ms' => null]);
        $controller = new MonitoramentoController;

        $resposta = $controller->index($this->atorComo('super_admin'))->getData(true);
        $this->assertSame('critico', $resposta['situacao']);
        $this->assertSame(['api', 'dns'], array_column($resposta['servicos'], 'servico'));

        $serie = $controller->serie($this->atorComo('super_admin'), 'api')->getData(true);
        $this->assertCount(1, $serie['pontos']);

        try {
            $controller->index($this->atorComo('supervisor_geral'));
            $this->fail('Esperava 403.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_rotas_http_exigem_login_permissao_e_super_admin(): void
    {
        MonitoramentoAmostra::create(['servico' => 'api', 'status' => 'ok', 'latencia_ms' => 10]);
        $permissao = Permission::forceCreate(['nome' => 'usuarios.gerenciar']);

        $tokenDe = function (string $perfil) use ($permissao): array {
            $role = Role::forceCreate(['nome' => $perfil, 'nivel' => 10]);
            $role->permissions()->attach($permissao->id);
            $user = User::factory()->create();
            $user->roles()->attach($role->id, ['ativo' => true]);

            return ['Authorization' => 'Bearer '.$user->createToken('t', ['role:'.$role->id])->plainTextToken];
        };

        // Mesmo app em todas as chamadas: sem isso o guard reaproveita o usuário da anterior.
        $chamar = function (string $url, array $headers = []) {
            $this->app['auth']->forgetGuards();

            return $this->getJson($url, $headers);
        };

        $chamar('/api/monitoramento')->assertUnauthorized();
        $chamar('/api/monitoramento', $tokenDe('supervisor_geral'))->assertForbidden();

        $super = $tokenDe(Role::SUPER_ADMIN);
        $chamar('/api/monitoramento', $super)->assertOk()->assertJsonPath('servicos.0.servico', 'api');
        $chamar('/api/monitoramento/api/serie?horas=1', $super)->assertOk()->assertJsonCount(1, 'pontos');
        $chamar('/api/monitoramento/inexistente/serie', $super)->assertNotFound();
        $chamar('/api/monitoramento/incidentes', $super)->assertOk();
    }

    private function atorComo(string $perfil): Request
    {
        $ator = new class extends User
        {
            public string $perfil = '';

            public function currentRole(): ?Role
            {
                $role = new Role;
                $role->nome = $this->perfil;

                return $role;
            }
        };
        $ator->perfil = $perfil;

        return tap(Request::create('/x'))->setUserResolver(fn () => $ator);
    }

    public function test_sonda_do_ponto_mede_conexao_tcp_dos_terminais_ativos(): void
    {
        Schema::create('terminais_ponto', function ($t) {
            $t->id();
            $t->string('nome')->nullable();
            $t->string('ip')->nullable();
            $t->unsignedInteger('porta')->nullable();
            $t->boolean('usa_https')->default(false);
            $t->boolean('ativo')->default(true);
            $t->timestamp('ultimo_contato')->nullable();
            $t->timestamp('ultimo_evento_em')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });
        config(['monitoramento.servicos' => ['ponto' => 'Relógio de ponto']]);
        $sondas = new Sondas;

        // Sem terminal ativo a sonda some do painel (nada a medir).
        $this->assertSame([], $sondas->executar());

        // "Terminal" de verdade: um socket escutando; e uma porta fechada.
        $servidor = stream_socket_server('tcp://127.0.0.1:0');
        $viva = (int) substr(strrchr(stream_socket_get_name($servidor, false), ':'), 1);
        $morta = (function () {
            $s = stream_socket_server('tcp://127.0.0.1:0');
            $porta = (int) substr(strrchr(stream_socket_get_name($s, false), ':'), 1);
            fclose($s);

            return $porta;
        })();
        $linha = fn (int $porta, bool $ativo = true) => ['ip' => '127.0.0.1', 'porta' => $porta, 'ativo' => $ativo];

        DB::table('terminais_ponto')->insert([$linha($viva), $linha($morta, false)]); // inativo é ignorado
        $this->assertSame('ok', $sondas->executar()['ponto']['status']);

        DB::table('terminais_ponto')->insert($linha($morta));
        $resultado = $sondas->executar()['ponto'];
        $this->assertSame('atencao', $resultado['status']);
        $this->assertSame(['terminais' => 2, 'terminais_fora' => 1], $resultado['metricas']);

        DB::table('terminais_ponto')->where('porta', $viva)->delete();
        $this->assertSame('critico', $sondas->executar()['ponto']['status']);
        fclose($servidor);
    }

    public function test_recursos_exige_super_admin_e_devolve_containers_e_processos(): void
    {
        $recursos = new class extends Recursos
        {
            public function containers(): array
            {
                return [['container' => 'x', 'nome' => 'X', 'cpu_pct' => 1.0, 'mem_pct' => 2.0, 'mem_uso' => '1MiB / 2GiB']];
            }

            public function processos(int $limite = 12): array
            {
                return [['pid' => 123, 'cpu_pct' => 3.0, 'mem_pct' => 4.0, 'comando' => 'php artisan serve']];
            }
        };
        $this->app->instance(Recursos::class, $recursos);

        $controller = new MonitoramentoController;

        $resposta = $controller->recursos($this->atorComo(Role::SUPER_ADMIN), $recursos)->getData(true);
        $this->assertSame('x', $resposta['containers'][0]['container']);
        $this->assertSame(123, $resposta['processos'][0]['pid']);

        try {
            $controller->recursos($this->atorComo('supervisor_geral'), $recursos);
            $this->fail('Esperava 403.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }
}
