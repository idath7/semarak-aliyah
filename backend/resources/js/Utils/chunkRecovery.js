const RELOAD_GUARD_KEY = 'semarak_chunk_reload_guard';
const DEFAULT_COOLDOWN_MS = 15000;

const CHUNK_ERROR_PATTERNS = [
    /failed to fetch dynamically imported module/i,
    /importing a module script failed/i,
    /error loading dynamically imported module/i,
    /unable to preload css/i,
    /loading (?:css )?chunk .* failed/i,
    /chunkloaderror/i,
];

/**
 * Deteksi apakah error berasal dari kegagalan memuat chunk Vite/ES Module
 * (umum terjadi ketika tab lama mengakses chunk hash yang telah terhapus pasca deploy).
 */
export function isChunkLoadError(err) {
    if (!err) return false;
    const msg = typeof err === 'string'
        ? err
        : [err.name, err.message, err.toString?.()].filter(Boolean).join(' ');
    return CHUNK_ERROR_PATTERNS.some((re) => re.test(msg));
}

/**
 * Penjaga anti-infinite-loop berbasis sessionStorage:
 * Maksimal 1 kali auto-reload dalam jendela cooldownMs (default 15 detik).
 */
export function shouldAllowAutoReload(storage, targetKey = '', nowMs = Date.now(), cooldownMs = DEFAULT_COOLDOWN_MS) {
    if (!storage) return false;
    try {
        const raw = storage.getItem(RELOAD_GUARD_KEY);
        if (raw) {
            const parsed = JSON.parse(raw);
            if (parsed && typeof parsed.ts === 'number' && (nowMs - parsed.ts) < cooldownMs) {
                return false;
            }
        }
        storage.setItem(RELOAD_GUARD_KEY, JSON.stringify({
            ts: nowMs,
            key: String(targetKey || ''),
        }));
        return true;
    } catch (e) {
        return false;
    }
}

/**
 * Pulihkan halaman secara mulus ketika dynamic import chunk gagal (404):
 * - Jika menuju URL berbeda (mis. klik menu sidebar), langsung navigasi penuh ke URL tujuan.
 * - Jika di URL yang sama, lakukan hard reload.
 * Mengembalikan true bila pemulihan dijalankan, false bila ditahan cooldown guard.
 */
export function attemptChunkRecovery(targetUrl = null, options = {}) {
    if (typeof window === 'undefined') return false;
    const storage = options.storage ?? window.sessionStorage;
    const cooldownMs = options.cooldownMs ?? DEFAULT_COOLDOWN_MS;
    const currentHref = window.location.href;
    const destination = targetUrl || currentHref;

    if (!shouldAllowAutoReload(storage, destination, Date.now(), cooldownMs)) {
        return false;
    }

    try {
        if (destination && destination !== currentHref) {
            window.location.assign(destination);
        } else {
            window.location.reload();
        }
        return true;
    } catch (e) {
        return false;
    }
}
