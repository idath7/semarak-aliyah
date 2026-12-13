<script setup>
import { ref, computed, onMounted, onUnmounted, watch, nextTick } from 'vue';
import { Link, usePage, router } from '@inertiajs/vue3';
import { useToast } from '@/Composables/useToast';
import { usePermission } from '@/Composables/usePermission';
import { useTheme } from '@/Composables/useTheme';
import VelzonConfirmModal from '@/Components/VelzonConfirmModal.vue';
import AvatarCropperModal from '@/Components/AvatarCropperModal.vue';
import ResponsiveTooltip from '@/Components/ResponsiveTooltip.vue';

const page = usePage();
const { can, canAny, isSuperAdmin } = usePermission();
const authUser = computed(() => page.props.auth?.user || { name: 'Panitia Semarak', email: 'admin@maswahas.sch.id' });
const flashSuccess = computed(() => page.props.flash?.success);
const flashError = computed(() => page.props.flash?.error);
const currentUrl = computed(() => page.url || window.location.pathname);
const school = computed(() => page.props.schoolProfile || {});
const eventInfo = computed(() => {
  const edition = school.value.event_edition || 'XIV';
  const year = school.value.event_year || '2026';
  const name = school.value.event_name || `SEMARAK ALIYAH ${edition} ${year}`;
  return {
    edition,
    year,
    full: name,
    badge: `Edisi ${edition} • ${year}`
  };
});

// Quick Edition Master Modal State
const isEditionModalOpen = ref(false);
const isSubmittingEdition = ref(false);
const editionForm = ref({
  event_edition: 'XIV',
  event_year: '2026',
  event_name: 'SEMARAK ALIYAH XIV 2026',
});

const quickEditions = ['XI', 'XII', 'XIII', 'XIV', 'XV', 'XVI', 'XVII', 'XVIII', 'XIX', 'XX'];
const quickYears = ['2025', '2026', '2027', '2028', '2029', '2030'];

watch(eventInfo, (val) => {
  editionForm.value.event_edition = val.edition;
  editionForm.value.event_year = val.year;
  editionForm.value.event_name = val.full;
}, { immediate: true });

function openEditionModal() {
  editionForm.value.event_edition = eventInfo.value.edition;
  editionForm.value.event_year = eventInfo.value.year;
  editionForm.value.event_name = eventInfo.value.full;
  isEditionModalOpen.value = true;
}

function closeEditionModal() {
  isEditionModalOpen.value = false;
}

function setQuickEdition(ed) {
  editionForm.value.event_edition = ed;
  syncEventName();
}

function setQuickYear(yr) {
  editionForm.value.event_year = yr;
  syncEventName();
}

function syncEventName() {
  const ed = (editionForm.value.event_edition || '').trim().toUpperCase();
  const yr = (editionForm.value.event_year || '').trim();
  editionForm.value.event_name = `SEMARAK ALIYAH ${ed} ${yr}`.trim();
}

function submitQuickEdition() {
  isSubmittingEdition.value = true;
  router.post('/admin/pengaturan/update-edisi', editionForm.value, {
    preserveScroll: true,
    onSuccess: () => {
      closeEditionModal();
      success(`Master Event Edisi ${editionForm.value.event_edition} (${editionForm.value.event_year}) berhasil diterapkan!`, 'Edisi Berubah');
    },
    onError: () => {
      error('Gagal memperbarui master edisi event.');
    },
    onFinish: () => {
      isSubmittingEdition.value = false;
    }
  });
}

const { toasts, removeToast, success, error } = useToast();

watch(() => page.props.flash?.success, (val) => {
  if (val) {
    success(val, 'Berhasil');
  }
}, { immediate: true });

watch(() => page.props.flash?.error, (val) => {
  if (val) {
    error(val, 'Pemberitahuan');
  }
}, { immediate: true });

const initialSidebarCollapsed = typeof localStorage !== 'undefined' && localStorage.getItem('velzon_sidebar_collapsed') === '1';
const isSidebarCollapsed = ref(initialSidebarCollapsed);
const isMobileSidebarOpen = ref(false);
const { isDark: isDarkTheme, toggleTheme, initTheme } = useTheme();
const isUserDropdownOpen = ref(false);
const isAppsDropdownOpen = ref(false);
const isMobileSearchOpen = ref(false);
const isSettingsMenuOpen = ref(true);
const sidebarScrollRef = ref(null);

function handleSidebarScroll() {
  if (sidebarScrollRef.value) {
    sessionStorage.setItem('velzon_sidebar_scroll_top', String(sidebarScrollRef.value.scrollTop));
  }
}

function restoreSidebarPosition() {
  nextTick(() => {
    const scrollEl = sidebarScrollRef.value;
    if (!scrollEl) return;

    // 1. Pulihkan posisi scroll terakhir dari sessionStorage secara instan
    const savedScroll = sessionStorage.getItem('velzon_sidebar_scroll_top');
    if (savedScroll !== null) {
      scrollEl.scrollTop = parseInt(savedScroll, 10);
    }

    // 2. Pastikan menu aktif berada dalam viewport tanpa jeda setTimeout yang memicu loncatan visual
    const activeEl = scrollEl.querySelector('.navbar-nav .nav-link.active') ||
                     scrollEl.querySelector('.navbar-nav .active');
    if (activeEl) {
      const containerRect = scrollEl.getBoundingClientRect();
      const elRect = activeEl.getBoundingClientRect();

      const isOutOfView = (elRect.top < containerRect.top) || (elRect.bottom > containerRect.bottom);
      if (isOutOfView) {
        activeEl.scrollIntoView({ block: 'nearest', behavior: 'instant' });
        sessionStorage.setItem('velzon_sidebar_scroll_top', String(scrollEl.scrollTop));
      }
    }
  });
}

watch(() => currentUrl.value, (url) => {
  if (url && url.startsWith('/admin/pengaturan')) {
    isSettingsMenuOpen.value = true;
  }
  restoreSidebarPosition();
}, { immediate: true });

function toggleSidebar() {
  if (window.innerWidth < 992) {
    isMobileSidebarOpen.value = !isMobileSidebarOpen.value;
  } else {
    isSidebarCollapsed.value = !isSidebarCollapsed.value;
    try {
      localStorage.setItem('velzon_sidebar_collapsed', isSidebarCollapsed.value ? '1' : '0');
      document.documentElement.setAttribute('data-sidebar-size', isSidebarCollapsed.value ? 'sm' : 'lg');
    } catch (e) {}
  }
}

function toggleFullscreen() {
  if (!document.fullscreenElement) {
    document.documentElement.requestFullscreen().catch(() => {});
  } else {
    document.exitFullscreen().catch(() => {});
  }
}

function logout() {
  router.post('/logout', {}, {
    onFinish: () => {
      window.location.href = '/login';
    },
    onError: () => {
      window.location.href = '/login';
    }
  });
}

// Avatar Cropper Modal State
const isAvatarCropperOpen = ref(false);
const isSavingAvatar = ref(false);

function openMyAvatarCropper() {
  isUserDropdownOpen.value = false;
  isAvatarCropperOpen.value = true;
}

function handleSaveMyAvatar(payload) {
  isSavingAvatar.value = true;
  router.post('/admin/profile/avatar', {
    avatar_data: payload.dataUrl,
  }, {
    preserveScroll: true,
    onSuccess: () => {
      isSavingAvatar.value = false;
      isAvatarCropperOpen.value = false;
      success('Foto profil Anda berhasil disesuaikan dan disimpan!', 'Berhasil');
    },
    onError: (errs) => {
      isSavingAvatar.value = false;
      error(Object.values(errs)[0] || 'Gagal menyimpan foto profil.');
    }
  });
}

function handleDeleteMyAvatar() {
  isSavingAvatar.value = true;
  router.delete('/admin/profile/avatar', {
    preserveScroll: true,
    onSuccess: () => {
      isSavingAvatar.value = false;
      isAvatarCropperOpen.value = false;
      success('Foto profil berhasil dihapus.', 'Berhasil');
    },
    onError: (errs) => {
      isSavingAvatar.value = false;
      error(Object.values(errs)[0] || 'Gagal menghapus foto profil.');
    }
  });
}

function handleDocumentClick(e) {
  if (!e.target.closest('#user-dropdown-wrapper')) {
    isUserDropdownOpen.value = false;
  }
  if (!e.target.closest('#apps-dropdown-wrapper')) {
    isAppsDropdownOpen.value = false;
  }
  if (!e.target.closest('#mobile-search-wrapper') && !e.target.closest('#mobile-search-toggle-btn')) {
    isMobileSearchOpen.value = false;
  }
}

onMounted(() => {
  document.addEventListener('click', handleDocumentClick);
  initTheme();

  if (sidebarScrollRef.value) {
    sidebarScrollRef.value.addEventListener('scroll', handleSidebarScroll, { passive: true });
  }
  restoreSidebarPosition();
});

onUnmounted(() => {
  document.removeEventListener('click', handleDocumentClick);
  if (sidebarScrollRef.value) {
    sidebarScrollRef.value.removeEventListener('scroll', handleSidebarScroll);
  }
});
</script>

