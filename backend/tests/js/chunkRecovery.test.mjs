import test from 'node:test';
import assert from 'node:assert/strict';
import { isChunkLoadError, shouldAllowAutoReload } from '../../resources/js/Utils/chunkRecovery.js';

function createMemoryStorage() {
  const map = new Map();
  return {
    getItem: (k) => (map.has(k) ? map.get(k) : null),
    setItem: (k, v) => map.set(k, String(v)),
    removeItem: (k) => map.delete(k),
  };
}

test('isChunkLoadError mendeteksi seluruh variasi error dynamic import lintas browser', () => {
  assert.equal(isChunkLoadError(new TypeError('Failed to fetch dynamically imported module: https://sa-panitia.maswahas.sch.id/build/assets/Certificates-BR7oSVQJ.js')), true);
  assert.equal(isChunkLoadError(new TypeError('Importing a module script failed.')), true);
  assert.equal(isChunkLoadError(new TypeError('error loading dynamically imported module')), true);
  assert.equal(isChunkLoadError(new Error('Unable to preload CSS for /build/assets/app.css')), true);
  assert.equal(isChunkLoadError(new Error('ChunkLoadError: Loading chunk 12 failed')), true);

  // Error aplikasi biasa TIDAK boleh dianggap chunk load error
  assert.equal(isChunkLoadError(new TypeError('Cannot read properties of undefined (reading "id")')), false);
  assert.equal(isChunkLoadError(new Error('Request failed with status code 500')), false);
  assert.equal(isChunkLoadError(null), false);
});

test('shouldAllowAutoReload mencegah infinite reload loop dalam jendela cooldown 15 detik', () => {
  const storage = createMemoryStorage();
  const t0 = 1_700_000_000_000;

  // Reload pertama diizinkan
  assert.equal(shouldAllowAutoReload(storage, '/admin/sertifikat', t0, 15000), true);

  // Reload kedua dalam 3 detik diblokir (anti-infinite-loop)
  assert.equal(shouldAllowAutoReload(storage, '/admin/sertifikat', t0 + 3000, 15000), false);
  assert.equal(shouldAllowAutoReload(storage, '/admin/tm', t0 + 14999, 15000), false);

  // Setelah cooldown 15 detik berakhir, pemulihan diizinkan kembali
  assert.equal(shouldAllowAutoReload(storage, '/admin/tm', t0 + 15000, 15000), true);
});
