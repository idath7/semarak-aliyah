<?php

namespace Tests\Feature;

use App\Jobs\SendWhatsAppMessageJob;
use App\Models\Setting;
use App\Models\User;
use App\Models\WaLog;
use App\Services\WhatsAppService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class WhatsAppGatewayOptimizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Setting::flushMemoryCache(true);
        Cache::flush();
        WhatsAppService::clearCache();
    }

    protected function createSuperAdmin(): User
    {
        return User::create([
            'name' => 'Super Admin Test',
            'email' => 'superadmin-wa@test.local',
            'password' => bcrypt('password123'),
            'role' => 'super_admin',
            'is_active' => true,
            'must_change_password' => false,
        ]);
    }

    public function test_wa_gateway_page_renders_with_zero_outbound_http_and_paginates_logs(): void
    {
        Http::fake(function () {
            throw new \RuntimeException('Halaman /admin/pengaturan/wa-gateway dilarang melakukan request HTTP sinkron ke OpenWA.');
        });

        for ($i = 1; $i <= 25; $i++) {
            WaLog::create([
                'phone' => '628123456' . str_pad((string) $i, 4, '0', STR_PAD_LEFT),
                'recipient_name' => "Peserta {$i}",
                'type' => 'new_registration',
                'message' => "Pesan ke-{$i}",
                'status' => ($i % 2 === 0) ? 'success' : 'failed',
                'response_code' => ($i % 2 === 0) ? 200 : 504,
            ]);
        }

        $admin = $this->createSuperAdmin();

        $response = $this->actingAs($admin, 'web')
            ->withHeaders([
                'X-Portal-Type' => 'admin',
            ])
            ->get('/admin/pengaturan/wa-gateway?per_page=10&search=Peserta');

        $response->assertStatus(200);
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Settings/WaGateway')
            ->has('logs.data', 10)
            ->where('logs.total', 25)
            ->where('stats.total_messages', 25)
            ->where('stats.success_messages', 12)
            ->where('stats.failed_messages', 13)
            ->has('gatewayHealth')
        );
        Http::assertNothingSent();
    }

    public function test_auto_fallback_recovers_from_hairpin_nat_timeout_and_caches_route(): void
    {
        Setting::set('wa_gateway_enabled', '1');
        Setting::set('wa_gateway_url', 'https://wacld.maswahas.sch.id');
        Setting::set('wa_gateway_host_ip', '');
        Setting::set('wa_gateway_internal_url', '');
        config(['whatsapp.fallback_host' => '127.0.0.1']);

        $calls = 0;
        Http::fake(function () use (&$calls) {
            $calls++;
            if ($calls === 1) {
                throw new ConnectionException('cURL error 28: Connection timed out after 3000 milliseconds');
            }
            return Http::response([
                [
                    'id' => '0571fd01-e2d4-495e-9cf7-1c3c272b7b6b',
                    'name' => 'semarak_utama',
                    'status' => 'READY',
                    'phone' => '6283850070767',
                    'pushName' => 'Semarak Bot',
                ],
            ], 200);
        });

        $result = WhatsAppService::testConnection();

        $this->assertTrue($result['success']);
        $this->assertEquals(2, $calls);
        $this->assertStringContainsString('auto_fallback', $result['details']['route_used']);
        $this->assertEquals('127.0.0.1', $result['details']['resolved_ip']);
        $this->assertEquals('127.0.0.1', WhatsAppService::getGatewayHealthSnapshot()['best_route_ip']);
        $this->assertFalse(WhatsAppService::isCircuitOpen());
    }

    public function test_host_ip_override_works_for_separate_lan_machine_topology(): void
    {
        Setting::set('wa_gateway_enabled', '1');
        Setting::set('wa_gateway_url', 'https://wacld.maswahas.sch.id');
        Setting::set('wa_gateway_host_ip', '192.168.12.16');

        Http::fake([
            'https://wacld.maswahas.sch.id/api/sessions' => Http::response([
                [
                    'id' => '0571fd01-e2d4-495e-9cf7-1c3c272b7b6b',
                    'name' => 'lan_session',
                    'status' => 'connected',
                    'phone' => '6283850070767',
                    'pushName' => 'OpenWA LAN',
                ],
            ], 200),
        ]);

        $result = WhatsAppService::testConnection();

        $this->assertTrue($result['success']);
        $this->assertEquals('host_ip_override (192.168.12.16)', $result['details']['route_used']);
        $this->assertEquals('192.168.12.16', $result['details']['resolved_ip']);
    }

    public function test_circuit_breaker_opens_on_connection_timeout_and_fails_fast(): void
    {
        Setting::set('wa_gateway_enabled', '1');
        Setting::set('wa_gateway_url', 'https://wacld.maswahas.sch.id');
        Setting::set('wa_gateway_host_ip', '');
        config(['whatsapp.fallback_host' => '']);

        $attempts = 0;
        Http::fake(function () use (&$attempts) {
            $attempts++;
            throw new ConnectionException('cURL error 28: Connection timed out');
        });

        // Meskipun ada 2 kandidat endpoint (/api/sessions dan /sessions), harus langsung berhenti di percobaan ke-1
        $sessions = WhatsAppService::fetchSessions(true);
        $this->assertEmpty($sessions);
        $this->assertEquals(1, $attempts);
        $this->assertTrue(WhatsAppService::isCircuitOpen());

        // Pengiriman pesan ketika circuit breaker terbuka tidak boleh menembak HTTP keluar
        $sendResult = WhatsAppService::sendMessage('081234567890', 'Halo Tester', 'manual', 'Tester', true);
        $this->assertFalse($sendResult['success']);
        $this->assertTrue($sendResult['circuit_open']);
        $this->assertEquals(1, $attempts);
    }

    public function test_queue_message_creates_pending_log_and_job_updates_existing_row(): void
    {
        Setting::set('wa_gateway_enabled', '1');
        Setting::set('wa_gateway_url', 'https://wacld.maswahas.sch.id');
        Setting::set('wa_sender_session', '0571fd01-e2d4-495e-9cf7-1c3c272b7b6b');

        Queue::fake();

        $queued = WhatsAppService::queueMessage('081234567890', 'Halo Delegasi', 'new_registration', 'Ahmad', true);
        $this->assertTrue($queued['success']);
        $this->assertTrue($queued['queued']);

        $logId = $queued['log_id'];
        $this->assertDatabaseHas('wa_logs', [
            'id' => $logId,
            'phone' => '6281234567890',
            'status' => 'pending',
        ]);

        Queue::assertPushedOn('whatsapp', SendWhatsAppMessageJob::class, function (SendWhatsAppMessageJob $job) use ($logId) {
            return $job->waLogId === $logId;
        });

        // Jalankan job terhadap log yang sudah ada
        Http::fake([
            '*' => Http::response(['messageId' => 'owa-999'], 200),
        ]);

        $job = new SendWhatsAppMessageJob('6281234567890', 'Halo Delegasi', 'new_registration', 'Ahmad', true, $logId);
        $job->handle();

        $this->assertEquals(1, WaLog::count());
        $this->assertDatabaseHas('wa_logs', [
            'id' => $logId,
            'status' => 'success',
            'response_code' => 200,
        ]);
    }

    public function test_test_connection_endpoint_accepts_unsaved_overrides_and_octane_setting_flush(): void
    {
        $admin = $this->createSuperAdmin();

        Http::fake([
            'https://wacld.maswahas.sch.id/api/sessions' => Http::response([
                ['id' => 'sess-1', 'name' => 'bot', 'status' => 'READY', 'phone' => '628111', 'pushName' => 'Bot'],
            ], 200),
        ]);

        $res = $this->actingAs($admin, 'web')
            ->withHeaders(['X-Portal-Type' => 'admin'])
            ->postJson('/admin/pengaturan/wa-gateway/test-connection', [
                'wa_gateway_url' => 'https://wacld.maswahas.sch.id',
                'wa_gateway_host_ip' => '192.168.12.16',
            ]);

        $res->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('details.resolved_ip', '192.168.12.16');

        // Verifikasi Setting::set + flushMemoryCache (simulasi antar worker Octane)
        Setting::set('wa_gateway_host_ip', '10.20.30.40');
        Setting::flushMemoryCache(false);
        $this->assertEquals('10.20.30.40', Setting::get('wa_gateway_host_ip'));
    }
}
