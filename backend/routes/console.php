<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Fitur Pembaruan Otomatis Aplikasi (Docker Hot Update)
|--------------------------------------------------------------------------
| Perintah ini digunakan saat terdapat perbaikan kode, penambahan fitur baru,
| atau migrasi database tanpa perlu mematikan container.
*/
Artisan::command('app:update {--no-cache : Jangan optimasi cache produksi}', function () {
    $this->info('======================================================================');
    $this->info('       MEMULAI PEMBARUAN OTOMATIS APLIKASI SEMARAK ALIYAH XIV         ');
    $this->info('======================================================================');

    // 1. Storage Symlink
    $this->comment('[1/5] Memastikan link penyimpanan publik (storage link)...');
    if (! file_exists(public_path('storage'))) {
        $this->call('storage:link');
    } else {
        $this->info('✓ Link penyimpanan publik (public/storage) sudah aktif.');
    }

    // 2. Database Migrations & Master Categories
    $this->comment('[2/5] Menjalankan migrasi database & sinkronisasi kategori master...');
    $this->call('migrate', ['--force' => true]);
    \App\Models\Category::ensureDefaultsExist();
    $this->info('✓ Kategori master lomba berhasil disinkronkan.');

    // 3. Clear Cache
    $this->comment('[3/5] Membersihkan cache lama aplikasi...');
    $this->call('optimize:clear');

    // 4. Production Cache Optimization
    if (! $this->option('no-cache')) {
        $this->comment('[4/5] Mengompilasi dan mengoptimasi cache konfigurasi, route, dan view...');
        $this->call('config:cache');
        $this->call('route:cache');
        $this->call('view:cache');
    } else {
        $this->comment('[4/5] Mode development: Melewati kompilasi cache.');
    }

    // 5. Reload Octane Workers & Queue Workers (Zero Downtime)
    $this->comment('[5/5] Me-reload worker FrankenPHP Octane & Queue Worker (Zero-Downtime Hot Reload)...');
    try {
        $this->call('octane:reload');
        $this->info('✓ Worker Octane berhasil dimuat ulang!');
    } catch (\Throwable $e) {
        $this->warn('! Peringatan saat me-reload Octane: ' . $e->getMessage());
    }

    try {
        $this->call('queue:restart');
        $this->info('✓ Sinyal restart Queue Worker dikirim!');
    } catch (\Throwable $e) {
        $this->warn('! Peringatan saat mengirim sinyal queue:restart: ' . $e->getMessage());
    }

    $this->info('======================================================================');
    $this->info('       PEMBARUAN APLIKASI SELESAI DENGAN SUKSES!                      ');
    $this->info('======================================================================');
})->purpose('Menjalankan pembaruan aplikasi otomatis: migrasi, optimasi cache, dan reload worker Octane');

Artisan::command('competitions:sync-mandatory-fields', function () {
    $this->info('Menyinkronkan 8 Field Identitas & Paket Standar ke seluruh cabang lomba...');
    $competitions = \App\Models\Competition::all();
    $updatedCount = 0;

    foreach ($competitions as $comp) {
        $existing = $comp->custom_fields ?? [];
        $synced = \App\Http\Controllers\AdminPanelController::ensureMandatoryFields($existing);
        $comp->custom_fields = $synced;
        $comp->save();
        $this->line("✓ Cabang [{$comp->id}] {$comp->title}: " . count($synced) . " field.");
        $updatedCount++;
    }

    $this->info("Berhasil menyinkronkan {$updatedCount} cabang lomba dengan 8 field identitas & paket standar!");
})->purpose('Sinkronisasi 8 field standar (Sekolah, Kecamatan, NPSN, Alamat, Pendamping, WA, Email, Kode Paket Komplit) ke seluruh cabang lomba');

/*
|--------------------------------------------------------------------------
| Jadwal Otomatis Cadangan Aplikasi & Database (Docker & Google Drive)
|--------------------------------------------------------------------------
*/
try {
    $backupEnabled = filter_var(\App\Models\Setting::get('backup_schedule_enabled', '0'), FILTER_VALIDATE_BOOLEAN);
    $backupFreq = \App\Models\Setting::get('backup_schedule_frequency', 'daily');
    $backupTime = \App\Models\Setting::get('backup_schedule_time', '02:00');
    $backupFormat = \App\Models\Setting::get('backup_schedule_format', 'both');
    $backupGdrive = filter_var(\App\Models\Setting::get('backup_schedule_gdrive', '0'), FILTER_VALIDATE_BOOLEAN);

    $backupCmd = 'backup:run --format=' . escapeshellarg($backupFormat);
    if ($backupGdrive) {
        $backupCmd .= ' --gdrive';
    }

    $scheduledBackup = \Illuminate\Support\Facades\Schedule::command($backupCmd)
        ->when(function () {
            return filter_var(\App\Models\Setting::get('backup_schedule_enabled', '0'), FILTER_VALIDATE_BOOLEAN);
        })
        ->name('semarak:scheduled-backup')
        ->withoutOverlapping(60)
        ->appendOutputTo(storage_path('logs/backup-cron.log'));

    if ($backupFreq === 'hourly') {
        $scheduledBackup->hourly();
    } elseif ($backupFreq === 'weekly') {
        $scheduledBackup->weeklyOn(1, $backupTime ?: '02:00');
    } elseif ($backupFreq === 'monthly') {
        $scheduledBackup->monthlyOn(1, $backupTime ?: '02:00');
    } else {
        $scheduledBackup->dailyAt($backupTime ?: '02:00');
    }
} catch (\Throwable $e) {
    \Illuminate\Support\Facades\Schedule::command('backup:run')
        ->dailyAt('02:00')
        ->name('semarak:scheduled-backup-fallback');
}

/*
|--------------------------------------------------------------------------
| Manajemen Antrean & Pemeliharaan Log WhatsApp Gateway
|--------------------------------------------------------------------------
*/
Artisan::command('wa:prune-logs {--days=30 : Hapus log WA yang lebih lama dari N hari}', function () {
    $days = max(1, (int) $this->option('days'));
    $deleted = \App\Models\WaLog::where('created_at', '<', now()->subDays($days))->delete();
    \Illuminate\Support\Facades\Cache::forget(\App\Services\WhatsAppService::CACHE_KEY_LOG_STATS);
    $this->info("Berhasil menghapus {$deleted} baris log WA yang berusia > {$days} hari.");
})->purpose('Membersihkan log pengiriman WhatsApp lama agar query tetap ringan');

try {
    // Fallback otomatis: jalankan antrean WA lewat scheduler bila container semarak_queue_worker belum aktif
    \Illuminate\Support\Facades\Schedule::command('queue:work redis --queue=whatsapp,default --stop-when-empty --max-time=45 --tries=3')
        ->everyMinute()
        ->when(function () {
            return !\Illuminate\Support\Facades\Cache::has('semarak_queue_worker_heartbeat');
        })
        ->name('semarak:wa-queue-fallback')
        ->withoutOverlapping(2);

    // Pembersihan harian log WhatsApp > 30 hari
    \Illuminate\Support\Facades\Schedule::command('wa:prune-logs --days=30')
        ->dailyAt('03:15')
        ->name('semarak:wa-prune-logs')
        ->withoutOverlapping(10);
} catch (\Throwable $e) {
    // Abaikan kegagalan registrasi jadwal saat bootstrap awal / tanpa cache driver
}