<template>
  <div 
    id="layout-wrapper" 
    :class="{ 'sidebar-enable': isMobileSidebarOpen, 'vertical-collpsed': isSidebarCollapsed, 'dark': isDarkTheme }"
    class="min-h-screen flex flex-col font-sans"
    :style="{ backgroundColor: isDarkTheme ? '#0b0f19' : '#f3f3f9', color: isDarkTheme ? '#f1f5f9' : '#495057' }"
  >
    <!-- ============================================================== -->
    <!-- TOPBAR HEADER (Velzon Official Header)                         -->
    <!-- ============================================================== -->
    <header 
      id="page-topbar" 
      class="d-print-none"
      :style="{ 
        backgroundColor: isDarkTheme ? '#111827' : '#ffffff', 
        borderBottom: isDarkTheme ? '1px solid rgba(255,255,255,0.1)' : '1px solid #e9ebec',
        color: isDarkTheme ? '#f8fafc' : '#495057',
        left: isSidebarCollapsed ? '70px' : '' 
      }"
    >
      <div class="navbar-header">
        <div class="d-flex align-items-center gap-2 gap-sm-2.5 gap-lg-3 min-w-0 flex-shrink-1">
          <!-- Hamburger Sidebar Toggle Button -->
          <button 
            type="button" 
            class="btn btn-topbar flex-shrink-0" 
            @click="toggleSidebar"
            aria-label="Toggle Navigation"
          >
            <i class="ri-menu-2-line fs-20"></i>
          </button>

          <!-- Topbar Search Bar with Shortcut (Visible on md and up) -->
          <form class="app-search d-none d-md-block flex-shrink-1" @submit.prevent>
            <div class="position-relative">
              <input 
                type="text" 
                class="form-control" 
                placeholder="Cari nama, sekolah, ID..." 
                autocomplete="off"
              />
              <span class="ri-search-line search-widget-icon"></span>
              <span class="search-shortcut">/</span>
            </div>
          </form>

          <!-- Master Edition Badge Button (Responsive) -->
          <div class="d-none d-lg-block flex-shrink-0">
            <button 
              type="button" 
              class="edition-badge-btn"
              @click="openEditionModal"
              title="Kunci Utama: Klik untuk kelola Master Edisi & Tahun Event"
            >
              <i class="ri-flashlight-line align-middle me-1.5 text-warning edition-badge-icon"></i>
              <span class="edition-badge-text">
                <span class="d-none d-xl-inline">Edisi </span>{{ eventInfo.edition }} <span class="edition-year-sep">•</span> {{ eventInfo.year }}
              </span>
              <i class="ri-equalizer-line ms-1.5 opacity-70 edition-badge-tune"></i>
            </button>
          </div>
        </div>

        <div class="d-flex align-items-center gap-1 gap-sm-1.5 gap-md-2 flex-shrink-0 ms-auto">
          <!-- Mobile Search Toggle Button (Visible on < md) -->
          <button 
            type="button" 
            id="mobile-search-toggle-btn"
            class="btn btn-topbar d-md-none" 
            @click="isMobileSearchOpen = !isMobileSearchOpen"
            title="Cari Data"
          >
            <i class="ri-search-line fs-18"></i>
          </button>

          <!-- Mobile Edition Button (Visible on < lg) -->
          <button 
            type="button" 
            class="btn btn-topbar d-lg-none" 
            @click="openEditionModal"
            title="Kelola Master Edisi & Tahun Event"
          >
            <i class="ri-flashlight-line text-warning fs-18"></i>
          </button>

          <!-- External Public Web Link (Adaptive pill: icon on mobile/tablet, text on >= md) -->
          <a 
            :href="page.props.portal?.publicUrl || '/'" 
            target="_blank" 
            class="btn btn-sm btn-outline-primary d-inline-flex align-items-center gap-1.5 rounded-pill px-2.5 px-md-3 topbar-action-btn"
            title="Kunjungi Web Publik"
          >
            <i class="ri-external-link-line fs-14"></i>
            <span class="d-none d-md-inline text-nowrap">Web Publik</span>
          </a>

          <!-- Apps Dropdown -->
          <div class="position-relative" id="apps-dropdown-wrapper">
            <button 
              type="button" 
              class="btn btn-topbar" 
              @click="isAppsDropdownOpen = !isAppsDropdownOpen"
              title="Aplikasi & Pintasan"
            >
              <i class="bx bx-category-alt fs-20 fs-md-22"></i>
            </button>
            <div 
              v-if="isAppsDropdownOpen" 
              class="dropdown-menu dropdown-menu-lg dropdown-menu-end p-0 show position-absolute end-0 mt-2 shadow-lg topbar-dropdown-menu"
              style="width: 300px; max-width: calc(100vw - 24px); z-index: 1050;"
            >
              <div class="p-3 border-bottom border-light">
                <h6 class="m-0 fw-semibold fs-14">Aplikasi & Pintasan</h6>
              </div>
              <div class="p-2">
                <div class="row g-0">
                  <div class="col-4">
                    <Link class="dropdown-item text-center py-3 rounded" href="/" target="_blank">
                      <i class="ri-earth-line fs-24 text-primary d-block mb-1"></i>
                      <span class="fs-12 text-muted">Landing Page</span>
                    </Link>
                  </div>
                  <div class="col-4">
                    <Link class="dropdown-item text-center py-3 rounded" href="/layanan-registrasi" target="_blank">
                      <i class="ri-user-add-line fs-24 text-success d-block mb-1"></i>
                      <span class="fs-12 text-muted">Form Registrasi</span>
                    </Link>
                  </div>
                  <div class="col-4">
                    <a class="dropdown-item text-center py-3 rounded" :href="$page.props.generalJuknis?.url || '/assets/doc/JUKNIS-SEMARAK-2026.pdf'" target="_blank">
                      <i class="ri-file-pdf-line fs-24 text-danger d-block mb-1"></i>
                      <span class="fs-12 text-muted">Juknis PDF</span>
                    </a>
                  </div>
                </div>
              </div>
            </div>
          </div>

          <!-- Fullscreen Toggle (Hidden on screens < xl to give room) -->
          <button 
            type="button" 
            class="btn btn-topbar d-none d-xl-inline-flex" 
            @click="toggleFullscreen" 
            title="Layar Penuh"
          >
            <i class="bx bx-fullscreen fs-20 fs-md-22"></i>
          </button>

          <!-- Theme Toggle (Dark / Light) -->
          <button 
            type="button" 
            id="theme-toggle-btn"
            class="btn btn-topbar" 
            @click="toggleTheme" 
            title="Ganti Tema"
          >
            <i :class="isDarkTheme ? 'bx bx-sun fs-20 fs-md-22 text-warning' : 'bx bx-moon fs-20 fs-md-22'"></i>
          </button>

          <!-- Export Excel Shortcut (Adaptive pill: icon only on sm/md/lg, text on xl+) -->
          <a 
            href="/admin/export" 
            class="btn btn-sm btn-success d-none d-sm-inline-flex align-items-center gap-1.5 rounded-pill px-2.5 px-xl-3 shadow-xs topbar-action-btn"
            title="Export Data Pendaftar (Excel)"
          >
            <i class="ri-file-excel-2-line fs-14"></i>
            <span class="d-none d-xl-inline text-nowrap">Export Data</span>
          </a>

          <!-- User Profile Dropdown -->
          <div class="position-relative ms-0.5 ms-md-1" id="user-dropdown-wrapper">
            <button 
              class="btn btn-sm p-0 d-flex align-items-center gap-2 border-0 bg-transparent" 
              type="button" 
              @click="isUserDropdownOpen = !isUserDropdownOpen"
              title="Profil Pengguna"
            >
              <img 
                v-if="authUser.avatar"
                :src="authUser.avatar" 
                :alt="authUser.name" 
                class="rounded-circle topbar-user-avatar object-fit-cover shadow-xs border" 
                style="width: 34px; height: 34px;"
              />
              <div 
                v-else 
                class="rounded-circle topbar-user-avatar d-flex align-items-center justify-content-center text-white fw-bold fs-12 bg-primary shadow-xs flex-shrink-0"
                style="width: 34px; height: 34px;"
              >
                {{ authUser.name ? authUser.name.charAt(0).toUpperCase() : 'A' }}
              </div>
              <div class="d-none d-xl-block text-start user-info-wrapper">
                <span class="d-block fw-semibold topbar-user-name fs-13 text-truncate" style="max-width: 140px;">{{ authUser.name }}</span>
                <span class="d-block topbar-user-role fs-11 text-truncate" style="max-width: 140px;">{{ authUser.role_label || 'Panitia' }}</span>
              </div>
            </button>

            <div 
              v-if="isUserDropdownOpen" 
              class="dropdown-menu dropdown-menu-end shadow-lg show position-absolute end-0 mt-2 topbar-dropdown-menu"
              style="min-width: 230px; max-width: calc(100vw - 24px); z-index: 1050;"
            >
              <div class="px-3 py-2.5 border-bottom d-flex align-items-center gap-2.5">
                <div class="position-relative flex-shrink-0">
                  <img 
                    v-if="authUser.avatar" 
                    :src="authUser.avatar" 
                    :alt="authUser.name" 
                    class="rounded-circle object-fit-cover border shadow-xs" 
                    style="width: 40px; height: 40px;"
                  />
                  <div 
                    v-else 
                    class="rounded-circle d-flex align-items-center justify-content-center text-white fw-bold fs-13 bg-primary shadow-xs"
                    style="width: 40px; height: 40px;"
                  >
                    {{ authUser.name ? authUser.name.charAt(0).toUpperCase() : 'A' }}
                  </div>
                </div>
                <div class="min-w-0 flex-grow-1">
                  <h6 class="mb-0 fs-13 fw-semibold text-truncate">{{ authUser.name }}</h6>
                  <small class="text-muted text-truncate d-block">{{ authUser.email }}</small>
                </div>
              </div>

              <!-- Menu Ubah Foto Profil Mandiri -->
              <button 
                type="button" 
                class="dropdown-item py-2 d-flex align-items-center gap-2 text-primary fw-medium"
                @click="openMyAvatarCropper"
              >
                <i class="ri-camera-lens-line fs-16"></i>
                <span>Ubah & Sesuaikan Foto</span>
              </button>

              <Link class="dropdown-item py-2 d-flex align-items-center gap-2" href="/admin">
                <i class="ri-dashboard-line text-muted fs-16"></i>
                <span>Dashboard</span>
              </Link>
              <a class="dropdown-item py-2 d-flex align-items-center gap-2" href="/admin/export">
                <i class="ri-download-cloud-line text-muted fs-16"></i>
                <span>Download Data</span>
              </a>
              <div class="dropdown-divider"></div>
              <button 
                type="button" 
                @click="logout" 
                class="dropdown-item py-2 text-danger border-0 bg-transparent w-100 text-start d-flex align-items-center gap-2"
              >
                <i class="ri-logout-box-line text-danger fs-16"></i>
                <span>Keluar (Logout)</span>
              </button>
            </div>
          </div>
        </div>

        <!-- Mobile Expandable Search Bar -->
        <div 
          v-if="isMobileSearchOpen" 
          id="mobile-search-wrapper"
          class="mobile-search-bar position-absolute top-100 start-0 w-100 px-3 py-2 shadow-sm d-md-none border-bottom animate__animated animate__fadeInDown animate__faster"
          :style="{
            backgroundColor: isDarkTheme ? '#1f2937' : '#ffffff',
            borderColor: isDarkTheme ? '#374151' : '#e5e7eb'
          }"
        >
          <div class="position-relative">
            <input 
              type="text" 
              class="form-control form-control-sm rounded-pill ps-4 pe-5" 
              placeholder="Cari nama, sekolah, ID..." 
              autocomplete="off"
              autofocus
            />
            <span class="ri-search-line search-widget-icon" style="left: 12px; font-size: 14px;"></span>
            <button 
              type="button" 
              class="btn btn-sm position-absolute end-0 top-50 translate-middle-y me-1 p-1 text-muted"
              @click="isMobileSearchOpen = false"
            >
              <i class="ri-close-line fs-16"></i>
            </button>
          </div>
        </div>
      </div>
    </header>

    <!-- ============================================================== -->
    <!-- SIDEBAR (Velzon Dark Sidebar)                                  -->
    <!-- ============================================================== -->
    <aside 
      class="app-menu navbar-menu d-print-none" 
      id="app-sidebar"
      :class="{ 'show': isMobileSidebarOpen }"
      :style="{ 
        backgroundColor: '#111827', 
        borderRight: '1px solid rgba(255, 255, 255, 0.1)',
        width: isSidebarCollapsed ? '70px' : '' 
      }"
    >
      <!-- Brand Logo Box -->
      <div 
        class="navbar-brand-box"
        :style="{ 
          backgroundColor: '#0f172a', 
          borderBottom: '1px solid rgba(255, 255, 255, 0.08)' 
        }"
      >
        <Link href="/admin" class="d-flex align-items-center justify-content-center gap-2 text-decoration-none">
          <img src="/assets/img/logo.png" alt="Logo" style="height: 36px; max-height: 36px; width: auto; max-width: 36px; object-fit: contain;" />
          <div v-show="!isSidebarCollapsed" class="d-flex flex-column text-start">
            <span class="fs-16 fw-bold text-white lh-1" style="letter-spacing: 1.5px; font-family: 'Poppins', sans-serif;">SEMARAK</span>
            <span class="text-warning fw-bold fs-10" style="letter-spacing: 2px;">ALIYAH {{ eventInfo.edition }}</span>
          </div>
        </Link>
      </div>

      <!-- Scrollable Menu -->
      <div class="sidebar-menu-wrapper" id="scrollbar" ref="sidebarScrollRef">
        <ul class="navbar-nav" id="navbar-nav" @click="handleSidebarScroll">
          <!-- 1. Menu Utama -->
          <li class="menu-title"><span>Menu Utama</span></li>

          <li class="nav-item" v-if="can('dashboard.view')">
            <Link 
              href="/admin" 
              class="nav-link menu-link"
              :class="{ 'active': currentUrl === '/admin' }"
            >
              <i class="ri-dashboard-2-line"></i>
              <span v-show="!isSidebarCollapsed">Dashboard</span>
            </Link>
          </li>

          <li class="nav-item" v-if="can('users.view')">
            <Link 
              href="/admin/pengguna" 
              class="nav-link menu-link"
              :class="{ 'active': currentUrl === '/admin/pengguna' }"
            >
              <i class="ri-user-settings-line text-primary"></i>
              <span v-show="!isSidebarCollapsed">Pengguna &amp; Panitia</span>
            </Link>
          </li>

          <li class="nav-item" v-if="can('roles.manage')">
            <Link 
              href="/admin/pengguna/hak-akses" 
              class="nav-link menu-link"
              :class="{ 'active': currentUrl.startsWith('/admin/pengguna/hak-akses') || currentUrl === '/admin/hak-akses' }"
            >
              <i class="ri-shield-keyhole-line text-warning"></i>
              <span v-show="!isSidebarCollapsed">Hak Akses &amp; Peran</span>
            </Link>
          </li>

          <!-- 2. Administrasi Pendaftaran -->
          <li class="menu-title" v-if="can('registrants.view') || can('schools.view') || can('competitions.manage') || can('finance.view')"><span>Administrasi Pendaftaran</span></li>

          <li class="nav-item" v-if="can('registrants.view')">
            <Link 
              href="/admin/pendaftar" 
              class="nav-link menu-link"
              :class="{ 'active': currentUrl.startsWith('/admin/pendaftar') }"
            >
              <i class="ri-team-line"></i>
              <span v-show="!isSidebarCollapsed">Data Pendaftar Masuk</span>
            </Link>
          </li>

          <li class="nav-item" v-if="can('registrants.view')">
            <Link 
              href="/admin/peserta" 
              class="nav-link menu-link"
              :class="{ 'active': currentUrl.startsWith('/admin/peserta') }"
            >
              <i class="ri-user-star-line text-warning"></i>
              <span v-show="!isSidebarCollapsed">Rincian Peserta (Siswa)</span>
            </Link>
          </li>

          <li class="nav-item" v-if="can('schools.view')">
            <Link 
              href="/admin/sekolah-terdaftar" 
              class="nav-link menu-link"
              :class="{ 'active': currentUrl.startsWith('/admin/sekolah-terdaftar') }"
            >
              <i class="ri-community-line text-info"></i>
              <span v-show="!isSidebarCollapsed">Sekolah Terdaftar</span>
            </Link>
          </li>

          <li class="nav-item" v-if="can('registrants.view')">
            <Link 
              href="/admin/akun-pendaftar" 
              class="nav-link menu-link"
              :class="{ 'active': currentUrl.startsWith('/admin/akun-pendaftar') }"
            >
              <i class="ri-account-circle-line text-warning"></i>
              <span v-show="!isSidebarCollapsed">Akun Pendaftar</span>
            </Link>
          </li>

          <li class="nav-item" v-if="can('registrants.view') || can('schools.view')">
            <Link 
              href="/admin/sertifikat" 
              class="nav-link menu-link"
              :class="{ 'active': currentUrl.startsWith('/admin/sertifikat') }"
            >
              <i class="ri-award-line text-warning"></i>
              <span v-show="!isSidebarCollapsed">E-Sertifikat &amp; Piagam</span>
            </Link>
          </li>

          <li class="nav-item" v-if="can('competitions.view') || can('competitions.manage')">
            <Link 
              href="/admin/lomba" 
              class="nav-link menu-link"
              :class="{ 'active': currentUrl.startsWith('/admin/lomba') }"
            >
              <i class="ri-medal-line"></i>
              <span v-show="!isSidebarCollapsed">Manajemen Lomba</span>
            </Link>
          </li>

          <li class="nav-item" v-if="can('tm.view') || can('tm.manage')">
            <Link 
              href="/admin/tm" 
              class="nav-link menu-link"
              :class="{ 'active': currentUrl.startsWith('/admin/tm') }"
            >
              <i class="ri-calendar-todo-line text-info"></i>
              <span v-show="!isSidebarCollapsed">Manajemen TM</span>
            </Link>
          </li>

          <li class="nav-item" v-if="can('form_builder.view') || can('form_builder.manage')">
            <Link 
              href="/admin/form-builder" 
              class="nav-link menu-link"
              :class="{ 'active': currentUrl.startsWith('/admin/form-builder') }"
            >
              <i class="ri-survey-line text-warning"></i>
              <span v-show="!isSidebarCollapsed">Kelola Formulir</span>
            </Link>
          </li>

          <li class="nav-item" v-if="can('finance.view')">
            <Link 
              href="/admin/biaya" 
              class="nav-link menu-link"
              :class="{ 'active': currentUrl.startsWith('/admin/biaya') }"
            >
              <i class="ri-money-dollar-circle-line text-success"></i>
              <span v-show="!isSidebarCollapsed">Biaya & Paket Registrasi</span>
            </Link>
          </li>

          <li class="nav-item" v-if="can('registrants.export')">
            <a class="nav-link menu-link" href="/admin/export">
              <i class="ri-file-excel-2-line text-success"></i>
              <span v-show="!isSidebarCollapsed">Export Excel</span>
            </a>
          </li>

          <li class="nav-item" v-if="can('juknis.view') || can('juknis.manage')">
            <Link 
              href="/admin/juknis" 
              class="nav-link menu-link"
              :class="{ 'active': currentUrl.startsWith('/admin/juknis') }"
            >
              <i class="ri-file-pdf-2-line text-danger"></i>
              <span v-show="!isSidebarCollapsed">Kelola Juknis Lomba</span>
            </Link>
          </li>

          <!-- 3. Kelola Web Publik -->
          <li class="menu-title" v-if="can('content.view') || can('content.sponsor') || can('content.gallery') || can('content.faq') || can('content.customization')"><span>Kelola Web Publik</span></li>

          <li class="nav-item" v-if="can('content.view') || can('content.sponsor')">
            <Link 
              href="/admin/sponsor" 
              class="nav-link menu-link"
              :class="{ 'active': currentUrl.startsWith('/admin/sponsor') }"
            >
              <i class="ri-shake-hands-line text-info"></i>
              <span v-show="!isSidebarCollapsed">Mitra & Sponsorship</span>
            </Link>
          </li>

          <li class="nav-item" v-if="can('content.view') || can('content.gallery')">
            <Link 
              href="/admin/galeri" 
              class="nav-link menu-link"
              :class="{ 'active': currentUrl.startsWith('/admin/galeri') }"
            >
              <i class="ri-gallery-fill text-warning"></i>
              <span v-show="!isSidebarCollapsed">Galeri Dokumentasi</span>
            </Link>
          </li>

          <li class="nav-item" v-if="can('content.view') || can('content.faq')">
            <Link 
              href="/admin/faq" 
              class="nav-link menu-link"
              :class="{ 'active': currentUrl.startsWith('/admin/faq') }"
            >
              <i class="ri-question-answer-line text-info"></i>
              <span v-show="!isSidebarCollapsed">Tanya Jawab (FAQ)</span>
            </Link>
          </li>

          <li class="nav-item" v-if="can('content.view') || can('content.customization')">
            <Link 
              href="/admin/kustomisasi" 
              class="nav-link menu-link"
              :class="{ 'active': currentUrl.startsWith('/admin/kustomisasi') }"
            >
              <i class="ri-magic-line text-purple"></i>
              <span v-show="!isSidebarCollapsed">Kustomisasi Lanjutan</span>
            </Link>
          </li>

          <!-- 4. Pengaturan Sistem (Protected strictly by permission) -->
          <li class="menu-title" v-if="can('settings.system') || can('settings.integrations') || can('settings.view')"><span>Pengaturan Sistem</span></li>

          <li class="nav-item" v-if="can('settings.system') || can('settings.integrations') || can('settings.view')">
            <a 
              href="#sidebarSettings" 
              class="nav-link menu-link d-flex align-items-center justify-content-between"
              :class="{ 'active': currentUrl.startsWith('/admin/pengaturan') }"
              @click.prevent="isSettingsMenuOpen = !isSettingsMenuOpen"
            >
              <div class="d-flex align-items-center gap-2">
                <i class="ri-settings-3-line text-warning"></i>
                <span v-show="!isSidebarCollapsed">Pengaturan</span>
              </div>
              <i 
                v-show="!isSidebarCollapsed" 
                :class="isSettingsMenuOpen ? 'ri-arrow-down-s-line' : 'ri-arrow-right-s-line'" 
                class="fs-14 text-muted ms-auto"
              ></i>
            </a>
            <div v-show="isSettingsMenuOpen && !isSidebarCollapsed" class="menu-dropdown">
              <ul class="nav nav-sm flex-column">
                <li class="nav-item" v-if="can('settings.system') || can('settings.view')">
                  <Link 
                    href="/admin/pengaturan/profil-sekolah" 
                    class="nav-link d-flex align-items-center gap-2"
                    :class="{ 'active': currentUrl.includes('/profil-sekolah') }"
                  >
                    <i class="ri-building-line fs-14"></i>
                    <span>Profil Sekolah</span>
                  </Link>
                </li>
                <li class="nav-item" v-if="can('settings.system')">
                  <Link 
                    href="/admin/pengaturan/kebijakan-pendaftaran" 
                    class="nav-link d-flex align-items-center gap-2"
                    :class="{ 'active': currentUrl.includes('/kebijakan-pendaftaran') }"
                  >
                    <i class="ri-user-settings-line fs-14 text-warning"></i>
                    <span>Kebijakan Pendaftaran</span>
                  </Link>
                </li>
                <li class="nav-item" v-if="can('settings.system')">
                  <Link 
                    href="/admin/pengaturan/mode-perawatan" 
                    class="nav-link d-flex align-items-center gap-2"
                    :class="{ 'active': currentUrl.includes('/mode-perawatan') }"
                  >
                    <i class="ri-tools-line fs-14"></i>
                    <span>Mode Perawatan</span>
                  </Link>
                </li>
                <li class="nav-item" v-if="can('settings.system')">
                  <Link 
                    href="/admin/pengaturan/seo-og" 
                    class="nav-link d-flex align-items-center gap-2"
                    :class="{ 'active': currentUrl.includes('/seo-og') }"
                  >
                    <i class="ri-search-eye-line fs-14"></i>
                    <span>SEO & Open Graph</span>
                  </Link>
                </li>
                <li class="nav-item" v-if="can('settings.integrations') || can('settings.system')">
                  <Link 
                    href="/admin/pengaturan/wa-gateway" 
                    class="nav-link d-flex align-items-center gap-2"
                    :class="{ 'active': currentUrl.includes('/wa-gateway') }"
                  >
                    <i class="ri-whatsapp-line fs-14 text-success"></i>
                    <span>WA Gateway</span>
                  </Link>
                </li>
                <li class="nav-item" v-if="can('settings.system')">
                  <Link 
                    href="/admin/pengaturan/login-admin" 
                    class="nav-link d-flex align-items-center gap-2"
                    :class="{ 'active': currentUrl.includes('/login-admin') }"
                  >
                    <i class="ri-image-edit-line fs-14 text-info"></i>
                    <span>Login Panel Admin</span>
                  </Link>
                </li>
                <li class="nav-item" v-if="can('settings.integrations') || can('settings.system')">
                  <Link 
                    href="/admin/pengaturan/sipresensi" 
                    class="nav-link d-flex align-items-center gap-2"
                    :class="{ 'active': currentUrl.includes('/sipresensi') }"
                  >
                    <i class="ri-shield-keyhole-line fs-14 text-success"></i>
                    <span>API Sipresensi</span>
                  </Link>
                </li>
                <li class="nav-item" v-if="can('settings.system') || can('settings.view')">
                  <Link 
                    href="/admin/pengaturan/informasi-sistem" 
                    class="nav-link d-flex align-items-center gap-2"
                    :class="{ 'active': currentUrl.includes('/informasi-sistem') }"
                  >
                    <i class="ri-server-line fs-14 text-primary"></i>
                    <span>Informasi Sistem</span>
                  </Link>
                </li>
                <li class="nav-item" v-if="can('settings.system')">
                  <Link 
                    href="/admin/pengaturan/backup" 
                    class="nav-link d-flex align-items-center gap-2"
                    :class="{ 'active': currentUrl.includes('/backup') }"
                  >
                    <i class="ri-save-3-line fs-14 text-warning"></i>
                    <span>Cadangan &amp; Pemulihan</span>
                  </Link>
                </li>
                <li class="nav-item" v-if="can('settings.system')">
                  <Link 
                    href="/admin/pengaturan/kop-invoice" 
                    class="nav-link d-flex align-items-center gap-2"
                    :class="{ 'active': currentUrl.includes('/kop-invoice') }"
                  >
                    <i class="ri-file-paper-2-line fs-14 text-info"></i>
                    <span>KOP &amp; Stempel Invoice</span>
                  </Link>
                </li>
              </ul>
            </div>
          </li>

          <!-- 5. Layanan & Operasional -->
          <li class="menu-title"><span>Layanan & Operasional</span></li>

          <li class="nav-item">
            <a class="nav-link menu-link" href="/operasional">
              <i class="ri-flashlight-line text-warning"></i>
              <span v-show="!isSidebarCollapsed">Operasional Hari-H</span>
            </a>
          </li>

          <li class="nav-item">
            <Link class="nav-link menu-link" href="/scoreboard" target="_blank">
              <i class="ri-broadcast-line text-info"></i>
              <span v-show="!isSidebarCollapsed" class="text-truncate">Leaderboard</span>
              <i v-show="!isSidebarCollapsed" class="ri-external-link-line fs-14 ms-auto text-muted"></i>
            </Link>
          </li>
        </ul>
      </div>
    </aside>

    <!-- Overlay for mobile sidebar -->
    <div 
      v-if="isMobileSidebarOpen" 
      class="sidebar-backdrop fixed inset-0 bg-black/50 z-30 lg:hidden"
      @click="isMobileSidebarOpen = false"
    ></div>

    <!-- ============================================================== -->
    <!-- MAIN CONTENT AREA                                              -->
    <!-- ============================================================== -->
    <main 
      class="main-content flex-1 flex flex-col transition-all duration-300"
      :style="{ marginLeft: isSidebarCollapsed ? '70px' : '' }"
    >
      <div class="page-content flex-1 p-4 lg:p-6" style="margin-top: var(--vz-header-height, 70px);">
        <!-- Injected Page Content -->
        <slot />
      </div>

      <!-- ============================================================== -->
      <!-- VELZON FLOATING TOAST NOTIFICATION CENTER                      -->
      <!-- ============================================================== -->
      <div 
        class="toast-container position-fixed top-0 end-0 p-3" 
        style="z-index: 2050; margin-top: 75px;"
      >
        <TransitionGroup name="toast-slide">
          <div 
            v-for="t in toasts" 
            :key="t.id" 
            class="toast show bg-white shadow-lg border-0 mb-2 rounded-3 overflow-hidden" 
            style="min-width: 320px; max-width: 400px; box-shadow: 0 10px 30px rgba(0,0,0,0.15) !important;"
            role="alert" 
            aria-live="assertive" 
            aria-atomic="true"
          >
            <div class="d-flex align-items-stretch">
              <div 
                :class="t.type === 'error' ? 'bg-danger' : (t.type === 'warning' ? 'bg-warning' : 'bg-success')" 
                style="width: 5px;"
              ></div>
              <div class="p-3 d-flex align-items-start gap-2 flex-grow-1">
                <div 
                  :class="t.type === 'error' ? 'text-danger bg-danger-subtle' : (t.type === 'warning' ? 'text-warning bg-warning-subtle' : 'text-success bg-success-subtle')" 
                  class="avatar-xs rounded-circle d-flex align-items-center justify-content-center flex-shrink-0"
                  style="width: 30px; height: 30px;"
                >
                  <i :class="t.type === 'error' ? 'ri-error-warning-fill fs-18' : (t.type === 'warning' ? 'ri-alert-fill fs-18' : 'ri-checkbox-circle-fill fs-18')"></i>
                </div>
                <div class="flex-grow-1 me-2">
                  <div class="d-flex align-items-center justify-content-between mb-1">
                    <h6 
                      class="fs-13 fw-bold mb-0" 
                      :class="t.type === 'error' ? 'text-danger' : (t.type === 'warning' ? 'text-warning' : 'text-success')"
                    >
                      {{ t.title }}
                    </h6>
                    <small class="text-muted fs-11">Baru saja</small>
                  </div>
                  <p class="fs-12 text-muted mb-0 lh-base">{{ t.message }}</p>
                </div>
                <button 
                  type="button" 
                  class="btn-close fs-10 mt-1" 
                  @click="removeToast(t.id)"
                  aria-label="Tutup"
                ></button>
              </div>
            </div>
          </div>
        </TransitionGroup>
      </div>

      <!-- Velzon Official Footer -->
      <footer class="footer d-print-none">
        <div class="container-fluid">
          <div class="row">
            <div class="col-sm-6">
              {{ eventInfo.year }} © {{ school.event_name || 'Semarak Aliyah XIV' }} - {{ school.school_name || 'MA Unggulan Wahid Hasyim Balung' }}.
            </div>
            <div class="col-sm-6 text-sm-end">
              Design & Develop by maswahasLabs • Laravit (Vue 3 + Inertia.js + Tailwind CSS)
            </div>
          </div>
        </div>
      </footer>
      <!-- Velzon Global Confirmation Modal -->
      <VelzonConfirmModal />

      <!-- ============================================================== -->
      <!-- MODAL: MASTER GELARAN EDISI & TAHUN EVENT                      -->
      <!-- ============================================================== -->
      <div 
        v-if="isEditionModalOpen" 
        class="modal fade show d-block" 
        tabindex="-1" 
        style="background-color: rgba(15, 23, 42, 0.65); backdrop-filter: blur(3px); z-index: 1055;"
        @click.self="closeEditionModal"
      >
        <div class="modal-dialog modal-dialog-centered" style="max-width: 490px;">
          <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden edition-modal-content">
            <div class="modal-header border-bottom py-3 px-4 d-flex align-items-center justify-content-between">
              <div class="d-flex align-items-center gap-2.5">
                <div class="avatar-xs rounded-2 d-flex align-items-center justify-content-center edition-header-avatar">
                  <i class="ri-flashlight-line fs-18 text-warning"></i>
                </div>
                <div>
                  <h5 class="modal-title fs-15 fw-bold mb-0 edition-modal-title">Master Gelaran Edisi Event</h5>
                  <small class="edition-modal-subtitle fs-11">Kunci utama acuan seluruh sistem Semarak</small>
                </div>
              </div>
              <button type="button" class="btn-close" @click="closeEditionModal"></button>
            </div>

            <form @submit.prevent="submitQuickEdition">
              <div class="modal-body p-4">
                <!-- Live Preview Card -->
                <div class="p-3 rounded-3 mb-3 border edition-preview-box">
                  <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="fs-11 fw-bold text-uppercase edition-modal-subtitle">Preview Badge Navbar</span>
                    <span class="badge bg-success-subtle text-success fs-10 px-2 py-0.5">Live Real-time</span>
                  </div>
                  <div class="d-flex align-items-center justify-content-center p-3 rounded-3 edition-preview-surface">
                    <span class="edition-badge-btn" style="pointer-events: none;">
                      <i class="ri-flashlight-line align-middle me-1.5 text-warning edition-badge-icon"></i>
                      <span class="edition-badge-text">Edisi {{ editionForm.event_edition || 'XIV' }} • {{ editionForm.event_year || '2026' }}</span>
                      <i class="ri-equalizer-line ms-1.5 opacity-70 edition-badge-tune"></i>
                    </span>
                  </div>
                </div>

                <!-- Input Edisi & Quick Chips -->
                <div class="mb-3">
                  <label class="form-label fs-12 fw-semibold mb-1 edition-modal-label">
                    Pilih / Masukkan Angka Romawi Edisi <span class="text-danger">*</span>
                  </label>
                  <div class="d-flex flex-wrap gap-1.5 mb-2">
                    <button 
                      v-for="ed in quickEditions" 
                      :key="ed" 
                      type="button" 
                      class="btn btn-xs rounded-pill edition-chip"
                      :class="editionForm.event_edition === ed ? 'active' : ''"
                      @click="setQuickEdition(ed)"
                    >
                      {{ ed }}
                    </button>
                  </div>
                  <input 
                    v-model="editionForm.event_edition" 
                    type="text" 
                    class="form-control form-control-sm text-uppercase fw-bold edition-input" 
                    placeholder="Contoh: XIV, XV, XVI"
                    required
                    @input="syncEventName"
                  />
                </div>

                <!-- Input Tahun & Quick Chips -->
                <div class="mb-3">
                  <label class="form-label fs-12 fw-semibold mb-1 edition-modal-label">
                    Tahun Penyelenggaraan <span class="text-danger">*</span>
                  </label>
                  <div class="d-flex flex-wrap gap-1.5 mb-2">
                    <button 
                      v-for="yr in quickYears" 
                      :key="yr" 
                      type="button" 
                      class="btn btn-xs rounded-pill edition-chip"
                      :class="editionForm.event_year === yr ? 'active' : ''"
                      @click="setQuickYear(yr)"
                    >
                      {{ yr }}
                    </button>
                  </div>
                  <input 
                    v-model="editionForm.event_year" 
                    type="number" 
                    class="form-control form-control-sm font-monospace edition-input" 
                    placeholder="Contoh: 2026"
                    min="2020"
                    max="2040"
                    required
                    @input="syncEventName"
                  />
                </div>

                <!-- Nama Acara Utama -->
                <div class="mb-1">
                  <div class="d-flex align-items-center justify-content-between mb-1">
                    <label class="form-label fs-12 fw-semibold mb-0 edition-modal-label">
                      Nama Resmi Event Lengkap
                    </label>
                    <button 
                      type="button" 
                      class="btn btn-xs text-primary p-0 border-0 bg-transparent"
                      @click="syncEventName"
                      title="Sinkronkan otomatis dari Edisi & Tahun"
                    >
                      <i class="ri-magic-line me-0.5"></i> Auto-Generate
                    </button>
                  </div>
                  <input 
                    v-model="editionForm.event_name" 
                    type="text" 
                    class="form-control form-control-sm edition-input" 
                    placeholder="SEMARAK ALIYAH XIV 2026"
                    required
                  />
                  <small class="edition-modal-subtitle fs-11 mt-1 d-block">
                    Nama ini otomatis menjadi rujukan di Sertifikat, Header Publik, Formulir, dan Dokumen Juknis.
                  </small>
                </div>
              </div>

              <div class="modal-footer border-top py-2.5 px-4 d-flex align-items-center justify-content-between">
                <Link 
                  href="/admin/pengaturan/profil-sekolah" 
                  class="btn btn-sm btn-link text-primary p-0 fs-12 text-decoration-none d-flex align-items-center gap-1"
                  @click="closeEditionModal"
                >
                  <i class="ri-settings-4-line"></i> Buka Profil Lengkap
                </Link>
                <div class="d-flex gap-2">
                  <button type="button" class="btn btn-sm edition-btn-cancel border px-3" @click="closeEditionModal">
                    Batal
                  </button>
                  <button 
                    type="submit" 
                    class="btn btn-sm btn-primary px-3.5 shadow-sm d-flex align-items-center gap-1.5"
                    :disabled="isSubmittingEdition"
                  >
                    <i class="ri-save-line" :class="{ 'ri-spin': isSubmittingEdition }"></i>
                    <span>{{ isSubmittingEdition ? 'Menyimpan...' : 'Terapkan Edisi' }}</span>
                  </button>
                </div>
              </div>
            </form>
          </div>
        </div>
      </div>

      <!-- Modal Sesuaikan Foto Profil Pengguna Mandiri -->
      <AvatarCropperModal
        :show="isAvatarCropperOpen"
        title="Sesuaikan & Potong Foto Profil Saya"
        :current-avatar="authUser.avatar"
        :user-name="authUser.name"
        :is-processing="isSavingAvatar"
        @close="isAvatarCropperOpen = false"
        @save="handleSaveMyAvatar"
        @delete="handleDeleteMyAvatar"
      />

      <!-- Global Responsive UI Tooltip Singleton -->
      <ResponsiveTooltip />
    </main>
  </div>
