<?php

namespace Tests\Feature;

use App\Models\Competition;
use App\Models\Registration;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class InvoiceCustomizationAndBusinessThemeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Setting::flushMemoryCache(true);
        Cache::flush();
    }

    protected function createSuperAdmin(): User
    {
        return User::create([
            'name' => 'Super Admin Test',
            'email' => 'superadmin-inv@test.local',
            'password' => bcrypt('password123'),
            'role' => 'super_admin',
            'is_active' => true,
            'must_change_password' => false,
        ]);
    }

    protected function createSampleRegistration(array $overrides = []): Registration
    {
        $competition = Competition::firstOrCreate(
            ['id' => 'olimpiade-matematika-test'],
            [
                'title' => 'Olimpiade Matematika Terpadu',
                'category' => 'akademik',
                'category_label' => 'Akademik',
                'fee' => 60000,
                'max_quota' => 100,
                'current_quota' => 1,
                'status' => 'open',
                'participant_type' => 'Individu',
                'participants_rule' => 'Individu (1 Peserta)',
                'tm_date' => '20/10/2026',
                'contact_person' => '081234567890',
            ]
        );

        return Registration::create(array_merge([
            'reg_code' => 'SA26-TEST01',
            'competition_id' => $competition->id,
            'school_name' => 'MTs Negeri 1 Jember',
            'mentor_name' => 'Ahmad Fauzi, S.Pd.',
            'mentor_wa' => '6281277778888',
            'package_type' => 'Reguler (Satuan)',
            'competition_title' => 'Olimpiade Matematika Terpadu',
            'participants_names' => 'Rian Hidayat, Siti Aisyah',
            'total_fee' => 120000,
            'registration_status' => 'Diterima',
            'payment_status' => 'Terverifikasi',
            'payment_method' => 'Transfer Bank',
            'custom_fields' => [
                'biodata_peserta' => [
                    ['nama_lengkap' => 'Rian Hidayat', 'kelas' => '9A'],
                    ['nama_lengkap' => 'Siti Aisyah', 'kelas' => '8B'],
                ],
            ],
        ], $overrides));
    }

    public function test_invoice_config_syncs_school_name_from_database_and_upgrades_legacy_footer(): void
    {
        Setting::set('school_name', 'MA Wahid Hasyim Balung Jember');
        Setting::set('event_name', 'SEMARAK ALIYAH XV 2027');
        Setting::set('event_edition', 'XV');
        Setting::set('event_year', '2027');

        // Simulasikan nilai legacy yang dulu ter-hardcode di database
        Setting::set('invoice_kop_school', 'MA Unggulan Wahid Hasyim Balung');
        Setting::set(
            'invoice_footer_note',
            'Dokumen ini diterbitkan secara sah dan otomatis oleh Sistem Informasi Semarak Aliyah XIV MA Unggulan Wahid Hasyim Balung.'
        );

        Setting::flushMemoryCache(true);
        $config = Setting::getInvoiceConfig();

        $this->assertSame('MA Wahid Hasyim Balung Jember', $config['school_name']);
        $this->assertSame('MA Wahid Hasyim Balung Jember', $config['kop_school']);
        $this->assertStringContainsString('MA Wahid Hasyim Balung Jember', $config['footer_note']);
        $this->assertStringContainsString('SEMARAK ALIYAH XV 2027', $config['footer_note']);
        $this->assertStringNotContainsString('MA Unggulan Wahid Hasyim Balung', $config['footer_note']);
    }

    public function test_treasurer_signer_auto_syncs_from_users_table_and_supports_user_selection_and_custom_role(): void
    {
        $bendahara = User::create([
            'name' => 'Hj. Siti Aminah, S.E.',
            'email' => 'bendahara@test.local',
            'password' => bcrypt('password123'),
            'role' => 'bendahara',
            'division' => 'Keuangan',
            'is_active' => true,
            'must_change_password' => false,
        ]);

        $ketua = User::create([
            'name' => 'Drs. Ahmad Dahlan, M.Pd.',
            'email' => 'ketua@test.local',
            'password' => bcrypt('password123'),
            'role' => 'ketua_panitia',
            'division' => 'Pimpinan',
            'is_active' => true,
            'must_change_password' => false,
        ]);

        // 1. Mode auto default mengambil akun bendahara aktif dari tabel users
        Setting::set('treasurer_role', 'Koordinator Keuangan Panitia');
        Setting::flushMemoryCache(true);
        $autoConfig = Setting::getInvoiceConfig();

        $this->assertSame('auto', $autoConfig['treasurer_user_id']);
        $this->assertSame('Hj. Siti Aminah, S.E.', $autoConfig['treasurer_name']);
        $this->assertSame('Koordinator Keuangan Panitia', $autoConfig['treasurer_role']);
        $this->assertNotSame('M. Irfan Zidni, S.Pd.', $autoConfig['treasurer_name']);

        // 2. Mode memilih ID akun panitia tertentu — live sync bila nama akun berubah di DB
        Setting::set('invoice_treasurer_user_id', (string) $ketua->id);
        Setting::set('treasurer_role', 'Ketua Panitia Pelaksana');
        Setting::flushMemoryCache(true);
        $userConfig = Setting::getInvoiceConfig();

        $this->assertSame((string) $ketua->id, $userConfig['treasurer_user_id']);
        $this->assertSame('Drs. Ahmad Dahlan, M.Pd.', $userConfig['treasurer_name']);
        $this->assertSame('Ketua Panitia Pelaksana', $userConfig['treasurer_role']);

        $ketua->update(['name' => 'H. Ahmad Dahlan, M.Pd.']);
        Setting::flushMemoryCache(true);
        $this->assertSame('H. Ahmad Dahlan, M.Pd.', Setting::getInvoiceConfig()['treasurer_name']);

        // 3. Mode manual/custom
        Setting::set('invoice_treasurer_user_id', 'custom');
        Setting::set('treasurer_name', 'Nadia Kusuma, S.Ak.');
        Setting::set('treasurer_role', 'Staf Administrasi Keuangan');
        Setting::flushMemoryCache(true);
        $customConfig = Setting::getInvoiceConfig();

        $this->assertSame('custom', $customConfig['treasurer_user_id']);
        $this->assertSame('Nadia Kusuma, S.Ak.', $customConfig['treasurer_name']);
        $this->assertSame('Staf Administrasi Keuangan', $customConfig['treasurer_role']);

        // Pastikan getInvoiceCommitteeOptions memprioritaskan bendahara di urutan pertama
        $options = Setting::getInvoiceCommitteeOptions();
        $this->assertNotEmpty($options);
        $this->assertSame((string) $bendahara->id, $options[0]['id']);
    }

    public function test_theme_normalization_maps_legacy_professional_to_business(): void
    {
        $this->assertSame('business', Setting::normalizeInvoiceTheme('professional'));
        $this->assertSame('business', Setting::normalizeInvoiceTheme('business'));
        $this->assertSame('formal', Setting::normalizeInvoiceTheme('formal'));
        $this->assertSame('formal', Setting::normalizeInvoiceTheme(null));

        Setting::set('invoice_theme', 'professional');
        Setting::flushMemoryCache(true);

        $this->assertSame('business', Setting::getInvoiceConfig()['theme']);
    }

    public function test_admin_invoice_customization_endpoints_load_save_and_reset_with_db_sync(): void
    {
        $admin = $this->createSuperAdmin();
        $bendahara = User::create([
            'name' => 'Ustadzah Nurul Hidayah, S.Pd.',
            'email' => 'nurul-bendahara@test.local',
            'password' => bcrypt('password123'),
            'role' => 'bendahara',
            'is_active' => true,
            'must_change_password' => false,
        ]);

        Setting::set('school_name', 'MA Unggulan Wahid Hasyim Balung (DB Resmi)');
        Setting::set('event_name', 'SEMARAK ALIYAH XIV 2026');
        Setting::flushMemoryCache(true);

        // 1. GET halaman kustomisasi
        $getResponse = $this->actingAs($admin, 'web')
            ->withHeaders(['X-Portal-Type' => 'admin'])
            ->get('/admin/pengaturan/kop-invoice');

        $getResponse->assertStatus(200);
        $getResponse->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Settings/InvoiceCustomization')
            ->where('schoolProfile.school_name', 'MA Unggulan Wahid Hasyim Balung (DB Resmi)')
            ->where('config.treasurer_name', 'Ustadzah Nurul Hidayah, S.Pd.')
            ->has('committeeUsers', 2)
        );

        // 2. POST simpan pengaturan Tema Bisnis + jabatan kustom + user panitia DB
        $postResponse = $this->actingAs($admin, 'web')
            ->withHeaders(['X-Portal-Type' => 'admin'])
            ->post('/admin/pengaturan/kop-invoice', [
                'theme' => 'business',
                'kop_yayasan' => 'YAYASAN WAHID HASYIM BALUNG',
                'kop_committee' => 'PANITIA SEMARAK ALIYAH XIV',
                'kop_school' => 'MA Unggulan Wahid Hasyim Balung (DB Resmi)',
                'kop_address' => 'Jl. Pendidikan No. 1 Balung',
                'kop_contact' => 'Telp: 0812-0000-0000',
                'logo_size' => 68,
                'stamp_type' => 'custom',
                'stamp_mode' => 'digital',
                'stamp_top_text' => 'SEMARAK ALIYAH XIV',
                'stamp_center_text' => '★',
                'stamp_bottom_text' => 'MA WAHID HASYIM',
                'stamp_color' => '#2563eb',
                'stamp_rotation' => -8,
                'sig_city' => 'Balung - Jember',
                'treasurer_user_id' => (string) $bendahara->id,
                'treasurer_name' => '',
                'treasurer_role' => 'Koordinator Keuangan Pelaksana',
                'treasurer_subrole' => 'Panitia {nama_event}',
                'footer_note' => 'Kwitansi resmi {nama_event} — {nama_sekolah}.',
            ]);

        $postResponse->assertRedirect();
        Setting::flushMemoryCache(true);

        $saved = Setting::getInvoiceConfig();
        $this->assertSame('business', $saved['theme']);
        $this->assertSame((string) $bendahara->id, $saved['treasurer_user_id']);
        $this->assertSame('Ustadzah Nurul Hidayah, S.Pd.', $saved['treasurer_name']);
        $this->assertSame('Koordinator Keuangan Pelaksana', $saved['treasurer_role']);
        $this->assertSame('Panitia SEMARAK ALIYAH XIV 2026', $saved['treasurer_subrole']);
        $this->assertSame(
            'Kwitansi resmi SEMARAK ALIYAH XIV 2026 — MA Unggulan Wahid Hasyim Balung (DB Resmi).',
            $saved['footer_note']
        );

        // 3. POST reset mengembalikan sinkronisasi DB (bukan string hardcoded lama)
        $resetResponse = $this->actingAs($admin, 'web')
            ->withHeaders(['X-Portal-Type' => 'admin'])
            ->post('/admin/pengaturan/kop-invoice/reset');

        $resetResponse->assertRedirect();
        Setting::flushMemoryCache(true);

        $resetConfig = Setting::getInvoiceConfig();
        $this->assertSame('auto', $resetConfig['treasurer_user_id']);
        $this->assertSame('Ustadzah Nurul Hidayah, S.Pd.', $resetConfig['treasurer_name']);
        $this->assertStringContainsString('MA Unggulan Wahid Hasyim Balung (DB Resmi)', $resetConfig['footer_note']);
    }

    public function test_business_theme_print_invoice_renders_refined_ui_without_lunas_stamp_and_with_db_sync(): void
    {
        $admin = $this->createSuperAdmin();
        $bendahara = User::create([
            'name' => 'Hj. Nurul Hidayah, S.Pd.',
            'email' => 'bendahara-print@test.local',
            'password' => bcrypt('password123'),
            'role' => 'bendahara',
            'is_active' => true,
            'must_change_password' => false,
        ]);

        Setting::set('school_name', 'MA Wahid Hasyim Balung — Resmi DB');
        Setting::set('event_name', 'SEMARAK ALIYAH XIV 2026');
        Setting::set('event_edition', 'XIV');
        Setting::set('event_year', '2026');
        Setting::set('invoice_theme', 'business');
        Setting::set('invoice_treasurer_user_id', (string) $bendahara->id);
        Setting::set('treasurer_role', 'Koordinator Keuangan Pelaksana');
        Setting::set('invoice_footer_note', 'Dokumen ini diterbitkan secara sah dan otomatis oleh Sistem Informasi {nama_event} — {nama_sekolah}.');
        Setting::flushMemoryCache(true);

        $reg = $this->createSampleRegistration();

        // Uji route admin dengan ?theme=business
        $response = $this->actingAs($admin, 'web')
            ->withHeaders(['X-Portal-Type' => 'admin'])
            ->get("/admin/invoice/{$reg->id}?theme=business");

        $response->assertStatus(200);
        $html = $response->getContent();

        // 1. Istilah "Bisnis" menggantikan "Tema Profesional"
        $this->assertStringContainsString('Tema Bisnis', $html);
        $this->assertStringNotContainsString('Tema Profesional', $html);

        // 2. Checkbox Cap LUNAS disembunyikan di toolbar saat Tema Bisnis aktif
        $this->assertMatchesRegularExpression('/class="toggle-switch-wrap\s+d-none"\s+id="wrap-chk-lunas-stamp"/', $html);

        // Ekstrak fragmen HTML khusus wrapper Tema Bisnis
        $startPos = strpos($html, 'id="theme-business-wrapper"');
        $endPos = strpos($html, 'id="invoiceClientConfig"');
        $this->assertNotFalse($startPos, 'Wrapper #theme-business-wrapper harus ada.');
        $this->assertNotFalse($endPos, 'Script #invoiceClientConfig harus ada.');
        $businessHtml = substr($html, $startPos, $endPos - $startPos);

        // 3. Tidak ada Cap LUNAS di dalam Tema Bisnis
        $this->assertStringNotContainsString('stamp-lunas-overlay', $businessHtml);
        $this->assertStringNotContainsString('lunas-stamp-all', $businessHtml);

        // 4. UI Nomor Kwitansi eksekutif baru (tanpa pill hashtag lama)
        $this->assertStringContainsString('biz-doc-meta', $businessHtml);
        $this->assertStringContainsString('No. Kwitansi', $businessHtml);
        $this->assertStringContainsString('KW/SA-XIV/2026/SA26-TEST01', $businessHtml);
        $this->assertStringNotContainsString('pro-doc-num-pill', $businessHtml);

        // 5. Struktur Rincian Delegasi baru yang profesional & tidak terlalu tebal
        $this->assertStringContainsString('biz-delegate-list', $businessHtml);
        $this->assertStringContainsString('2 Peserta Terdaftar', $businessHtml);
        $this->assertStringContainsString('biz-delegate-row', $businessHtml);
        $this->assertStringContainsString('Rian Hidayat', $businessHtml);
        $this->assertStringContainsString('Kelas 9A', $businessHtml);
        $this->assertStringContainsString('Siti Aisyah', $businessHtml);
        $this->assertStringContainsString('Kelas 8B', $businessHtml);

        // 6. Penandatangan: jabatan kustom + nama panitia sinkron tabel users (bukan nama dummy lama)
        $this->assertStringContainsString('Koordinator Keuangan Pelaksana', $businessHtml);
        $this->assertStringContainsString('Hj. Nurul Hidayah, S.Pd.', $businessHtml);
        $this->assertStringNotContainsString('M. Irfan Zidni, S.Pd.', $businessHtml);

        // 7. Footer paling bawah sinkron nama sekolah database (bukan hardcoded lama)
        $this->assertStringContainsString('biz-footer', $businessHtml);
        $this->assertStringContainsString('MA Wahid Hasyim Balung — Resmi DB', $businessHtml);
        $this->assertStringNotContainsString('MA Unggulan Wahid Hasyim Balung.', $businessHtml);

        // 8. Backward compatibility: query lama ?theme=professional tetap memetakan ke Tema Bisnis
        $legacyAliasResponse = $this->actingAs($admin, 'web')
            ->withHeaders(['X-Portal-Type' => 'admin'])
            ->get("/admin/invoice/{$reg->id}?theme=professional");
        $legacyAliasResponse->assertStatus(200);
        $this->assertStringContainsString('"defaultTheme":"business"', $legacyAliasResponse->getContent());

        // 9. Public signed URL juga merender Tema Bisnis dengan benar
        $signedUrl = $reg->getSignedInvoiceUrl();
        $publicResponse = $this->get($signedUrl);
        $publicResponse->assertStatus(200);
        $this->assertStringContainsString('"defaultTheme":"business"', $publicResponse->getContent());
        $this->assertStringContainsString('MA Wahid Hasyim Balung — Resmi DB', $publicResponse->getContent());
        $this->assertStringContainsString('Hj. Nurul Hidayah, S.Pd.', $publicResponse->getContent());
    }
}
