import { ref, watch, onMounted, onBeforeUnmount, nextTick } from 'vue';
import { usePage } from '@inertiajs/vue3';

/**
 * Helper murni untuk menentukan apakah urlFilters membawa nilai eksplisit
 * yang berbeda dari defaults atau memang berasal dari query string URL.
 * Diekspor juga agar dapat diuji langsung secara unit test.
 */
export function resolveSessionRestore(defaults = {}, urlFilters = {}, saved = null, searchQueryString = '') {
  const result = { ...defaults };
  const params = new URLSearchParams(searchQueryString || '');
  const urlKeys = urlFilters && typeof urlFilters === 'object' ? Object.keys(urlFilters) : [];

  const isEmptyOrAll = (v) => v === undefined || v === null || v === '' || v === 'all';

  let hasExplicitUrlFilter = false;
  for (const k of urlKeys) {
    const v = urlFilters[k];
    const inQueryString = params.has(k);
    if (inQueryString && v !== undefined && v !== null && v !== '') {
      hasExplicitUrlFilter = true;
      break;
    }
    if (!isEmptyOrAll(v)) {
      const defVal = defaults[k];
      if (defVal === undefined || String(v) !== String(defVal)) {
        hasExplicitUrlFilter = true;
        break;
      }
    }
  }

  let restoredFromSession = false;

  if (saved && saved.state && !hasExplicitUrlFilter) {
    for (const k of Object.keys(defaults)) {
      if (saved.state[k] !== undefined && saved.state[k] !== null) {
        result[k] = saved.state[k];
      }
    }
    restoredFromSession = true;
  } else if (hasExplicitUrlFilter) {
    // Terapkan filter eksplisit dari URL untuk kunci yang dikelola urlFilters,
    // dan tetap pulihkan preferensi UI lain (mis. viewMode/activeTab) yang tidak ada di urlFilters.
    for (const k of Object.keys(defaults)) {
      if (Object.prototype.hasOwnProperty.call(urlFilters, k)) {
        const v = urlFilters[k];
        if (v !== undefined && v !== null && v !== '') {
          result[k] = v;
        }
      } else if (saved && saved.state && saved.state[k] !== undefined && saved.state[k] !== null) {
        result[k] = saved.state[k];
        restoredFromSession = true;
      }
    }
  }

  const lastViewedId = (saved && saved.lastViewedId !== undefined && saved.lastViewedId !== null)
    ? saved.lastViewedId
    : null;
  const restoredScrollY = (saved && typeof saved.scrollY === 'number' && saved.scrollY > 0)
    ? saved.scrollY
    : 0;

  return {
    state: result,
    restoredFromSession,
    hasExplicitUrlFilter,
    lastViewedId,
    restoredScrollY,
  };
}

/**
 * Composable Session Last View untuk Tabel, Filter, Dropdown, Tab, dan Paginasi.
 * Menyimpan state di sessionStorage yang terisolasi per akun (Admin maupun Pendaftar) dan key halaman.
 *
 * @param {string} pageKey Identifikasi unik halaman, misal 'pendaftar', 'participants', 'school-detail'
 * @param {object} options Konfigurasi opsional { scrollDebounceMs, restoreScroll }
 */
