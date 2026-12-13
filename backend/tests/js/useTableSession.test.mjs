import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';

// Ekstrak fungsi murni resolveSessionRestore dari useTableSession.js untuk diuji tanpa runtime Vue/Inertia
const composableSrc = readFileSync(
  resolve(process.cwd(), 'backend/resources/js/Composables/useTableSession.js'),
  'utf8'
);

const fnStart = composableSrc.indexOf('export function resolveSessionRestore');
const fnEnd = composableSrc.indexOf('/**\n * Composable Session Last View');
assert.ok(fnStart !== -1 && fnEnd !== -1, 'resolveSessionRestore harus diekspor dari useTableSession.js');

const pureFnCode = composableSrc
  .slice(fnStart, fnEnd)
  .replace('export function resolveSessionRestore', 'function resolveSessionRestore');

const resolveSessionRestore = new Function(`${pureFnCode}; return resolveSessionRestore;`)();

test('memulihkan session saat backend mengirim props.filters default (per_page: 15, page: 1) tanpa query URL', () => {
  const defaults = {
    search: '',
    role: 'all',
    status: 'all',
    per_page: 15,
    page: 1,
  };
  const backendDefaultFilters = {
    search: '',
    role: 'all',
    status: 'all',
    per_page: 15,
    page: 1,
  };
  const saved = {
    state: {
      search: 'MTs Negeri',
      role: 'Koordinator',
      status: 'active',
      per_page: 50,
      page: 3,
    },
    lastViewedId: 42,
    scrollY: 640,
  };

  const out = resolveSessionRestore(defaults, backendDefaultFilters, saved, '');

  assert.equal(out.hasExplicitUrlFilter, false);
  assert.equal(out.restoredFromSession, true);
  assert.deepEqual(out.state, saved.state);
  assert.equal(out.lastViewedId, 42);
  assert.equal(out.restoredScrollY, 640);
});

test('memprioritaskan filter eksplisit dari URL tanpa mencampur filter session lama yang ada di urlFilters', () => {
  const defaults = {
    search: '',
    jenjang: '',
    status: '',
    kecamatan: '',
    page: 1,
  };
  const urlFilters = {
    search: null,
    jenjang: 'SMP',
    status: null,
    kecamatan: null,
    page: 1,
  };
  const saved = {
    state: {
      search: 'Balung',
      jenjang: 'MTs',
      status: 'Swasta',
      kecamatan: 'Wuluhan',
      page: 4,
    },
    lastViewedId: 7,
    scrollY: 300,
  };

  const out = resolveSessionRestore(defaults, urlFilters, saved, '?jenjang=SMP');

  assert.equal(out.hasExplicitUrlFilter, true);
  assert.equal(out.state.jenjang, 'SMP');
  assert.equal(out.state.search, '');
  assert.equal(out.state.status, '');
  assert.equal(out.state.kecamatan, '');
  assert.equal(out.state.page, 1);
  assert.equal(out.lastViewedId, 7);
});

test('hybrid restore: URL menentukan ?comp=futsal sambil tetap memulihkan preferensi UI (viewMode/tab) dari session', () => {
  const defaults = {
    comp: 'albanjari',
    viewMode: 'split',
    previewDevice: 'desktop',
    activeSectionTab: 'section_1',
  };
  const explicitUrlFilters = {
    comp: 'futsal',
  };
  const saved = {
    state: {
      comp: 'olimpiade-ipa',
      viewMode: 'preview',
      previewDevice: 'mobile',
      activeSectionTab: 'section_3',
    },
    lastViewedId: null,
    scrollY: 180,
  };

  const out = resolveSessionRestore(defaults, explicitUrlFilters, saved, '?comp=futsal');

  assert.equal(out.hasExplicitUrlFilter, true);
  assert.equal(out.restoredFromSession, true);
  assert.equal(out.state.comp, 'futsal');
  assert.equal(out.state.viewMode, 'preview');
  assert.equal(out.state.previewDevice, 'mobile');
  assert.equal(out.state.activeSectionTab, 'section_3');
});

test('mengembalikan defaults bersih bila belum ada session tersimpan maupun filter URL', () => {
  const defaults = { activeTab: 'list', search: '', perPage: 25 };
  const out = resolveSessionRestore(defaults, {}, null, '');

  assert.equal(out.hasExplicitUrlFilter, false);
  assert.equal(out.restoredFromSession, false);
  assert.deepEqual(out.state, defaults);
  assert.equal(out.lastViewedId, null);
  assert.equal(out.restoredScrollY, 0);
});

test('parameter URL yang eksplisit hadir di query string walau sama dengan default tetap dihormati', () => {
  const defaults = { tab: 'logs', perPage: 20, page: 1 };
  const urlFilters = { tab: 'logs', perPage: 20, page: 1 };
  const saved = {
    state: { tab: 'server', perPage: 50, page: 4 },
  };

  const out = resolveSessionRestore(defaults, urlFilters, saved, '?tab=logs');

  assert.equal(out.hasExplicitUrlFilter, true);
  assert.equal(out.state.tab, 'logs');
  assert.equal(out.state.perPage, 20);
  assert.equal(out.state.page, 1);
});