</template>

<style>
/* ============================================================== */
/* NAVBAR EDITION BADGE & MASTER MODAL STYLES                     */
/* ============================================================== */
.edition-badge-btn {
  display: inline-flex;
  align-items: center;
  position: relative;
  background-color: #f0f7ff;
  border: 1px solid #bfdbfe;
  color: #1d4ed8;
  font-size: 12px;
  font-weight: 600;
  padding: 5px 12px;
  border-radius: 9999px;
  cursor: pointer;
  transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
  box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05);
}
.edition-badge-btn:hover {
  background-color: #e0f2fe;
  border-color: #93c5fd;
  color: #1e40af;
  transform: translateY(-1px);
  box-shadow: 0 4px 12px rgba(59, 130, 246, 0.18);
}

.edition-modal-content {
  background-color: #ffffff;
  color: #1e293b;
  border: 1px solid rgba(0, 0, 0, 0.08);
}
.edition-modal-title {
  color: #0f172a;
}
.edition-modal-subtitle {
  color: #64748b;
}
.edition-modal-label {
  color: #334155;
}
.edition-header-avatar {
  background-color: rgba(245, 158, 11, 0.15);
  width: 32px;
  height: 32px;
}
.edition-preview-box {
  background-color: #f8fafc;
  border-color: #e2e8f0;
}
.edition-preview-surface {
  background-color: #ffffff;
  border: 1px dashed #cbd5e1;
}
.edition-chip {
  background-color: #f1f5f9;
  border: 1px solid #e2e8f0;
  color: #475569;
  font-weight: 600;
  font-size: 11px;
  padding: 2px 10px;
  transition: all 0.15s ease;
}
.edition-chip:hover {
  background-color: #e2e8f0;
  color: #1e293b;
}
.edition-chip.active {
  background-color: #3b82f6;
  border-color: #3b82f6;
  color: #ffffff;
  box-shadow: 0 2px 6px rgba(59, 130, 246, 0.35);
}
.edition-btn-cancel {
  background-color: #f8fafc;
  border-color: #e2e8f0;
  color: #64748b;
}
.edition-btn-cancel:hover {
  background-color: #f1f5f9;
  color: #1e293b;
}
/* ============================================================== */
/* ULTRA-RESPONSIVE TOPBAR NAVBAR SYSTEM                          */
/* ============================================================== */
.navbar-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  height: 100%;
  padding: 0 12px;
  position: relative;
  transition: padding 0.2s ease;
}

