import { ref, watch, onMounted, nextTick } from 'vue';
import { usePage } from '@inertiajs/vue3';

/**
 * Composable Session Last View untuk Tabel, Filter, Dropdown, dan Paginasi Admin Panel.
 * Menyimpan state di sessionStorage yang di-scope berdasarkan user ID dan key halaman.
 *
 * @param {string} pageKey Identifikasi unik halaman, misal 'pendaftar', 'participants', 'school-detail'
 * @param {object} options Konfigurasi opsional { scrollDebounceMs }
 */
export function useTableSession(pageKey, options = {}) {
  const page = usePage();
  const scrollDebounceMs = options.scrollDebounceMs || 120;

  function getUserId() {
    return page?.props?.auth?.user?.id || 'guest';
  }

  function getStorageKey() {
    return `semarak_admin_lv:${getUserId()}:${pageKey}`;
  }

  const lastViewedId = ref(null);
  const hasSavedSession = ref(false);
  const restoredScrollY = ref(0);
  let saveTimer = null;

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
    const result = { ...defaults };

    // Cek apakah URL secara eksplisit membawa filter non-kosong
    const hasExplicitUrlFilter = urlFilters && Object.values(urlFilters).some(
      (v) => v !== undefined && v !== null && v !== '' && v !== 'all'
    );

    if (saved && saved.state && !hasExplicitUrlFilter) {
      for (const [k, defVal] of Object.entries(defaults)) {
        if (saved.state[k] !== undefined && saved.state[k] !== null) {
          result[k] = saved.state[k];
        }
      }
      hasSavedSession.value = true;
    } else if (hasExplicitUrlFilter) {
      for (const [k, defVal] of Object.entries(defaults)) {
        if (urlFilters[k] !== undefined && urlFilters[k] !== null && urlFilters[k] !== '') {
          result[k] = urlFilters[k];
        }
      }
      if (saved && saved.lastViewedId !== undefined) {
        lastViewedId.value = saved.lastViewedId;
      }
    }

    if (saved) {
      if (saved.lastViewedId !== undefined && saved.lastViewedId !== null) {
        lastViewedId.value = saved.lastViewedId;
      }
      if (typeof saved.scrollY === 'number' && saved.scrollY > 0) {
        restoredScrollY.value = saved.scrollY;
      }
    }

    return result;
  }

  /**
   * Mengikat ref Vue agar setiap perubahan otomatis disimpan ke sessionStorage.
   *
   * @param {object} refsMap Map { keyName: vueRef }
   */
  function bindWatchers(refsMap) {
    const keys = Object.keys(refsMap);
    const refsList = keys.map((k) => refsMap[k]);

    const persistSnapshot = () => {
      const snapshot = {};
      for (const k of keys) {
        snapshot[k] = refsMap[k].value;
      }
      hasSavedSession.value = true;
      writeSession({ state: snapshot });
    };

    watch(refsList, () => {
      clearTimeout(saveTimer);
      saveTimer = setTimeout(persistSnapshot, scrollDebounceMs);
    }, { deep: true });

    // Pulihkan posisi scroll atau sorot baris terakhir dilihat saat komponen selesai dirender
    onMounted(() => {
      nextTick(() => {
        if (lastViewedId.value !== null && lastViewedId.value !== undefined) {
          const el = document.querySelector(`[data-session-row-id="${lastViewedId.value}"]`);
          if (el) {
            setTimeout(() => {
              el.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }, 80);
            return;
          }
        }
        if (restoredScrollY.value > 0 && typeof window !== 'undefined') {
          setTimeout(() => {
            window.scrollTo({ top: restoredScrollY.value, behavior: 'auto' });
          }, 60);
        }
      });
    });
  }

  /**
   * Tandai item/baris sebagai "Terakhir Dilihat" sebelum berpindah ke halaman detail atau membuka modal.
   */
  function markLastViewed(itemId) {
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
    const scrollY = typeof window !== 'undefined' ? window.scrollY : 0;
    writeSession({ scrollY });
  }

  /**
   * Hapus seluruh session last view untuk halaman ini (dipanggil saat Reset Filter).
   */
  function resetSession() {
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
  }

  return {
    lastViewedId,
    hasSavedSession,
    restoreState,
    bindWatchers,
    markLastViewed,
    saveScrollPosition,
    resetSession,
  };
}
