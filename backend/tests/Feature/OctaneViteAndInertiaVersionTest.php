<?php

namespace Tests\Feature;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use App\Support\OctaneSafeVite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Vite;
use Illuminate\Http\Request;
use Tests\TestCase;

class OctaneViteAndInertiaVersionTest extends TestCase
{
    use RefreshDatabase;

    public function test_octane_safe_vite_reloads_manifest_when_file_changes_within_same_php_process(): void
    {
        $vite = app(Vite::class);
        $this->assertInstanceOf(OctaneSafeVite::class, $vite);

        OctaneSafeVite::clearManifestCache();

        $buildDir = '_test_vite_octane_' . bin2hex(random_bytes(4));
        $fullDir = public_path($buildDir);
        $manifestPath = $fullDir . DIRECTORY_SEPARATOR . 'manifest.json';

        mkdir($fullDir, 0777, true);

        try {
            // 1. Tulis manifest versi awal (v1)
            $manifestV1 = [
                'resources/js/app.js' => [
                    'file' => 'assets/app-OLD111.js',
                    'src' => 'resources/js/app.js',
                    'isEntry' => true,
                ],
            ];
            file_put_contents($manifestPath, json_encode($manifestV1));
            touch($manifestPath, time() - 10);

            $assetV1 = $vite->asset('resources/js/app.js', $buildDir);
            $hashV1 = $vite->currentManifestHash($buildDir);

            $this->assertStringContainsString('assets/app-OLD111.js', $assetV1);
            $this->assertNotEmpty($hashV1);

            // 2. Simulasikan `npm run build` menulis manifest v2 pada proses worker PHP yang SAMA
            $manifestV2 = [
                'resources/js/app.js' => [
                    'file' => 'assets/app-NEW999999.js',
                    'src' => 'resources/js/app.js',
                    'isEntry' => true,
                    'dynamicImports' => ['resources/js/Pages/Admin/Dashboard.vue'],
                ],
            ];
            file_put_contents($manifestPath, json_encode($manifestV2));
            touch($manifestPath, time() + 5);

            // Tanpa restart worker dan tanpa clearManifestCache(), harus langsung terbaca v2!
            $assetV2 = $vite->asset('resources/js/app.js', $buildDir);
            $hashV2 = $vite->currentManifestHash($buildDir);

            $this->assertStringContainsString('assets/app-NEW999999.js', $assetV2);
            $this->assertNotSame($hashV1, $hashV2);
        } finally {
            @unlink($manifestPath);
            @rmdir($fullDir);
            OctaneSafeVite::clearManifestCache();
        }
    }

    public function test_handle_inertia_requests_version_uses_manifest_and_triggers_409_on_stale_version(): void
    {
        $manifestPath = public_path('build/manifest.json');
        $this->assertFileExists($manifestPath, 'public/build/manifest.json harus tersedia dari hasil Vite build.');

        // Meskipun ASSET_URL diisi, version() tetap wajib berbasis hash manifest.json
        config(['app.asset_url' => 'https://cdn-static.example.test']);

        $middleware = app(HandleInertiaRequests::class);
        $version = $middleware->version(Request::create('/login', 'GET'));
        $expectedHash = in_array('xxh128', hash_algos(), true)
            ? hash_file('xxh128', $manifestPath)
            : md5_file($manifestPath);

        $this->assertSame($expectedHash, $version);

        // Permintaan Inertia membawa X-Inertia-Version lama -> wajib 409 + X-Inertia-Location
        $response = $this->withHeaders([
            'X-Portal-Type' => 'admin',
            'X-Inertia' => 'true',
            'X-Inertia-Version' => 'stale-old-version-from-before-deploy',
        ])->get('/login');

        $response->assertStatus(409);
        $this->assertNotEmpty($response->headers->get('X-Inertia-Location'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function test_html_document_response_includes_anti_stale_cache_control_headers(): void
    {
        $response = $this->withHeaders([
            'X-Portal-Type' => 'admin',
        ])->get('/login');

        $response->assertStatus(200);
        $cacheControl = strtolower((string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-store', $cacheControl);
        $this->assertStringContainsString('no-cache', $cacheControl);
        $this->assertSame('no-cache', strtolower((string) $response->headers->get('Pragma')));
        $this->assertStringNotContainsString('id="admin-boot-shell"', $response->getContent());
    }

    public function test_admin_page_renders_instant_boot_shell_preloads_page_chunk_and_avoids_duplicate_fonts(): void
    {
        $admin = User::create([
            'name' => 'Super Admin Reload Test',
            'email' => 'reload-admin@test.local',
            'password' => bcrypt('password123'),
            'role' => 'super_admin',
            'is_active' => true,
            'must_change_password' => false,
        ]);

        $response = $this->actingAs($admin, 'web')
            ->withHeaders(['X-Portal-Type' => 'admin'])
            ->get('/admin/pengaturan/kop-invoice');

        $response->assertStatus(200);
        $html = $response->getContent();

        // 1. Instant Admin App Shell & anti-transition-flash class hadir sejak frame 0
        $this->assertStringContainsString('admin-booting admin-no-transitions', $html);
        $this->assertStringContainsString('id="admin-boot-shell"', $html);
        $this->assertStringContainsString('id="admin-boot-shell-script"', $html);

        // 2. Chunk halaman aktif dipreload langsung oleh @vite di <head> (tanpa waterfall)
        $this->assertMatchesRegularExpression('/assets\/InvoiceCustomization-[A-Za-z0-9_-]+\.js/', $html);

        // 3. Tidak ada duplikasi link fonts.css / remixicon.css eksternal pada rute Vite Admin
        $this->assertStringNotContainsString('/assets/css/fonts.css', $html);
        $this->assertStringNotContainsString('/assets/vendor/remixicon/remixicon.css', $html);
        $this->assertStringNotContainsString('/assets/vendor/boxicons/css/boxicons.min.css', $html);
    }
}