@media (min-width: 576px) {
  .navbar-header {
    padding: 0 16px;
  }
}

@media (min-width: 992px) {
  .navbar-header {
    padding: 0 20px;
  }
}

@media (min-width: 1400px) {
  .navbar-header {
    padding: 0 24px;
  }
}

/* Responsive Topbar Buttons */
.btn-topbar {
  width: 36px;
  height: 36px;
  font-size: 1.15rem;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  border-radius: 50%;
  border: none;
  background: transparent;
  color: var(--vz-header-item-color, #495057);
  transition: all 0.2s ease;
  flex-shrink: 0;
}

@media (min-width: 768px) {
  .btn-topbar {
    width: 38px;
    height: 38px;
    font-size: 1.25rem;
  }
}

.btn-topbar:hover, .btn-topbar:focus {
  color: var(--vz-primary, #405189);
  background-color: rgba(64, 81, 137, 0.08);
}

/* Responsive Search Input */
.app-search {
  position: relative;
  max-width: 260px;
  min-width: 130px;
  width: 100%;
}

.app-search .form-control {
  border: none;
  height: 36px;
  padding-left: 38px;
  padding-right: 36px;
  background-color: var(--vz-body-bg, #f3f3f9);
  box-shadow: none;
  border-radius: 30px;
  font-size: 12.5px;
  width: 100%;
  max-width: 240px;
  min-width: 130px;
  transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1);
}

@media (min-width: 768px) and (max-width: 1199.98px) {
  .app-search .form-control {
    max-width: 170px;
    font-size: 12px;
  }
  .app-search .form-control:focus {
    max-width: 210px;
  }
}

@media (min-width: 1200px) and (max-width: 1399.98px) {
  .app-search .form-control {
    max-width: 200px;
  }
  .app-search .form-control:focus {
    max-width: 250px;
  }
}

@media (min-width: 1400px) {
  .app-search .form-control {
    max-width: 250px;
  }
  .app-search .form-control:focus {
    max-width: 300px;
  }
}

/* Action Buttons (Web Publik, Export Data) */
.topbar-action-btn {
  font-weight: 600;
  font-size: 12px;
  height: 32px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  transition: all 0.15s ease-in-out;
  flex-shrink: 0;
}

.topbar-action-btn:hover {
  transform: translateY(-1px);
}

/* User Profile Avatar & Text */
.topbar-user-avatar {
  width: 32px;
  height: 32px;
  object-fit: contain;
  background: #111827;
  padding: 2px;
  border: 1px solid rgba(0, 0, 0, 0.08);
  flex-shrink: 0;
}

@media (min-width: 768px) {
  .topbar-user-avatar {
    width: 34px;
    height: 34px;
  }
}

.topbar-user-name {
  color: #0f172a;
  line-height: 1.25;
}

.topbar-user-role {
  color: #64748b;
  line-height: 1.2;
}

/* Mobile Search Dropdown */
.mobile-search-bar {
  z-index: 1040;
}

.mobile-search-bar .form-control {
  font-size: 13px;
  height: 36px;
}

@media (min-width: 992px) and (max-width: 1199.98px) {
  .edition-badge-btn {
    padding: 4px 9px;
    font-size: 11.5px;
  }
}

</style>

<style>
/* ============================================================== */
/* BULLETPROOF ADMIN DARK MODE COMPREHENSIVE RULES                 */
/* ============================================================== */
[data-bs-theme="dark"] .edition-badge-btn {
  background: linear-gradient(135deg, rgba(30, 58, 138, 0.45) 0%, rgba(37, 99, 235, 0.25) 100%) !important;
  border: 1px solid rgba(96, 165, 250, 0.4) !important;
  color: #93c5fd !important;
  box-shadow: 0 0 14px rgba(59, 130, 246, 0.25) !important;
}
[data-bs-theme="dark"] .edition-badge-btn:hover {
  background: linear-gradient(135deg, rgba(30, 58, 138, 0.7) 0%, rgba(37, 99, 235, 0.45) 100%) !important;
  border-color: rgba(147, 197, 253, 0.65) !important;
  color: #bfdbfe !important;
  box-shadow: 0 0 22px rgba(59, 130, 246, 0.45) !important;
}

[data-bs-theme="dark"] .topbar-user-name {
  color: #f8fafc !important;
}

[data-bs-theme="dark"] .topbar-user-role {
  color: #94a3b8 !important;
}

[data-bs-theme="dark"] .btn-topbar {
  color: #cbd5e1 !important;
}

[data-bs-theme="dark"] .btn-topbar:hover,
[data-bs-theme="dark"] .btn-topbar:focus {
  color: #60a5fa !important;
  background-color: rgba(255, 255, 255, 0.08) !important;
}

[data-bs-theme="dark"] .app-search .form-control {
  background-color: #1e293b !important;
  color: #f8fafc !important;
}

[data-bs-theme="dark"] .app-search .form-control::placeholder {
  color: #64748b !important;
}

[data-bs-theme="dark"] .app-search .search-widget-icon,
[data-bs-theme="dark"] .app-search .search-shortcut {
  color: #94a3b8 !important;
}

[data-bs-theme="dark"] .topbar-user-avatar {
  border-color: rgba(255, 255, 255, 0.15) !important;
}

[data-bs-theme="dark"] .edition-modal-content {
  background-color: #1e2227 !important;
  color: #f1f5f9 !important;
  border: 1px solid rgba(255, 255, 255, 0.12) !important;
  box-shadow: 0 10px 40px rgba(0, 0, 0, 0.7) !important;
}

[data-bs-theme="dark"] .edition-modal-title {
  color: #f8fafc !important;
}

[data-bs-theme="dark"] .edition-modal-subtitle {
  color: #94a3b8 !important;
}

[data-bs-theme="dark"] .edition-modal-label {
  color: #cbd5e1 !important;
}

[data-bs-theme="dark"] .edition-header-avatar {
  background-color: rgba(245, 158, 11, 0.2) !important;
}

[data-bs-theme="dark"] .edition-preview-box {
  background-color: #14171a !important;
  border-color: rgba(255, 255, 255, 0.08) !important;
}

[data-bs-theme="dark"] .edition-preview-surface {
  background-color: #1a1d21 !important;
  border-color: rgba(255, 255, 255, 0.12) !important;
}

[data-bs-theme="dark"] .edition-chip {
  background-color: #292e34 !important;
  border-color: rgba(255, 255, 255, 0.12) !important;
  color: #cbd5e1 !important;
}

[data-bs-theme="dark"] .edition-chip:hover {
  background-color: #343a40 !important;
  color: #ffffff !important;
}

[data-bs-theme="dark"] .edition-chip.active {
  background-color: #3b82f6 !important;
  border-color: #60a5fa !important;
  color: #ffffff !important;
  box-shadow: 0 0 10px rgba(59, 130, 246, 0.5) !important;
}

[data-bs-theme="dark"] .edition-input {
  background-color: #14171a !important;
  border-color: rgba(255, 255, 255, 0.15) !important;
  color: #f8fafc !important;
}

[data-bs-theme="dark"] .edition-input:focus {
  background-color: #1a1e23 !important;
  border-color: #3b82f6 !important;
  color: #ffffff !important;
  box-shadow: 0 0 0 0.25rem rgba(59, 130, 246, 0.2) !important;
}

[data-bs-theme="dark"] .edition-btn-cancel {
  background-color: #292e34 !important;
  border-color: rgba(255, 255, 255, 0.12) !important;
  color: #cbd5e1 !important;
}

[data-bs-theme="dark"] .edition-btn-cancel:hover {
  background-color: #343a40 !important;
  color: #ffffff !important;
}

[data-bs-theme="dark"] .toast {
  background-color: #1e2227 !important;
  color: #f1f5f9 !important;
  border: 1px solid rgba(255, 255, 255, 0.1) !important;
}

[data-bs-theme="dark"] .btn-close {
  filter: invert(1) grayscale(100%) brightness(200%);
}
[data-bs-theme="dark"] body,
[data-bs-theme="dark"] #layout-wrapper,
[data-bs-theme="dark"] .main-content,
[data-bs-theme="dark"] .page-content {
  background-color: #0b0f19 !important;
  color: #f1f5f9 !important;
}

[data-bs-theme="dark"] body::before,
[data-bs-theme="dark"] body::after {
  display: none !important;
}

[data-bs-theme="dark"] #page-topbar {
  background-color: #111827 !important;
  background: #111827 !important;
  border-bottom-color: rgba(255, 255, 255, 0.1) !important;
  color: #f8fafc !important;
}

#app-sidebar,
.navbar-menu,
.app-menu,
[data-sidebar="dark"] #app-sidebar,
[data-sidebar="dark"] .navbar-menu,
[data-sidebar="dark"] .app-menu {
  background-color: #111827 !important;
  background: #111827 !important;
  border-right: 1px solid rgba(255, 255, 255, 0.08) !important;
}

.navbar-brand-box,
[data-sidebar="dark"] .navbar-brand-box {
  background-color: #0f172a !important;
  background: #0f172a !important;
  border-bottom: 1px solid rgba(255, 255, 255, 0.08) !important;
}

#app-sidebar .navbar-nav .nav-link,
.navbar-menu .navbar-nav .nav-link {
  color: #abb9e8 !important;
}

#app-sidebar .navbar-nav .nav-link:hover,
#app-sidebar .navbar-nav .nav-link.active,
.navbar-menu .navbar-nav .nav-link:hover,
.navbar-menu .navbar-nav .nav-link.active {
  color: #ffffff !important;
}

[data-bs-theme="dark"] .card {
  background-color: #111827 !important;
  /* Color only: never change border width vs light mode (prevents layout shift) */
  border-color: rgba(255, 255, 255, 0.1) !important;
  box-shadow: 0 1px 3px rgba(0, 0, 0, 0.4), 0 0 0 1px rgba(255, 255, 255, 0.06);
  color: #f1f5f9 !important;
}

[data-bs-theme="dark"] .card-body {
  background-color: #111827 !important;
  color: #f1f5f9 !important;
}

[data-bs-theme="dark"] .card-header,
[data-bs-theme="dark"] .card-footer {
  background-color: #162032 !important;
  border-color: rgba(255, 255, 255, 0.1) !important;
  color: #ffffff !important;
}

[data-bs-theme="dark"] .card-header.bg-transparent,
[data-bs-theme="dark"] .card-footer.bg-transparent {
  background-color: transparent !important;
}

[data-bs-theme="dark"] .card.bg-primary-subtle {
  background-color: rgba(59, 130, 246, 0.14) !important;
  border-color: rgba(59, 130, 246, 0.4) !important;
  color: #93c5fd !important;
}

[data-bs-theme="dark"] .card.bg-primary-subtle .card-body {
  background-color: transparent !important;
}

[data-bs-theme="dark"] .bg-white {
  background-color: #111827 !important;
  color: #f1f5f9 !important;
}

[data-bs-theme="dark"] .bg-light {
  background-color: #1e293b !important;
  color: #f8fafc !important;
}

[data-bs-theme="dark"] .text-dark {
  color: #f8fafc !important;
}

[data-bs-theme="dark"] .text-muted {
  color: #94a3b8 !important;
}

[data-bs-theme="dark"] .text-secondary {
  color: #cbd5e1 !important;
}

[data-bs-theme="dark"] .border,
[data-bs-theme="dark"] .border-top,
[data-bs-theme="dark"] .border-bottom,
[data-bs-theme="dark"] .border-start,
[data-bs-theme="dark"] .border-end {
  border-color: rgba(255, 255, 255, 0.1) !important;
}

[data-bs-theme="dark"] .border-warning,
[data-bs-theme="dark"] .border-start.border-warning,
[data-bs-theme="dark"] .card.border-warning,
[data-bs-theme="dark"] .card.border-start.border-warning {
  border-color: #f59e0b !important;
}

[data-bs-theme="dark"] .border-info,
[data-bs-theme="dark"] .border-start.border-info,
[data-bs-theme="dark"] .card.border-info,
[data-bs-theme="dark"] .card.border-start.border-info {
  border-color: #0ea5e9 !important;
}

[data-bs-theme="dark"] .border-success,
[data-bs-theme="dark"] .border-start.border-success,
[data-bs-theme="dark"] .card.border-success,
[data-bs-theme="dark"] .card.border-start.border-success {
  border-color: #10b981 !important;
}

[data-bs-theme="dark"] .border-primary,
[data-bs-theme="dark"] .border-start.border-primary,
[data-bs-theme="dark"] .card.border-primary,
[data-bs-theme="dark"] .card.border-start.border-primary {
  border-color: #3b82f6 !important;
}

[data-bs-theme="dark"] .border-danger,
[data-bs-theme="dark"] .border-start.border-danger,
[data-bs-theme="dark"] .card.border-danger,
[data-bs-theme="dark"] .card.border-start.border-danger {
  border-color: #ef4444 !important;
}

[data-bs-theme="dark"] .footer {
  background-color: #111827 !important;
  border-top-color: rgba(255, 255, 255, 0.1) !important;
  color: #94a3b8 !important;
}

[data-bs-theme="dark"] .table {
  --bs-table-color: #f1f5f9;
  --bs-table-bg: #111827;
  --bs-table-border-color: rgba(255, 255, 255, 0.1);
  color: #f1f5f9 !important;
}

[data-bs-theme="dark"] .table th,
[data-bs-theme="dark"] .table-light,
[data-bs-theme="dark"] .table-light th {
  background-color: #162032 !important;
  color: #f1f5f9 !important;
  border-bottom-color: rgba(255, 255, 255, 0.18) !important;
}

[data-bs-theme="dark"] .table td {
  background-color: #111827 !important;
  color: #f8fafc !important;
  border-bottom-color: rgba(255, 255, 255, 0.08) !important;
}

[data-bs-theme="dark"] .table tr:hover td {
  background-color: rgba(255, 255, 255, 0.05) !important;
}

/* Global Session Last Viewed Row Highlight (Light & Dark Mode) */
.table tbody tr.table-last-viewed td {
  background-color: rgba(59, 130, 246, 0.08) !important;
  transition: background-color 0.25s ease;
}
.table tbody tr.table-last-viewed td:first-child {
  box-shadow: inset 3px 0 0 #2563eb;
}
[data-bs-theme="dark"] .table tbody tr.table-last-viewed td,
[data-layout-mode="dark"] .table tbody tr.table-last-viewed td {
  background-color: rgba(59, 130, 246, 0.16) !important;
}
[data-bs-theme="dark"] .table tbody tr.table-last-viewed td:first-child,
[data-layout-mode="dark"] .table tbody tr.table-last-viewed td:first-child {
  box-shadow: inset 3px 0 0 #60a5fa;
}

/* Global Dark Mode Badge Luminescence & Solid Contrast */
[data-bs-theme="dark"] .badge.bg-warning.text-dark,
[data-layout-mode="dark"] .badge.bg-warning.text-dark {
  color: #0f172a !important;
}
[data-bs-theme="dark"] .badge.bg-primary-subtle {
  background-color: rgba(59, 130, 246, 0.22) !important;
  color: #93c5fd !important;
}
[data-bs-theme="dark"] .badge.bg-success-subtle {
  background-color: rgba(16, 185, 129, 0.22) !important;
  color: #86efac !important;
}
[data-bs-theme="dark"] .badge.bg-warning-subtle {
  background-color: rgba(245, 158, 11, 0.22) !important;
  color: #fde047 !important;
}
[data-bs-theme="dark"] .badge.bg-danger-subtle {
  background-color: rgba(239, 68, 68, 0.22) !important;
  color: #fca5a5 !important;
}
[data-bs-theme="dark"] .badge.bg-info-subtle {
  background-color: rgba(14, 165, 233, 0.22) !important;
  color: #7dd3fc !important;
}
[data-bs-theme="dark"] .badge.bg-secondary-subtle {
  background-color: rgba(148, 163, 184, 0.22) !important;
  color: #e2e8f0 !important;
}

[data-bs-theme="dark"] .form-control,
[data-bs-theme="dark"] .form-select {
  background-color: #0b1120 !important;
  border-color: rgba(255, 255, 255, 0.22) !important;
  color: #ffffff !important;
}

[data-bs-theme="dark"] .form-control:focus,
[data-bs-theme="dark"] .form-select:focus {
  border-color: #f59e0b !important;
  box-shadow: 0 0 0 3px rgba(245, 158, 11, 0.25) !important;
  background-color: #080d19 !important;
}

[data-bs-theme="dark"] .progress {
  background-color: #1e293b !important;
}

[data-bs-theme="dark"] .btn-light {
  background-color: #1e293b !important;
  border-color: rgba(255, 255, 255, 0.15) !important;
  color: #e2e8f0 !important;
}

[data-bs-theme="dark"] .btn-light:hover {
  background-color: #334155 !important;
  border-color: rgba(255, 255, 255, 0.25) !important;
  color: #ffffff !important;
}

/* ============================================================== */
/* VELZON OFFICIAL DUAL-FONT SIDEBAR MENU HIERARCHY               */
/* 1. Category Title: 'Poppins' (11px, 600, uppercase, .05em)     */
/* 2. Main Navigation: 'hkgrotesk' (15px, 400 normal, 600 active) */
/* 3. Submenu Items: 'Poppins' (13px, 400 normal, 600 active)     */
/* ============================================================== */

/* 1. Category Section Titles */
.navbar-menu .navbar-nav .menu-title,
.navbar-menu .menu-title,
.app-menu .menu-title {
  font-family: 'Poppins', sans-serif !important;
  font-size: 11px !important;
  line-height: 16.5px !important;
  font-weight: 600 !important;
  letter-spacing: .05em !important;
  text-transform: uppercase !important;
  color: var(--vz-vertical-menu-title-color, #838fb9) !important;
  padding: 12px 20px 8px !important;
  margin: 0 !important;
}

.navbar-menu .navbar-nav .menu-title span,
.navbar-menu .menu-title span {
  font-family: 'Poppins', sans-serif !important;
  font-size: 11px !important;
  font-weight: 600 !important;
  letter-spacing: .05em !important;
  text-transform: uppercase !important;
  color: inherit !important;
}

/* 2. Main Navigation Links */
.navbar-menu .navbar-nav > .nav-item > .nav-link,
.navbar-menu .navbar-nav .nav-link.menu-link,
.navbar-menu .navbar-nav .nav-link,
.app-menu .navbar-nav .nav-link {
  font-family: "hkgrotesk", "Hanken Grotesk", -apple-system, BlinkMacSystemFont, sans-serif !important;
  font-size: 15px !important;
  font-weight: 400 !important;
  line-height: 1.5 !important;
  letter-spacing: normal !important;
  text-transform: none !important;
  padding: .625rem 1.5rem !important;
  color: var(--vz-vertical-menu-item-color, #abb9e8) !important;
}

.navbar-menu .navbar-nav > .nav-item > .nav-link > span,
.navbar-menu .navbar-nav .nav-link.menu-link > span,
.navbar-menu .navbar-nav .nav-link > span {
  font-family: "hkgrotesk", "Hanken Grotesk", -apple-system, BlinkMacSystemFont, sans-serif !important;
  font-size: 15px !important;
  font-weight: 400 !important;
  letter-spacing: normal !important;
  text-transform: none !important;
}

.navbar-menu .navbar-nav .nav-link.active,
.navbar-menu .navbar-nav .nav-link.menu-link.active {
  font-weight: 600 !important;
  color: var(--vz-vertical-menu-item-active-color, #ffffff) !important;
}

.navbar-menu .navbar-nav .nav-link.active > span,
.navbar-menu .navbar-nav .nav-link.menu-link.active > span {
  font-weight: 600 !important;
  font-family: "hkgrotesk", "Hanken Grotesk", -apple-system, BlinkMacSystemFont, sans-serif !important;
}

/* 3. Submenu Links */
.menu-dropdown .nav-sm .nav-link,
.navbar-menu .navbar-nav .nav-sm .nav-link,
.navbar-menu .menu-dropdown .nav-link {
  font-family: 'Poppins', sans-serif !important;
  font-size: 13px !important;
  font-weight: 400 !important;
  line-height: 1.5 !important;
  letter-spacing: normal !important;
  text-transform: none !important;
  color: var(--vz-vertical-menu-sub-item-color, #abb9e8) !important;
  padding: .55rem 1.5rem .55rem 3.5rem !important;
}

.menu-dropdown .nav-sm .nav-link > span,
.navbar-menu .navbar-nav .nav-sm .nav-link > span,
.navbar-menu .menu-dropdown .nav-link > span {
  font-family: 'Poppins', sans-serif !important;
  font-size: 13px !important;
  font-weight: inherit !important;
  letter-spacing: normal !important;
  text-transform: none !important;
}

.menu-dropdown .nav-sm .nav-link.active,
.navbar-menu .navbar-nav .nav-sm .nav-link.active {
  font-weight: 600 !important;
  color: var(--vz-vertical-menu-sub-item-active-color, #ffffff) !important;
}

.menu-dropdown .nav-sm .nav-link.active > span,
.navbar-menu .navbar-nav .nav-sm .nav-link.active > span {
  font-weight: 600 !important;
  font-family: 'Poppins', sans-serif !important;
}

/* Global Print Layout Isolation */
@media print {
  #page-topbar,
  #app-sidebar,
  .app-menu,
  .navbar-menu,
  .vertical-overlay,
  .footer,
  .d-print-none {
    display: none !important;
    visibility: hidden !important;
    height: 0 !important;
  }

  #layout-wrapper,
  .main-content {
    margin-left: 0 !important;
    padding-top: 0 !important;
    margin: 0 !important;
    padding: 0 !important;
    min-height: auto !important;
    width: 100% !important;
  }

  .page-content {
    padding: 0 !important;
    margin: 0 !important;
  }
}
</style>