export function useTableSession(pageKey, options = {}) {
  let page = null;
  try {
    page = usePage();
  } catch (e) {
    page = null;
  }

  const scrollDebounceMs = options.scrollDebounceMs || 120;
  const restoreScroll = options.restoreScroll !== false;

  function getUserId() {
    const adminId = page?.props?.auth?.user?.id;
    if (adminId !== undefined && adminId !== null && adminId !== '') {
      return String(adminId);
    }
    const registrantId = page?.props?.auth?.registrant?.id;
    if (registrantId !== undefined && registrantId !== null && registrantId !== '') {
      return `reg_${registrantId}`;
    }
    return 'guest';
  }

  function getStorageKey() {
    return `semarak_admin_lv:${getUserId()}:${pageKey}`;
  }

  const lastViewedId = ref(null);
  const hasSavedSession = ref(false);
  const restoredScrollY = ref(0);
  let saveTimer = null;
  let pendingSave = false;
  let justReset = false;
  let suppressNextWatch = false;
  let latestPersistFn = null;

  function readSession() {
    if (typeof window === 'undefined' || !window.sessionStorage) return null;
    try {
      const raw = window.sessionStorage.getItem(getStorageKey());
      if (!raw) return null;
      const parsed = JSON.parse(raw);
      return (parsed && typeof parsed === 'object') ? parsed : null;
    } catch (e) {
      return null;
    }
  }

  function writeSession(payload) {
    if (typeof window === 'undefined' || !window.sessionStorage) return;
    try {
      const current = readSession() || {};
      const merged = {
        ...current,
        ...payload,
        updatedAt: Date.now(),
      };
      window.sessionStorage.setItem(getStorageKey(), JSON.stringify(merged));
    } catch (e) {
      // Ignore quota exceeded / private mode errors
    }
  }

  /**
   * Memulihkan state awal dari URL filters (jika ada parameter eksplisit di URL) atau dari sessionStorage.
   *
   * @param {object} defaults Nilai default state, misal { search: '', competition: 'all', page: 1, perPage: 25 }
   * @param {object} urlFilters Nilai filter dari props.filters backend
   * @returns {object} State gabungan yang sudah dipulihkan
   */
  function restoreState(defaults = {}, urlFilters = {}) {
    const saved = readSession();
    const searchStr = typeof window !== 'undefined' ? window.location.search : '';
    const resolved = resolveSessionRestore(defaults, urlFilters, saved, searchStr);

    hasSavedSession.value = resolved.restoredFromSession;
    lastViewedId.value = resolved.lastViewedId;
    restoredScrollY.value = resolved.restoredScrollY;

    return resolved.state;
  }

  /**
   * Mengikat ref Vue agar setiap perubahan otomatis disimpan ke sessionStorage,
   * sekaligus memulihkan scroll/baris terakhir dilihat saat mount & flush otomatis saat unmount.
   *
   * @param {object} refsMap Map { keyName: vueRef }
   */
  function bindWatchers(refsMap = {}) {
    const keys = Object.keys(refsMap);
    const refsList = keys.map((k) => refsMap[k]);

    const persistSnapshot = () => {
      pendingSave = false;
      const snapshot = {};
      for (const k of keys) {
        snapshot[k] = refsMap[k].value;
      }
      hasSavedSession.value = true;
      writeSession({ state: snapshot });
    };

    latestPersistFn = persistSnapshot;

    if (refsList.length > 0) {
      watch(refsList, () => {
        if (suppressNextWatch) return;
        justReset = false;
        pendingSave = true;
        clearTimeout(saveTimer);
        saveTimer = setTimeout(persistSnapshot, scrollDebounceMs);
      }, { deep: true });
    }

    // Pulihkan posisi scroll atau sorot baris terakhir dilihat saat komponen selesai dirender
    onMounted(() => {
      nextTick(() => {
        if (lastViewedId.value !== null && lastViewedId.value !== undefined) {
          const safeId = String(lastViewedId.value).replace(/["\\]/g, '\\$&');
          const el = document.querySelector(`[data-session-row-id="${safeId}"]`);
          if (el) {
            setTimeout(() => {
              el.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }, 80);
            return;
          }
        }
        if (restoreScroll && restoredScrollY.value > 0 && typeof window !== 'undefined') {
          setTimeout(() => {
            window.scrollTo({ top: restoredScrollY.value, behavior: 'auto' });
          }, 60);
        }
      });
    });

    // Pastikan perubahan yang masih di-debounce & posisi scroll tersimpan sebelum meninggalkan halaman
    onBeforeUnmount(() => {
      clearTimeout(saveTimer);
      if (justReset) return;
      if (pendingSave && typeof latestPersistFn === 'function') {
        latestPersistFn();
      }
      if (restoreScroll && typeof window !== 'undefined' && window.scrollY > 0) {
        saveScrollPosition();
      }
    });
  }

  /**
   * Tandai item/baris sebagai "Terakhir Dilihat" sebelum berpindah ke halaman detail atau membuka modal.
   */
  function markLastViewed(itemId) {
    justReset = false;
    lastViewedId.value = itemId;
    const scrollY = typeof window !== 'undefined' ? window.scrollY : 0;
    writeSession({
      lastViewedId: itemId,
      scrollY,
    });
  }

  /**
   * Simpan posisi scroll saat ini secara manual.
   */
  function saveScrollPosition() {
    if (justReset) return;
    const scrollY = typeof window !== 'undefined' ? window.scrollY : 0;
    writeSession({ scrollY });
  }

  /**
   * Simpan snapshot state secara sinkron tanpa menunggu debounce (berguna sebelum router.visit/get).
   */
  function saveNow(partialState = null) {
    justReset = false;
    clearTimeout(saveTimer);
    if (partialState && typeof partialState === 'object') {
      const current = readSession() || {};
      const nextState = { ...(current.state || {}), ...partialState };
      hasSavedSession.value = true;
      pendingSave = false;
      writeSession({ state: nextState });
    } else if (typeof latestPersistFn === 'function') {
      latestPersistFn();
    }
  }

  /**
   * Hapus seluruh session last view untuk halaman ini (dipanggil saat Reset Filter).
   */
  function resetSession() {
    justReset = true;
    suppressNextWatch = true;
    pendingSave = false;
    lastViewedId.value = null;
    hasSavedSession.value = false;
    restoredScrollY.value = 0;
    clearTimeout(saveTimer);
    if (typeof window !== 'undefined' && window.sessionStorage) {
      try {
        window.sessionStorage.removeItem(getStorageKey());
      } catch (e) {
        // Ignore
      }
    }
    nextTick(() => {
      suppressNextWatch = false;
    });
  }

  return {
    lastViewedId,
    hasSavedSession,
    restoreState,
    bindWatchers,
    markLastViewed,
    saveScrollPosition,
    saveNow,
    resetSession,
  };
}
