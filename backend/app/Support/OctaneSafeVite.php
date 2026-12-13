<?php

namespace App\Support;

use Illuminate\Foundation\Vite;
use Illuminate\Foundation\ViteManifestNotFoundException;

/**
 * Implementasi Vite aman untuk worker long-lived FrankenPHP / Laravel Octane.
 *
 * Secara bawaan, Illuminate\Foundation\Vite menyimpan hasil parsing manifest.json
 * di properti statis `static::$manifests` selama proses PHP hidup dan tidak
 * dibersihkan oleh FlushVite::handle(). Hal ini menyebabkan worker Octane terus
 * merender hash bundle lama (mis. app-OLD.js) pasca `npm run build` di produksi,
 * sehingga dynamic import chunk halaman mengalami 404.
 *
 * Kelas ini memvalidasi tanda tangan berkas (`filemtime:filesize`) sebelum
 * menggunakan cache statis, sehingga pembaruan `public/build/manifest.json`
 * langsung terbaca seketika oleh seluruh worker tanpa menunggu restart manual.
 */
class OctaneSafeVite extends Vite
{
    /**
     * Tanda tangan (mtime:filesize) terakhir per path manifest.json.
     *
     * @var array<string, string>
     */
    protected static array $manifestSignatures = [];

    /**
     * {@inheritdoc}
     */
    public function devServerUrl()
    {
        $url = parent::devServerUrl();
        if (! $url) {
            return null;
        }

        $host = request()->getHost();
        if ($host && ! in_array($host, ['0.0.0.0', ''], true)) {
            $parsed = parse_url($url);
            $scheme = $parsed['scheme'] ?? 'http';
            $port = isset($parsed['port']) ? ':' . $parsed['port'] : ':5173';

            return "{$scheme}://{$host}{$port}";
        }

        return str_replace('0.0.0.0', 'localhost', $url);
    }

    /**
     * {@inheritdoc}
     */
    protected function manifest($buildDirectory)
    {
        $path = $this->manifestPath($buildDirectory);

        clearstatcache(true, $path);

        if (! is_file($path)) {
            unset(static::$manifests[$path], static::$manifestSignatures[$path]);
            throw new ViteManifestNotFoundException("Vite manifest not found at: {$path}");
        }

        $signature = @filemtime($path) . ':' . @filesize($path);

        if (! isset(static::$manifests[$path]) || (static::$manifestSignatures[$path] ?? null) !== $signature) {
            $contents = @file_get_contents($path);
            $decoded = is_string($contents) ? json_decode($contents, true) : null;

            if (is_array($decoded)) {
                static::$manifests[$path] = $decoded;
                static::$manifestSignatures[$path] = $signature;
            } elseif (! isset(static::$manifests[$path])) {
                // Jika file sedang ditulis (transient race), lempar exception standar agar tidak menyimpan null
                throw new ViteManifestNotFoundException("Unable to decode Vite manifest at: {$path}");
            }
        }

        return static::$manifests[$path];
    }

    /**
     * Hitung hash konsisten dari berkas manifest.json aktif (selaras dengan Inertia::version).
     */
    public function currentManifestHash(?string $buildDirectory = null): ?string
    {
        $buildDirectory ??= $this->buildDirectory;

        if ($this->isRunningHot()) {
            return null;
        }

        $path = $this->manifestPath($buildDirectory);
        clearstatcache(true, $path);

        if (! is_file($path)) {
            return null;
        }

        if (in_array('xxh128', hash_algos(), true)) {
            $hash = @hash_file('xxh128', $path);
            if ($hash !== false) {
                return $hash;
            }
        }

        $md5 = @md5_file($path);

        return $md5 !== false ? $md5 : null;
    }

    /**
     * Periksa apakah sebuah entry asset (mis. halaman Inertia) tersedia di manifest aktif
     * atau di filesystem saat mode Vite hot dev, tanpa melempar exception.
     */
    public function hasEntry(string $entry, ?string $buildDirectory = null): bool
    {
        $buildDirectory ??= $this->buildDirectory;

        if ($this->isRunningHot()) {
            return is_file(base_path($entry));
        }

        try {
            $manifest = $this->manifest($buildDirectory);

            return isset($manifest[$entry]);
        } catch (ViteManifestNotFoundException $e) {
            return false;
        }
    }

    /**
     * Kosongkan seluruh cache statis manifest (berguna untuk pengujian / flush manual).
     */
    public static function clearManifestCache(): void
    {
        static::$manifests = [];
        static::$manifestSignatures = [];
    }
}
