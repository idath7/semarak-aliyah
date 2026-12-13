<script setup>
import { ref, computed, watch } from 'vue';
import { Head, Link, useForm, router } from '@inertiajs/vue3';
import VelzonLayout from '@/Layouts/VelzonLayout.vue';
import { useToast } from '@/Composables/useToast';
import VelzonConfirmModal from '@/Components/VelzonConfirmModal.vue';
import CustomSelect from '@/Components/CustomSelect.vue';
import { useTableSession } from '@/Composables/useTableSession';

const props = defineProps({
  config: {
    type: Object,
    default: () => ({})
  },
  sampleId: {
    type: [Number, String],
    default: 1
  },
  committeeUsers: {
    type: Array,
    default: () => []
  },
  schoolProfile: {
    type: Object,
    default: () => ({})
  }
});

const { success, error } = useToast();
const { restoreState: restoreInvSession, bindWatchers: bindInvWatchers } = useTableSession('settings-invoice');
const invSessionRestored = restoreInvSession({
  activeConfigTab: 'theme',
  previewTheme: '',
});

const isSaving = ref(false);
const isResetting = ref(false);
const isResetModalOpen = ref(false);

function normalizeThemeValue(t) {
  return (t === 'business' || t === 'professional') ? 'business' : 'formal';
}

const dbSchoolName = computed(() => props.schoolProfile?.school_name || props.config?.school_name || 'MA Unggulan Wahid Hasyim Balung');
const dbEventName = computed(() => props.schoolProfile?.event_name || props.config?.event_name || 'SEMARAK ALIYAH XIV 2026');
const dbEventEdition = computed(() => props.schoolProfile?.event_edition || props.config?.event_edition || 'XIV');
const dbEventYear = computed(() => props.schoolProfile?.event_year || props.config?.event_year || String(new Date().getFullYear()));

// Local file preview URLs
const previewLogoLeft = ref(props.config.logo_left || '/assets/img/logo.png');
const previewLogoRight = ref(props.config.logo_right || '/assets/img/logo.png');
const previewStampImage = ref(props.config.stamp_image || '');
const previewSignatureImage = ref(props.config.signature_image || '');

const form = useForm({
  theme: normalizeThemeValue(props.config.theme || 'formal'),
  theme_mode: props.config.theme_mode || 'locked',

  logo_left: props.config.logo_left || '/assets/img/logo.png',
  logo_right: props.config.logo_right || '/assets/img/logo.png',
  show_logo_right: props.config.show_logo_right !== undefined ? Boolean(props.config.show_logo_right) : true,
  logo_size: props.config.logo_size || 68,
  logo_left_file: null,
  logo_right_file: null,

  kop_foundation: props.config.kop_foundation ?? 'YAYASAN PONDOK PESANTREN WAHID HASYIM',
  kop_committee: props.config.kop_committee ?? `PANITIA PELAKSANA ${dbEventName.value.toUpperCase()}`,
  kop_school: props.config.kop_school ?? dbSchoolName.value,
  kop_accreditation: props.config.kop_accreditation ?? 'STATUS TERAKREDITASI "A" • NSM: 131235090014 • NPSN: 69941846',
  kop_address: props.config.kop_address ?? (props.schoolProfile?.school_address || 'Jl. Balung - Tutul No. 09 Balung Kidul, Kec. Balung, Kab. Jember, Jawa Timur 68161'),
  kop_contact: props.config.kop_contact ?? 'Website: maswahas.sch.id • Email: semarak@ma-wh.sch.id • Hotline WA: 0838 5007 0767',

  stamp_type: props.config.stamp_type || 'custom',
  stamp_mode: props.config.stamp_mode || 'digital',
  stamp_top_text: props.config.stamp_top_text || `SEMARAK ALIYAH ${dbEventEdition.value}`,
  stamp_bottom_text: props.config.stamp_bottom_text || (props.schoolProfile?.school_short_name || dbSchoolName.value).toUpperCase(),
  stamp_center_text: props.config.stamp_center_text || '★',
  stamp_color: props.config.stamp_color || '#2563eb',
  stamp_rotation: props.config.stamp_rotation !== undefined ? Number(props.config.stamp_rotation) : -8,
  stamp_image_file: null,
  remove_stamp_image: false,

  sig_city: props.config.sig_city || props.schoolProfile?.school_city || 'Balung - Jember',
  treasurer_user_id: props.config.treasurer_user_id || 'auto',
  treasurer_name: props.config.treasurer_name || '',
  treasurer_role: props.config.treasurer_role || 'Bendahara Pelaksana',
  treasurer_subrole: props.config.treasurer_subrole_raw ?? props.config.treasurer_subrole ?? 'Panitia Pelaksana {nama_event}',
  signature_image_file: null,
  remove_signature_image: false,

  footer_note: props.config.footer_note_raw ?? props.config.footer_note ?? 'Dokumen ini diterbitkan secara sah dan otomatis oleh Sistem Informasi {nama_event} — {nama_sekolah}.',
});

// Pilihan Panitia dari Database (CustomSelect - Rule 1)
const autoCommitteeUser = computed(() => {
  if (props.committeeUsers.length > 0) return props.committeeUsers[0];
  return null;
});

const treasurerUserOptions = computed(() => {
  const autoName = props.config?.treasurer_auto_user_name || autoCommitteeUser.value?.name;
  const autoRole = props.config?.treasurer_auto_user_role || autoCommitteeUser.value?.role_label;
  const autoLabel = autoName
    ? `⚡ Otomatis Database (${autoName} — ${autoRole || 'Bendahara'})`
    : '⚡ Otomatis Database (Akun Bendahara Aktif)';

  const dbItems = props.committeeUsers.map((u) => ({
    value: String(u.id),
    label: `${u.name} — ${u.role_label}${u.division ? ` (${u.division})` : ''}${u.is_treasurer ? ' ★' : ''}`,
  }));

  return [
    { value: 'auto', label: autoLabel },
    ...dbItems,
    { value: 'custom', label: '✏️ Input Nama Manual (Kustom)' },
  ];
});

const isSyncedFromDatabase = computed(() => form.treasurer_user_id !== 'custom');

const resolvedPreviewTreasurerName = computed(() => {
  if (form.treasurer_user_id === 'custom') {
    return form.treasurer_name?.trim() || 'Nama Penandatangan';
  }
  if (form.treasurer_user_id === 'auto') {
    return props.config?.treasurer_auto_user_name || autoCommitteeUser.value?.name || form.treasurer_name || 'Bendahara Panitia';
  }
  const matched = props.committeeUsers.find((u) => String(u.id) === String(form.treasurer_user_id));
  return matched ? matched.name : (form.treasurer_name || 'Bendahara Panitia');
});

watch(() => form.treasurer_user_id, (val) => {
  if (val === 'auto') {
    form.treasurer_name = props.config?.treasurer_auto_user_name || autoCommitteeUser.value?.name || '';
  } else if (val !== 'custom') {
    const matched = props.committeeUsers.find((u) => String(u.id) === String(val));
    if (matched) {
      form.treasurer_name = matched.name;
    }
  }
});

const treasurerRolePresets = [
  'Bendahara Pelaksana',
  'Bendahara Panitia',
  'Bendahara Umum',
  'Koordinator Keuangan',
  'Ketua Panitia',
  'Sekretaris Pelaksana',
];

function applyDynamicPlaceholders(text) {
  return String(text || '')
    .replaceAll('{nama_sekolah}', dbSchoolName.value)
    .replaceAll('{nama_event}', dbEventName.value)
    .replaceAll('{edisi}', dbEventEdition.value)
    .replaceAll('{tahun}', dbEventYear.value);
}

const resolvedPreviewSubrole = computed(() => applyDynamicPlaceholders(form.treasurer_subrole));
const resolvedPreviewFooterNote = computed(() => {
  const raw = form.footer_note?.trim() || 'Dokumen ini diterbitkan secara sah dan otomatis oleh Sistem Informasi {nama_event} — {nama_sekolah}.';
  return applyDynamicPlaceholders(raw);
});

function insertFooterToken(token) {
  const cur = form.footer_note || '';
  form.footer_note = cur ? `${cur} ${token}` : token;
}

// Theme options for CustomSelect (Rule 1)
const themeOptions = [
  { value: 'formal', label: 'Tema Formal (Klasik KOP Surat Kedinasan & Garis Ganda)' },
  { value: 'business', label: 'Tema Bisnis (Modern Corporate & Elegan)' },
];

const themeModeOptions = [
  { value: 'locked', label: '🔒 Tetapkan & Kunci Tema (Direkomendasikan - Seragam)' },
  { value: 'free', label: '🔓 Bebas Dipilih (Pengguna Dapat Mengganti Tema Saat Cetak)' },
];

const stampTypeOptions = [
  { value: 'custom', label: '🔘 Stempel Kustom (Cap Resmi Panitia / Lembaga)' },
  { value: 'qrcode', label: '🛡️ QR Code Terverifikasi (Segel Digital Resmi)' },
];

// Interactive Preview Theme state
const previewTheme = ref(invSessionRestored.previewTheme ? normalizeThemeValue(invSessionRestored.previewTheme) : normalizeThemeValue(props.config.theme || 'formal'));
watch(() => form.theme, (newVal) => {
  if (newVal) previewTheme.value = normalizeThemeValue(newVal);
});

// Color Presets for Vector Digital Stamp
const stampColorPresets = [
  { name: 'Biru Resmi (Default)', hex: '#2563eb' },
  { name: 'Biru Tua Formal', hex: '#1d4ed8' },
  { name: 'Biru Navy', hex: '#1e3a8a' },
  { name: 'Hijau Emerald', hex: '#059669' },
  { name: 'Merah Resmi', hex: '#dc2626' },
  { name: 'Ungu Elegan', hex: '#7c3aed' },
];

// File input handlers
function onLogoLeftSelect(e) {
  const file = e.target.files?.[0];
  if (!file) return;
  if (file.size > 2 * 1024 * 1024) {
    error('Ukuran logo kiri maksimal 2MB.');
    return;
  }
  form.logo_left_file = file;
  previewLogoLeft.value = URL.createObjectURL(file);
}

function onLogoRightSelect(e) {
  const file = e.target.files?.[0];
  if (!file) return;
  if (file.size > 2 * 1024 * 1024) {
    error('Ukuran logo kanan maksimal 2MB.');
    return;
  }
  form.logo_right_file = file;
  previewLogoRight.value = URL.createObjectURL(file);
}

function onStampImageSelect(e) {
  const file = e.target.files?.[0];
  if (!file) return;
  if (file.size > 2 * 1024 * 1024) {
    error('Ukuran gambar stempel maksimal 2MB.');
    return;
  }
  form.stamp_image_file = file;
  form.remove_stamp_image = false;
  previewStampImage.value = URL.createObjectURL(file);
}

function removeStampImage() {
  form.stamp_image_file = null;
  form.remove_stamp_image = true;
  previewStampImage.value = '';
}

function onSignatureImageSelect(e) {
  const file = e.target.files?.[0];
  if (!file) return;
  if (file.size > 2 * 1024 * 1024) {
    error('Ukuran tanda tangan maksimal 2MB.');
    return;
  }
  form.signature_image_file = file;
  form.remove_signature_image = false;
  previewSignatureImage.value = URL.createObjectURL(file);
}

function removeSignatureImage() {
  form.signature_image_file = null;
  form.remove_signature_image = true;
  previewSignatureImage.value = '';
}

// Active Tab in configuration card
const activeConfigTab = ref(invSessionRestored.activeConfigTab || 'theme');

bindInvWatchers({
  activeConfigTab,
  previewTheme,
});

// Submit Form
function submitCustomization() {
  isSaving.value = true;
  form.post('/admin/pengaturan/kop-invoice', {
    preserveScroll: true,
    forceFormData: true,
    onSuccess: () => {
      isSaving.value = false;
      success('Konfigurasi Tema, KOP Surat, Logo, dan Stempel Invoice resmi berhasil disimpan!', 'Tersimpan');
    },
    onError: (errs) => {
      isSaving.value = false;
      error(Object.values(errs)[0] || 'Gagal menyimpan penyesuaian invoice.', 'Peringatan');
    }
  });
}

// Reset Configuration
function confirmReset() {
  isResetModalOpen.value = true;
}

function executeReset() {
  isResetting.value = true;
  router.post('/admin/pengaturan/kop-invoice/reset', {}, {
    preserveScroll: true,
    onSuccess: () => {
      isResetting.value = false;
      isResetModalOpen.value = false;
      success('Konfigurasi KOP Surat, Logo, Tema, dan Stempel berhasil dikembalikan ke standar awal!', 'Direset');
      window.location.reload();
    },
    onError: () => {
      isResetting.value = false;
      error('Gagal mengembalikan konfigurasi ke standar awal.');
    }
  });
}

// Today formatted in Indonesian dd/mm/yyyy & 24h HH:mm (Rule 4)
const todayFormatted = computed(() => {
  const d = new Date();
  const day = String(d.getDate()).padStart(2, '0');
  const month = String(d.getMonth() + 1).padStart(2, '0');
  const year = d.getFullYear();
  return `${day}/${month}/${year}`;
});

const nowTimeFormatted = computed(() => {
  const d = new Date();
  const hh = String(d.getHours()).padStart(2, '0');
  const mm = String(d.getMinutes()).padStart(2, '0');
  return `${hh}:${mm}`;
});
</script>

<template>
  <Head title="Kustomisasi Tema, KOP & Stempel Invoice | Pengaturan Sistem" />

  <VelzonLayout>
    <div class="container-fluid">
      <!-- Page Header & Breadcrumb -->
      <div class="row mb-3">
        <div class="col-12">
          <div class="page-title-box d-sm-flex align-items-center justify-content-between bg-transparent">
            <div>
              <h4 class="mb-1 fw-bold text-dark-emphasis d-flex align-items-center gap-2">
                <i class="ri-file-paper-2-line text-primary fs-22"></i>
                Kustomisasi Tema &amp; KOP Invoice Resmi
              </h4>
              <p class="text-muted fs-12 mb-0">
                Pilih tema desain (Formal atau Bisnis), atur identitas lembaga, logo resmi ganda, stempel panitia, dan penandatangan pada cetakan Nota &amp; Kwitansi.
              </p>
            </div>
            <div class="d-flex align-items-center gap-2 mt-2 mt-sm-0">
              <a 
                :href="`/admin/invoice/${sampleId}?theme=${previewTheme}`" 
                target="_blank" 
                class="btn btn-sm btn-outline-info d-flex align-items-center gap-1 shadow-sm px-3"
                v-tooltip="'Buka contoh cetak invoice di tab baru'"
              >
                <i class="ri-printer-line"></i>
                <span>Lihat Cetak Invoice</span>
              </a>
              <button 
                type="button" 
                class="btn btn-sm btn-outline-danger d-flex align-items-center gap-1 shadow-sm px-3"
                @click="confirmReset"
                :disabled="isResetting || isSaving"
              >
                <i class="ri-refresh-line"></i>
                <span>Reset Standar Awal</span>
              </button>
              <button 
                type="button" 
                class="btn btn-sm btn-primary d-flex align-items-center gap-1 shadow-sm px-3 fw-semibold"
                @click="submitCustomization"
                :disabled="isSaving || isResetting"
              >
                <i v-if="isSaving" class="ri-loader-4-line ri-spin"></i>
                <i v-else class="ri-save-line"></i>
                <span>{{ isSaving ? 'Menyimpan...' : 'Simpan Perubahan' }}</span>
              </button>
            </div>
          </div>
        </div>
      </div>

      <!-- Navigation Submenu Tabs -->
      <div class="row mb-3">
        <div class="col-12">
          <div class="card border-0 shadow-sm rounded-4">
            <div class="card-body p-2 d-flex flex-wrap align-items-center justify-content-between gap-2">
              <ul class="nav nav-pills gap-2 flex-grow-1" role="tablist">
                <li class="nav-item">
                  <Link
                    href="/admin/pengaturan/profil-sekolah"
                    class="nav-link px-3 py-2 d-flex align-items-center gap-2 rounded-pill text-muted fw-semibold fs-13 hover:text-white"
                  >
                    <i class="ri-building-line text-primary"></i>
                    <span>Profil Sekolah</span>
                  </Link>
                </li>
                <li class="nav-item">
                  <Link
                    href="/admin/pengaturan/mode-perawatan"
                    class="nav-link px-3 py-2 d-flex align-items-center gap-2 rounded-pill text-muted fw-semibold fs-13 hover:text-white"
                  >
                    <i class="ri-tools-line text-warning"></i>
                    <span>Mode Perawatan</span>
                  </Link>
                </li>
                <li class="nav-item">
                  <Link
                    href="/admin/pengaturan/seo-og"
                    class="nav-link px-3 py-2 d-flex align-items-center gap-2 rounded-pill text-muted fw-semibold fs-13 hover:text-white"
                  >
                    <i class="ri-search-eye-line text-info"></i>
                    <span>SEO &amp; Open Graph</span>
                  </Link>
                </li>
                <li class="nav-item">
                  <Link
                    href="/admin/pengaturan/wa-gateway"
                    class="nav-link px-3 py-2 d-flex align-items-center gap-2 rounded-pill text-muted fw-semibold fs-13 hover:text-white"
                  >
                    <i class="ri-whatsapp-line text-success"></i>
                    <span>WA Gateway</span>
                  </Link>
                </li>
                <li class="nav-item">
                  <Link
                    href="/admin/pengaturan/kebijakan-pendaftaran"
                    class="nav-link px-3 py-2 d-flex align-items-center gap-2 rounded-pill text-muted fw-semibold fs-13 hover:text-white"
                  >
                    <i class="ri-user-settings-line text-primary"></i>
                    <span>Kebijakan Pendaftaran</span>
                  </Link>
                </li>
                <li class="nav-item">
                  <Link
                    href="/admin/pengaturan/login-admin"
                    class="nav-link px-3 py-2 d-flex align-items-center gap-2 rounded-pill text-muted fw-semibold fs-13 hover:text-white"
                  >
                    <i class="ri-image-edit-line text-info"></i>
                    <span>Login Panel Admin</span>
                  </Link>
                </li>
                <li class="nav-item">
                  <Link
                    href="/admin/pengaturan/sipresensi"
                    class="nav-link px-3 py-2 d-flex align-items-center gap-2 rounded-pill text-muted fw-semibold fs-13 hover:text-white"
                  >
                    <i class="ri-shield-keyhole-line text-success"></i>
                    <span>API Sipresensi</span>
                  </Link>
                </li>
                <li class="nav-item">
                  <Link
                    href="/admin/pengaturan/backup"
                    class="nav-link px-3 py-2 d-flex align-items-center gap-2 rounded-pill text-muted fw-semibold fs-13 hover:text-white"
                  >
                    <i class="ri-save-3-line text-warning"></i>
                    <span>Cadangan</span>
                  </Link>
                </li>
                <li class="nav-item">
                  <Link
                    href="/admin/pengaturan/kop-invoice"
                    class="nav-link active px-3 py-2 d-flex align-items-center gap-2 rounded-pill fw-semibold fs-13"
                  >
                    <i class="ri-file-paper-2-line"></i>
                    <span>KOP &amp; Stempel Invoice</span>
                  </Link>
                </li>
              </ul>
            </div>
          </div>
        </div>
      </div>

      <!-- Main Layout: Form Controls (Left) + Real-time WYSIWYG Preview (Right) -->
      <div class="row g-4">
        <!-- LEFT COLUMN: SETTINGS TABS & INPUTS -->
        <div class="col-xl-6 col-lg-6">
          <div class="card border-0 shadow-sm rounded-4">
            <!-- Tabs Navigation -->
            <div class="card-header bg-transparent border-bottom p-3">
              <ul class="nav nav-tabs-custom card-header-tabs border-bottom-0 d-flex gap-2">
                <li class="nav-item">
                  <button 
                    type="button" 
                    class="nav-link py-2 px-3 fw-semibold fs-13 d-flex align-items-center gap-1.5"
                    :class="{ 'active text-primary': activeConfigTab === 'theme' }"
                    @click="activeConfigTab = 'theme'"
                  >
                    <i class="ri-palette-line"></i> Tema Desain
                  </button>
                </li>
                <li class="nav-item">
                  <button 
                    type="button" 
                    class="nav-link py-2 px-3 fw-semibold fs-13 d-flex align-items-center gap-1.5"
                    :class="{ 'active text-primary': activeConfigTab === 'kop' }"
                    @click="activeConfigTab = 'kop'"
                  >
                    <i class="ri-government-line"></i> KOP &amp; Logo
                  </button>
                </li>
                <li class="nav-item">
                  <button 
                    type="button" 
                    class="nav-link py-2 px-3 fw-semibold fs-13 d-flex align-items-center gap-1.5"
                    :class="{ 'active text-primary': activeConfigTab === 'stamp' }"
                    @click="activeConfigTab = 'stamp'"
                  >
                    <i class="ri-shield-check-line"></i> Stempel Panitia
                  </button>
                </li>
                <li class="nav-item">
                  <button 
                    type="button" 
                    class="nav-link py-2 px-3 fw-semibold fs-13 d-flex align-items-center gap-1.5"
                    :class="{ 'active text-primary': activeConfigTab === 'signature' }"
                    @click="activeConfigTab = 'signature'"
                  >
                    <i class="ri-quill-pen-line"></i> Tanda Tangan
                  </button>
                </li>
              </ul>
            </div>

            <div class="card-body p-3 p-md-4">
              <!-- TAB 0: TEMA DESAIN UI INVOICE -->
              <div v-show="activeConfigTab === 'theme'">
                <div class="mb-3">
                  <h6 class="fw-bold mb-1 text-dark-emphasis d-flex align-items-center gap-2">
                    <i class="ri-palette-line text-primary fs-18"></i>
                    Pilih Tema Tata Letak UI Dokumen
                  </h6>
                  <p class="text-muted fs-12 mb-3">
                    Pilih gaya visual standar yang digunakan saat mencetak Nota Tagihan dan Kwitansi Pembayaran Resmi.
                  </p>

                  <!-- Visual Selection Cards -->
                  <div class="row g-3 mb-4">
                    <!-- Tema Formal -->
                    <div class="col-sm-6">
                      <div 
                        class="p-3 rounded-3 border cursor-pointer transition-all position-relative h-100"
                        :class="form.theme === 'formal' ? 'border-primary bg-primary-subtle shadow-sm' : 'border-secondary-subtle bg-body hover:border-primary'"
                        @click="form.theme = 'formal'"
                      >
                        <div class="d-flex justify-content-between align-items-center mb-2">
                          <span class="badge bg-primary text-white px-2 py-1 fs-11">
                            <i class="ri-government-line me-1"></i> Standar Dinas
                          </span>
                          <i v-if="form.theme === 'formal'" class="ri-checkbox-circle-fill text-primary fs-18"></i>
                        </div>
                        <h6 class="fw-bold mb-1 text-dark-emphasis">Tema Formal</h6>
                        <p class="text-muted fs-11 mb-2">
                          Format resmi instansi madrasah/sekolah. Dilengkapi KOP lembaga terpusat, garis ganda resmi, dan tabel berbingkai tradisional.
                        </p>
                        <div class="p-2 rounded-2 bg-body border text-center fs-11 text-muted">
                          <i class="ri-file-text-line me-1 text-primary"></i> Cocok untuk Arsip Surat Lembaga
                        </div>
                      </div>
                    </div>

                    <!-- Tema Bisnis -->
                    <div class="col-sm-6">
                      <div 
                        class="p-3 rounded-3 border cursor-pointer transition-all position-relative h-100"
                        :class="form.theme === 'business' ? 'border-primary bg-primary-subtle shadow-sm' : 'border-secondary-subtle bg-body hover:border-primary'"
                        @click="form.theme = 'business'"
                      >
                        <div class="d-flex justify-content-between align-items-center mb-2">
                          <span class="badge bg-success text-white px-2 py-1 fs-11">
                            <i class="ri-briefcase-4-line me-1"></i> Modern Eksekutif
                          </span>
                          <i v-if="form.theme === 'business'" class="ri-checkbox-circle-fill text-primary fs-18"></i>
                        </div>
                        <h6 class="fw-bold mb-1 text-dark-emphasis">Tema Bisnis</h6>
                        <p class="text-muted fs-11 mb-2">
                          Format bisnis modern yang bersih &amp; elegan. Dilengkapi header nomor dokumen rapi, tipografi tabel halus, daftar delegasi terstruktur, dan tanpa cap lunas berlebih.
                        </p>
                        <div class="p-2 rounded-2 bg-body border text-center fs-11 text-muted">
                          <i class="ri-sparkling-line me-1 text-warning"></i> Tampilan Bisnis &amp; Bersih
                        </div>
                      </div>
                    </div>
                  </div>

                  <!-- Dropdown Pengatur Tema Sesuai Rule 1 (CustomSelect) -->
                  <div class="p-3 rounded-3 border bg-body-tertiary mb-4">
                    <label class="form-label fw-semibold fs-12 mb-1.5 text-dark-emphasis">
                      Opsi Pilihan Tema Utama:
                    </label>
                    <CustomSelect 
                      v-model="form.theme" 
                      :options="themeOptions"
                      prefix-icon="ri-layout-grid-line"
                      size="md"
                    />
                  </div>

                  <!-- Pengaturan Kebijakan Penggunaan / Penguncian Tema -->
                  <div class="pt-3 border-top">
                    <h6 class="fw-bold mb-1 text-dark-emphasis d-flex align-items-center gap-2">
                      <i class="ri-shield-keyhole-line text-warning fs-18"></i>
                      Kebijakan Pemilihan Tema Saat Cetak Dokumen
                    </h6>
                    <p class="text-muted fs-12 mb-3">
                      Tentukan apakah dokumen nota tagihan dan kwitansi resmi wajib dikunci dengan tema terpilih di atas, atau pengguna diperbolehkan memilih tema sendiri saat mencetak.
                    </p>

                    <!-- Visual Selection Cards untuk Kebijakan Tema -->
                    <div class="row g-3 mb-3">
                      <!-- Mode Terkunci -->
                      <div class="col-sm-6">
                        <div 
                          class="p-3 rounded-3 border cursor-pointer transition-all position-relative h-100"
                          :class="form.theme_mode === 'locked' ? 'border-success bg-success-subtle shadow-sm' : 'border-secondary-subtle bg-body hover:border-success'"
                          @click="form.theme_mode = 'locked'"
                        >
                          <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="badge bg-success text-white px-2 py-1 fs-11">
                              <i class="ri-lock-fill me-1"></i> Terkunci (Baku)
                            </span>
                            <i v-if="form.theme_mode === 'locked'" class="ri-checkbox-circle-fill text-success fs-18"></i>
                          </div>
                          <h6 class="fw-bold mb-1 text-dark-emphasis">Tetapkan &amp; Kunci Tema</h6>
                          <p class="text-muted fs-11 mb-2">
                            Seluruh nota tagihan dan kwitansi resmi mutlak menggunakan tema yang ditetapkan panitia. Tombol switcher di toolbar cetak disembunyikan agar dokumen seragam.
                          </p>
                          <div class="p-2 rounded-2 bg-body border text-center fs-11 text-success fw-semibold">
                            <i class="ri-shield-check-fill me-1"></i> Format Resmi Seragam
                          </div>
                        </div>
                      </div>

                      <!-- Mode Bebas -->
                      <div class="col-sm-6">
                        <div 
                          class="p-3 rounded-3 border cursor-pointer transition-all position-relative h-100"
                          :class="form.theme_mode === 'free' ? 'border-warning bg-warning-subtle shadow-sm' : 'border-secondary-subtle bg-body hover:border-warning'"
                          @click="form.theme_mode = 'free'"
                        >
                          <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="badge bg-warning text-dark px-2 py-1 fs-11 fw-semibold">
                              <i class="ri-lock-unlock-line me-1"></i> Bebas Dipilih
                            </span>
                            <i v-if="form.theme_mode === 'free'" class="ri-checkbox-circle-fill text-warning fs-18"></i>
                          </div>
                          <h6 class="fw-bold mb-1 text-dark-emphasis">Izinkan Pengguna Memilih</h6>
                          <p class="text-muted fs-11 mb-2">
                            Pengguna dan panitia diperbolehkan mengganti tema dokumen secara bebas melalui tombol di toolbar halaman cetak (Formal vs Bisnis).
                          </p>
                          <div class="p-2 rounded-2 bg-body border text-center fs-11 text-muted">
                            <i class="ri-cursor-line me-1 text-warning"></i> Tombol Switcher Aktif
                          </div>
                        </div>
                      </div>
                    </div>

                    <!-- Dropdown CustomSelect Kebijakan (Rule 1) -->
                    <div class="p-3 rounded-3 border bg-body-tertiary">
                      <label class="form-label fw-semibold fs-12 mb-1.5 text-dark-emphasis">
                        Status Penguncian Tema:
                      </label>
                      <CustomSelect 
                        v-model="form.theme_mode" 
                        :options="themeModeOptions"
                        prefix-icon="ri-shield-keyhole-line"
                        size="md"
                      />
                      <div class="mt-2.5 p-2 rounded-2 fs-11 d-flex align-items-center gap-2 inv-contrast-alert" :class="form.theme_mode === 'locked' ? 'inv-contrast-success' : 'inv-contrast-warning'">
                        <i :class="form.theme_mode === 'locked' ? 'ri-lock-2-fill fs-14' : 'ri-information-line fs-14'"></i>
                        <span v-if="form.theme_mode === 'locked'">
                          <strong>Status Terkunci:</strong> Seluruh pendaftar dan panitia akan otomatis mencetak menggunakan <strong>Tema {{ form.theme === 'business' ? 'Bisnis' : 'Formal' }}</strong> tanpa opsi pengubah tema.
                        </span>
                        <span v-else>
                          <strong>Status Bebas:</strong> Pengguna dapat memilih antara Tema Formal dan Tema Bisnis saat membuka lembar cetak.
                        </span>
                      </div>
                    </div>
                  </div>
                </div>
              </div>

              <!-- TAB 1: KOP SURAT & LOGO RESMI -->
              <div v-show="activeConfigTab === 'kop'">
                <!-- Logo Configuration Section -->
                <div class="mb-4 p-3 rounded-3 border bg-body-tertiary">
                  <h6 class="fw-bold mb-3 d-flex align-items-center gap-2 text-dark-emphasis">
                    <i class="ri-image-2-line text-primary fs-16"></i>
                    Logo Resmi Dokumen (Kiri &amp; Kanan)
                  </h6>

                  <div class="row g-3">
                    <!-- Logo Kiri -->
                    <div class="col-sm-6">
                      <div class="p-3 bg-body rounded-3 border text-center">
                        <label class="form-label fw-semibold fs-12 mb-2 d-block text-dark-emphasis">Logo Kiri (Madrasah / Yayasan)</label>
                        <div class="d-flex justify-content-center align-items-center mb-2" style="height: 80px;">
                          <img :src="previewLogoLeft" alt="Preview Kiri" style="max-height: 72px; max-width: 100%; object-fit: contain;" />
                        </div>
                        <label class="btn btn-sm btn-outline-primary w-100 mb-1 cursor-pointer">
                          <i class="ri-upload-2-line me-1"></i> Unggah Logo Kiri
                          <input type="file" accept="image/*" class="d-none" @change="onLogoLeftSelect" />
                        </label>
                        <small class="text-muted fs-11 d-block">Maksimal 2MB (PNG / JPG / SVG)</small>
                      </div>
                    </div>

                    <!-- Logo Kanan -->
                    <div class="col-sm-6">
                      <div class="p-3 bg-body rounded-3 border text-center">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                          <label class="form-label fw-semibold fs-12 mb-0 text-dark-emphasis">Logo Kanan (Event / Panitia)</label>
                          <div class="form-check form-switch mb-0">
                            <input class="form-check-input cursor-pointer" type="checkbox" id="showLogoRightToggle" v-model="form.show_logo_right" />
                          </div>
                        </div>

                        <div class="d-flex justify-content-center align-items-center mb-2" style="height: 80px;">
                          <img v-if="form.show_logo_right" :src="previewLogoRight" alt="Preview Kanan" style="max-height: 72px; max-width: 100%; object-fit: contain;" />
                          <span v-else class="badge bg-secondary-subtle text-secondary px-2 py-1 fs-11">Dinonaktifkan</span>
                        </div>

                        <label class="btn btn-sm btn-outline-primary w-100 mb-1 cursor-pointer" :class="{ 'disabled opacity-50': !form.show_logo_right }">
                          <i class="ri-upload-2-line me-1"></i> Unggah Logo Kanan
                          <input type="file" accept="image/*" class="d-none" :disabled="!form.show_logo_right" @change="onLogoRightSelect" />
                        </label>
                        <small class="text-muted fs-11 d-block">Maksimal 2MB (PNG / JPG / SVG)</small>
                      </div>
                    </div>
                  </div>

                  <!-- Slider Ukuran Logo -->
                  <div class="mt-3 pt-3 border-top">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                      <label class="form-label fs-12 fw-semibold mb-0 text-dark-emphasis">Tinggi / Ukuran Logo KOP</label>
                      <span class="badge bg-primary-subtle text-primary fw-bold font-monospace">{{ form.logo_size }} px</span>
                    </div>
                    <input 
                      type="range" 
                      class="form-range" 
                      min="48" 
                      max="110" 
                      step="2" 
                      v-model.number="form.logo_size" 
                    />
                    <div class="d-flex justify-content-between text-muted fs-11">
                      <span>48 px (Kompak)</span>
                      <span>68 px (Standar)</span>
                      <span>110 px (Besar)</span>
                    </div>
                  </div>
                </div>

                <!-- Teks KOP Surat -->
                <div class="alert alert-info py-2 px-3 fs-12 mb-3 border-0 bg-info-subtle text-info-emphasis rounded-3 d-flex align-items-center gap-2">
                  <i class="ri-information-line fs-16"></i>
                  <span>Seluruh baris teks KOP di bawah ini bersifat opsional. Jika dikosongkan, baris tersebut otomatis tidak akan ditampilkan.</span>
                </div>

                <div class="mb-3">
                  <label class="form-label fw-semibold fs-12 text-dark-emphasis">Baris 1: Nama Yayasan / Instansi Pembina</label>
                  <input type="text" class="form-control" v-model="form.kop_foundation" placeholder="Contoh: YAYASAN PONDOK PESANTREN WAHID HASYIM" />
                </div>

                <div class="mb-3">
                  <label class="form-label fw-semibold fs-12 text-dark-emphasis">Baris 2: Nama Panitia Pelaksana</label>
                  <input type="text" class="form-control" v-model="form.kop_committee" placeholder="Contoh: PANITIA PELAKSANA SEMARAK ALIYAH XIV TAHUN 2026" />
                </div>

                <div class="mb-3">
                  <label class="form-label fw-semibold fs-12 text-dark-emphasis">Baris 3: Nama Madrasah / Sekolah (Utama)</label>
                  <input type="text" class="form-control fw-bold" v-model="form.kop_school" placeholder="Contoh: MADRASAH ALIYAH UNGGULAN WAHID HASYIM BALUNG" />
                </div>

                <div class="mb-3">
                  <label class="form-label fw-semibold fs-12 text-dark-emphasis">Baris 4: Status Akreditasi, NSM, &amp; NPSN</label>
                  <input type="text" class="form-control" v-model="form.kop_accreditation" placeholder="Contoh: STATUS TERAKREDITASI 'A' • NSM: 131235090014 • NPSN: 69941846" />
                </div>

                <div class="mb-3">
                  <label class="form-label fw-semibold fs-12 text-dark-emphasis">Baris 5: Alamat Lembaga</label>
                  <input type="text" class="form-control" v-model="form.kop_address" placeholder="Contoh: Jl. Balung - Tutul No. 09 Balung Kidul, Kec. Balung, Jember" />
                </div>

                <div class="mb-3">
                  <label class="form-label fw-semibold fs-12 text-dark-emphasis">Baris 6: Kontak, Website, &amp; Email</label>
                  <input type="text" class="form-control" v-model="form.kop_contact" placeholder="Contoh: Website: semarak.ma-wh.sch.id • Hotline WA: 0838 5007 0767" />
                </div>
              </div>

              <!-- TAB 2: STEMPEL RESMI PANITIA -->
              <div v-show="activeConfigTab === 'stamp'">
                <div class="mb-4 p-3 rounded-3 border bg-body-tertiary">
                  <h6 class="fw-bold mb-1 text-dark-emphasis d-flex align-items-center gap-2">
                    <i class="ri-shield-check-line text-primary fs-18"></i>
                    Penetapan Tipe Stempel Dokumen
                  </h6>
                  <p class="text-muted fs-12 mb-3">
                    Pilih apakah dokumen nota tagihan dan kwitansi resmi menggunakan stempel cap panitia (kustom) atau segel digital QR Code terverifikasi.
                  </p>

                  <!-- Visual Selection Cards: Stempel Kustom vs QR Code Terverifikasi -->
                  <div class="row g-3 mb-3">
                    <!-- Opsi 1: Stempel Kustom -->
                    <div class="col-sm-6">
                      <div 
                        class="p-3 rounded-3 border cursor-pointer transition-all position-relative h-100"
                        :class="form.stamp_type === 'custom' ? 'border-primary bg-primary-subtle shadow-sm' : 'border-secondary-subtle bg-body hover:border-primary'"
                        @click="form.stamp_type = 'custom'"
                      >
                        <div class="d-flex justify-content-between align-items-center mb-2">
                          <span class="badge bg-primary text-white px-2 py-1 fs-11">
                            <i class="ri-shield-star-line me-1"></i> Cap Resmi Lembaga
                          </span>
                          <i v-if="form.stamp_type === 'custom'" class="ri-checkbox-circle-fill text-primary fs-18"></i>
                        </div>
                        <h6 class="fw-bold mb-1 text-dark-emphasis">Stempel Kustom (Cap Panitia)</h6>
                        <p class="text-muted fs-11 mb-2">
                          Cap stempel lingkaran tradisional resmi panitia/madrasah. Dapat berupa vektor digital otomatis atau berkas cap basah PNG transparan.
                        </p>
                        <div class="p-2 rounded-2 bg-body border text-center fs-11 text-muted">
                          <i class="ri-checkbox-circle-line me-1 text-primary"></i> Format Cap Stempel Klasik
                        </div>
                      </div>
                    </div>

                    <!-- Opsi 2: QR Code Terverifikasi -->
                    <div class="col-sm-6">
                      <div 
                        class="p-3 rounded-3 border cursor-pointer transition-all position-relative h-100"
                        :class="form.stamp_type === 'qrcode' ? 'border-success bg-success-subtle shadow-sm' : 'border-secondary-subtle bg-body hover:border-success'"
                        @click="form.stamp_type = 'qrcode'"
                      >
                        <div class="d-flex justify-content-between align-items-center mb-2">
                          <span class="badge bg-success text-white px-2 py-1 fs-11">
                            <i class="ri-qr-code-line me-1"></i> Segel Digital Valid
                          </span>
                          <i v-if="form.stamp_type === 'qrcode'" class="ri-checkbox-circle-fill text-success fs-18"></i>
                        </div>
                        <h6 class="fw-bold mb-1 text-dark-emphasis">QR Code Terverifikasi</h6>
                        <p class="text-muted fs-11 mb-2">
                          Segel stempel digital modern bersertifikat sistem. Dilengkapi QR Code dinamis yang dapat dipindai untuk memvalidasi keabsahan dokumen ke portal.
                        </p>
                        <div class="p-2 rounded-2 bg-body border text-center fs-11 text-success fw-semibold">
                          <i class="ri-shield-check-fill me-1"></i> Otentikasi Digital Instan
                        </div>
                      </div>
                    </div>
                  </div>

                  <!-- Dropdown CustomSelect Tipe Stempel (Rule 1) -->
                  <div class="p-3 rounded-3 border bg-body mb-3">
                    <label class="form-label fw-semibold fs-12 mb-1.5 text-dark-emphasis">
                      Pilihan Tipe Stempel Utama:
                    </label>
                    <CustomSelect 
                      v-model="form.stamp_type" 
                      :options="stampTypeOptions"
                      prefix-icon="ri-shield-check-line"
                      size="md"
                    />
                  </div>

                  <!-- KONTROL 1: JIKA MEMILIH STEMPEL KUSTOM -->
                  <div v-if="form.stamp_type === 'custom'" class="pt-3 border-top">
                    <h6 class="fw-bold mb-2.5 text-dark-emphasis fs-13 d-flex align-items-center gap-1.5">
                      <i class="ri-settings-3-line text-primary"></i>
                      Pengaturan Stempel Cap Kustom
                    </h6>

                    <div class="d-flex gap-3 mb-3">
                      <div class="form-check">
                        <input class="form-check-input cursor-pointer" type="radio" id="stampModeDigital" value="digital" v-model="form.stamp_mode" />
                        <label class="form-check-label cursor-pointer fw-semibold text-dark-emphasis" for="stampModeDigital">
                          Stempel Vektor Digital (Otomatis &amp; Rapi)
                        </label>
                      </div>
                      <div class="form-check">
                        <input class="form-check-input cursor-pointer" type="radio" id="stampModeImage" value="image" v-model="form.stamp_mode" />
                        <label class="form-check-label cursor-pointer fw-semibold text-dark-emphasis" for="stampModeImage">
                          Unggah Gambar Cap Basah (PNG Transparan)
                        </label>
                      </div>
                    </div>

                    <!-- MODE 1A: DIGITAL VECTOR STAMP -->
                    <div v-if="form.stamp_mode === 'digital'" class="p-3 bg-body rounded-3 border">
                      <div class="row g-3">
                        <div class="col-sm-6">
                          <label class="form-label fw-semibold fs-12 text-dark-emphasis">Teks Lingkar Atas</label>
                          <input type="text" class="form-control" v-model="form.stamp_top_text" placeholder="SEMARAK ALIYAH XIV" />
                        </div>
                        <div class="col-sm-6">
                          <label class="form-label fw-semibold fs-12 text-dark-emphasis">Teks Lingkar Bawah</label>
                          <input type="text" class="form-control" v-model="form.stamp_bottom_text" placeholder="MA WAHID HASYIM" />
                        </div>
                        <div class="col-sm-6">
                          <label class="form-label fw-semibold fs-12 text-dark-emphasis">Simbol / Ikon Tengah</label>
                          <input type="text" class="form-control" v-model="form.stamp_center_text" placeholder="★" />
                        </div>
                        <div class="col-sm-6">
                          <label class="form-label fw-semibold fs-12 text-dark-emphasis">Warna Tinta Stempel</label>
                          <div class="d-flex align-items-center gap-2">
                            <input type="color" class="form-control form-control-color p-1" v-model="form.stamp_color" style="width: 44px; height: 38px;" />
                            <input type="text" class="form-control font-monospace" v-model="form.stamp_color" style="max-width: 120px;" />
                          </div>
                        </div>
                      </div>

                      <!-- Preset Warna -->
                      <div class="mt-3 pt-3 border-top">
                        <label class="form-label fw-semibold fs-11 text-dark-emphasis mb-2 d-block">Pilihan Preset Warna Resmi:</label>
                        <div class="d-flex flex-wrap gap-2">
                          <button 
                            v-for="color in stampColorPresets" 
                            :key="color.hex"
                            type="button" 
                            class="btn btn-sm btn-outline-secondary d-flex align-items-center gap-1.5 py-1 px-2.5 fs-11"
                            :class="{ 'border-primary bg-primary-subtle text-primary fw-bold': form.stamp_color === color.hex }"
                            @click="form.stamp_color = color.hex"
                          >
                            <span class="rounded-circle d-inline-block" :style="{ width: '12px', height: '12px', backgroundColor: color.hex }"></span>
                            <span>{{ color.name }}</span>
                          </button>
                        </div>
                      </div>

                      <!-- Sudut Kemiringan / Rotasi Stempel -->
                      <div class="mt-3 pt-3 border-top">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                          <label class="form-label fs-12 fw-semibold mb-0 text-dark-emphasis">Sudut Kemiringan Stempel (Rotasi Alami)</label>
                          <span class="badge bg-secondary-subtle text-secondary font-monospace">{{ form.stamp_rotation }}°</span>
                        </div>
                        <input type="range" class="form-range" min="-25" max="25" step="1" v-model.number="form.stamp_rotation" />
                      </div>
                    </div>

                    <!-- MODE 1B: UPLOAD IMAGE STAMP -->
                    <div v-else class="p-3 bg-body rounded-3 border">
                      <label class="form-label fw-semibold fs-12 mb-2 d-block text-dark-emphasis">Unggah Berkas Stempel Asli (Format PNG Transparan)</label>
                      <div class="d-flex align-items-center gap-3 mb-2">
                        <div v-if="previewStampImage" class="p-2 border rounded-3 bg-body-tertiary text-center" style="width: 90px; height: 90px;">
                          <img :src="previewStampImage" alt="Stempel" style="max-height: 100%; max-width: 100%; object-fit: contain;" />
                        </div>
                        <div v-else class="p-2 border rounded-3 bg-body-tertiary d-flex align-items-center justify-content-center text-muted" style="width: 90px; height: 90px; font-size: 11px;">
                          Belum Ada
                        </div>
                        <div>
                          <label class="btn btn-sm btn-outline-primary mb-1 cursor-pointer">
                            <i class="ri-upload-2-line me-1"></i> Pilih Berkas PNG Stempel
                            <input type="file" accept="image/png,image/webp" class="d-none" @change="onStampImageSelect" />
                          </label>
                          <small class="text-muted fs-11 d-block">Gunakan PNG berlatar transparan dengan resolusi tajam (Maks. 2MB)</small>
                        </div>
                      </div>
                      <button 
                        v-if="previewStampImage" 
                        type="button" 
                        class="btn btn-sm btn-outline-danger" 
                        @click="removeStampImage"
                      >
                        <i class="ri-delete-bin-line me-1"></i> Hapus Stempel Gambar
                      </button>
                    </div>
                  </div>

                  <!-- KONTROL 2: JIKA MEMILIH QR CODE TERVERIFIKASI -->
                  <div v-else class="p-3.5 bg-body rounded-3 border">
                    <div class="d-flex align-items-center gap-2 mb-2 text-success fw-bold fs-13">
                      <i class="ri-checkbox-circle-fill fs-18"></i>
                      <span>Segel Digital QR Code Otentikasi Terverifikasi Aktif</span>
                    </div>
                    <p class="text-muted fs-12 mb-3">
                      Saat mencetak nota atau kwitansi, sistem akan otomatis menghasilkan stempel segel digital dengan QR Code unik. Pemindaian QR Code ini akan langsung membuka halaman validasi resmi sistem untuk memverifikasi keaslian transaksi pembayaran.
                    </p>

                    <div class="mb-3">
                      <label class="form-label fw-semibold fs-12 text-dark-emphasis">Teks Instansi / Penyelenggara pada Segel QR</label>
                      <input type="text" class="form-control" v-model="form.stamp_top_text" placeholder="SEMARAK ALIYAH XIV" />
                      <small class="text-muted fs-11 mt-1 d-block">Teks ini akan tertera sebagai identitas resmi di samping QR Code otentikasi.</small>
                    </div>

                    <div class="p-2.5 rounded-2 bg-success-subtle border border-success-subtle d-flex align-items-center gap-2 fs-12 text-success-emphasis mb-2">
                      <i class="ri-shield-keyhole-line fs-16 flex-shrink-0"></i>
                      <span>Segel digital QR Code ini terhubung langsung dengan ID registrasi dan kode unik dokumen secara aman.</span>
                    </div>

                    <div class="p-2 rounded-2 bg-body border d-flex align-items-center gap-2 fs-11 text-muted">
                      <i class="ri-check-double-line text-success fs-14"></i>
                      <span>Format segel digital otomatis ditampilkan tegak lurus (0° rotasi) dan bertindak sebagai TTD &amp; segel digital resmi tanpa menutupi teks dokumen.</span>
                    </div>
                  </div>
                </div>
              </div>

              <!-- TAB 3: TANDA TANGAN & CATATAN KAKI -->
              <div v-show="activeConfigTab === 'signature'">
                <!-- Pemilih Penandatangan Terhubung Database Panitia -->
                <div class="mb-3 p-3 rounded-3 border bg-body-tertiary">
                  <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                    <h6 class="fw-bold mb-0 d-flex align-items-center gap-2 text-dark-emphasis fs-13">
                      <i class="ri-user-star-line text-primary fs-16"></i>
                      Penandatangan Resmi (Sinkronisasi Database Panitia)
                    </h6>
                    <span
                      class="badge inv-contrast-badge fs-10.5 px-2 py-1 rounded-pill"
                      :class="isSyncedFromDatabase ? 'inv-contrast-success' : 'inv-contrast-warning'"
                    >
                      <i :class="isSyncedFromDatabase ? 'ri-database-2-line me-1' : 'ri-edit-line me-1'"></i>
                      {{ isSyncedFromDatabase ? 'Sinkron Database Panitia' : 'Input Manual Kustom' }}
                    </span>
                  </div>
                  <p class="text-muted fs-11 mb-2.5">
                    Pilih akun panitia dari database agar nama penandatangan selalu akurat sesuai data pengguna, atau pilih mode <strong>Input Manual</strong> untuk mengetik bebas.
                  </p>
                  <CustomSelect
                    v-model="form.treasurer_user_id"
                    :options="treasurerUserOptions"
                    prefix-icon="ri-team-line"
                    placeholder="Pilih Panitia dari Database..."
                    size="md"
                  />
                </div>

                <div class="row g-3 mb-3">
                  <div class="col-sm-6">
                    <label class="form-label fw-semibold fs-12 text-dark-emphasis">Kota Penerbitan</label>
                    <input type="text" class="form-control" v-model="form.sig_city" placeholder="Balung - Jember" />
                  </div>
                  <div class="col-sm-6">
                    <div class="d-flex align-items-center justify-content-between mb-1">
                      <label class="form-label fw-semibold fs-12 text-dark-emphasis mb-0">Nama Penandatangan</label>
                      <button
                        v-if="isSyncedFromDatabase"
                        type="button"
                        class="btn btn-link btn-sm p-0 fs-11 text-decoration-none"
                        @click="form.treasurer_user_id = 'custom'"
                      >
                        Ubah Manual
                      </button>
                    </div>
                    <input
                      v-if="!isSyncedFromDatabase"
                      type="text"
                      class="form-control"
                      v-model="form.treasurer_name"
                      placeholder="Masukkan nama lengkap penandatangan..."
                    />
                    <input
                      v-else
                      type="text"
                      class="form-control bg-body-secondary text-dark-emphasis fw-semibold"
                      :value="resolvedPreviewTreasurerName"
                      readonly
                    />
                  </div>
                  <div class="col-12">
                    <label class="form-label fw-semibold fs-12 text-dark-emphasis">
                      Jabatan / Label Penandatangan <span class="text-danger">*</span>
                    </label>
                    <input
                      type="text"
                      class="form-control"
                      v-model="form.treasurer_role"
                      placeholder="Contoh: Bendahara Pelaksana, Bendahara Panitia, Koordinator Keuangan"
                    />
                    <div class="d-flex flex-wrap gap-1.5 mt-2">
                      <button
                        v-for="preset in treasurerRolePresets"
                        :key="preset"
                        type="button"
                        class="btn btn-xs rounded-pill px-2.5 py-0.5 fs-10.5 inv-preset-pill"
                        :class="form.treasurer_role === preset ? 'inv-preset-pill-active' : ''"
                        @click="form.treasurer_role = preset"
                      >
                        {{ preset }}
                      </button>
                    </div>
                  </div>
                  <div class="col-12">
                    <label class="form-label fw-semibold fs-12 text-dark-emphasis">Sub-Jabatan / Lembaga Pelaksana</label>
                    <input
                      type="text"
                      class="form-control"
                      v-model="form.treasurer_subrole"
                      placeholder="Panitia Pelaksana {nama_event}"
                    />
                    <small class="text-muted fs-11 d-block mt-1">
                      Mendukung tag dinamis <code>{nama_event}</code> dan <code>{nama_sekolah}</code> yang otomatis mengikuti database Profil Sekolah.
                    </small>
                  </div>
                </div>

                <!-- Tanda Tangan Basah Scan (Opsional) -->
                <div class="mb-4 p-3 rounded-3 border bg-body-tertiary">
                  <h6 class="fw-bold mb-2 d-flex align-items-center gap-2 text-dark-emphasis">
                    <i class="ri-quill-pen-line text-primary fs-16"></i>
                    Unggah Scan Tanda Tangan Digital (Opsional)
                  </h6>
                  <p class="text-muted fs-11 mb-3">
                    Jika diunggah, tanda tangan ini akan ditampilkan secara otomatis di atas nama penandatangan pada nota invoice dan kwitansi.
                  </p>
                  <div class="d-flex align-items-center gap-3 mb-2">
                    <div v-if="previewSignatureImage" class="p-2 border rounded-3 bg-body text-center" style="width: 120px; height: 60px;">
                      <img :src="previewSignatureImage" alt="Signature" style="max-height: 100%; max-width: 100%; object-fit: contain;" />
                    </div>
                    <div v-else class="p-2 border rounded-3 bg-body d-flex align-items-center justify-content-center text-muted" style="width: 120px; height: 60px; font-size: 11px;">
                      Tanpa TTD
                    </div>
                    <div>
                      <label class="btn btn-sm btn-outline-primary mb-1 cursor-pointer">
                        <i class="ri-upload-2-line me-1"></i> Unggah Gambar Tanda Tangan
                        <input type="file" accept="image/png,image/webp" class="d-none" @change="onSignatureImageSelect" />
                      </label>
                      <small class="text-muted fs-11 d-block">Format PNG transparan (Maks. 2MB)</small>
                    </div>
                  </div>
                  <button 
                    v-if="previewSignatureImage" 
                    type="button" 
                    class="btn btn-sm btn-outline-danger" 
                    @click="removeSignatureImage"
                  >
                    <i class="ri-delete-bin-line me-1"></i> Hapus
                  </button>
                </div>

                <!-- Catatan Kaki Dokumen -->
                <div class="mb-3">
                  <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-1">
                    <label class="form-label fw-semibold fs-12 text-dark-emphasis mb-0">Teks Catatan Kaki / Footnote Resmi</label>
                    <div class="d-flex align-items-center gap-1">
                      <button
                        type="button"
                        class="btn btn-xs btn-outline-secondary rounded-pill px-2 py-0 fs-10 font-monospace"
                        v-tooltip="'Sisipkan nama sekolah aktif dari database Profil Sekolah'"
                        @click="insertFooterToken('{nama_sekolah}')"
                      >
                        + {nama_sekolah}
                      </button>
                      <button
                        type="button"
                        class="btn btn-xs btn-outline-secondary rounded-pill px-2 py-0 fs-10 font-monospace"
                        v-tooltip="'Sisipkan nama event aktif dari database'"
                        @click="insertFooterToken('{nama_event}')"
                      >
                        + {nama_event}
                      </button>
                    </div>
                  </div>
                  <textarea class="form-control" rows="2" v-model="form.footer_note" placeholder="Dokumen ini diterbitkan secara sah dan otomatis oleh Sistem Informasi {nama_event} — {nama_sekolah}."></textarea>
                  <small class="text-muted fs-11 d-block mt-1">
                    Nama Sekolah di Database saat ini: <strong class="text-dark-emphasis">{{ dbSchoolName }}</strong>
                  </small>
                </div>
              </div>
            </div>

            <!-- Card Footer: Save & Shortcut Actions -->
            <div class="card-footer bg-transparent border-top p-3 d-flex justify-content-between align-items-center">
              <span class="text-muted fs-12">
                <i class="ri-information-line me-1 text-primary"></i> Perubahan berlaku untuk semua cetakan Kwitansi &amp; Nota Invoice.
              </span>
              <button 
                type="button" 
                class="btn btn-primary d-flex align-items-center gap-1.5 px-4 fw-semibold"
                @click="submitCustomization"
                :disabled="isSaving || isResetting"
              >
                <i v-if="isSaving" class="ri-loader-4-line ri-spin"></i>
                <i v-else class="ri-check-line"></i>
                <span>{{ isSaving ? 'Menyimpan...' : 'Terapkan &amp; Simpan' }}</span>
              </button>
            </div>
          </div>
        </div>

        <!-- RIGHT COLUMN: REAL-TIME WYSIWYG PREVIEW SHEET -->
        <div class="col-xl-6 col-lg-6">
          <div class="card border-0 shadow-sm rounded-4 sticky-top" style="top: 80px; z-index: 10;">
            <div class="card-header bg-transparent border-bottom p-3 d-flex justify-content-between align-items-center">
              <div class="d-flex align-items-center gap-2">
                <div class="avatar-xs rounded-2 bg-success text-white d-flex align-items-center justify-content-center shadow-sm">
                  <i class="ri-eye-line fs-14"></i>
                </div>
                <div>
                  <h6 class="mb-0 fw-bold fs-13 text-dark-emphasis">Pratinjau Langsung (WYSIWYG)</h6>
                  <small class="text-muted fs-11">
                    Pratinjau: <strong>{{ previewTheme === 'formal' ? 'Tema Formal (Klasik)' : 'Tema Bisnis (Modern)' }}</strong>
                  </small>
                </div>
              </div>

              <!-- Preview Theme Toggle Switcher -->
              <div class="d-flex align-items-center gap-2">
                <div class="btn-group btn-group-sm" role="group">
                  <button 
                    type="button" 
                    class="btn btn-sm px-2.5 py-1 fs-11 fw-semibold"
                    :class="previewTheme === 'formal' ? 'btn-primary' : 'btn-outline-secondary'"
                    @click="previewTheme = 'formal'"
                  >
                    <i class="ri-government-line me-1"></i> Formal
                  </button>
                  <button 
                    type="button" 
                    class="btn btn-sm px-2.5 py-1 fs-11 fw-semibold"
                    :class="previewTheme === 'business' ? 'btn-primary' : 'btn-outline-secondary'"
                    @click="previewTheme = 'business'"
                  >
                    <i class="ri-briefcase-4-line me-1"></i> Bisnis
                  </button>
                </div>
              </div>
            </div>

            <!-- Paper Container (A4 Mini Preview with Realistic Shadows) -->
            <div class="card-body p-3 d-flex justify-content-center overflow-auto" style="max-height: 85vh; background-color: #f1f5f9 !important;">
              <div 
                class="preview-paper-sheet p-4 rounded-1 shadow-lg position-relative d-flex flex-column justify-content-between"
                style="width: 100%; max-width: 540px; min-height: 680px; font-family: 'Poppins', sans-serif; font-size: 8pt; background-color: #ffffff !important; color: #0f172a !important; border: 1px solid #94a3b8;"
              >
                <!-- ==========================================
                     PREVIEW 1: TEMA FORMAL
                     ========================================== -->
                <div v-if="previewTheme === 'formal'">
                  <!-- 1. KOP SURAT FORMAL -->
                  <div class="d-flex align-items-center justify-content-between gap-2 pb-1">
                    <img 
                      :src="previewLogoLeft" 
                      alt="Logo Kiri" 
                      :style="{ height: `${Math.round(form.logo_size * 0.72)}px`, width: 'auto', objectFit: 'contain' }"
                      class="flex-shrink-0"
                    />

                    <div class="text-center flex-grow-1 px-1">
                      <div v-if="form.kop_foundation?.trim()" class="fw-bold" style="font-size: 7.5pt; color: #0f172a; letter-spacing: 0.3px;">
                        {{ form.kop_foundation }}
                      </div>
                      <div v-if="form.kop_committee?.trim()" class="fw-bold" style="font-size: 7.2pt; color: #047857; letter-spacing: 0.3px;">
                        {{ form.kop_committee }}
                      </div>
                      <div v-if="form.kop_school?.trim()" class="fw-bolder" style="font-size: 9.2pt; color: #1e3a8a; letter-spacing: 0.5px; margin: 1px 0;">
                        {{ form.kop_school }}
                      </div>
                      <div v-if="form.kop_accreditation?.trim()" class="fw-semibold text-muted" style="font-size: 5.8pt;">
                        {{ form.kop_accreditation }}
                      </div>
                      <div v-if="form.kop_address?.trim()" style="font-size: 5.5pt; color: #334155; margin-top: 1px;">
                        {{ form.kop_address }}
                      </div>
                      <div v-if="form.kop_contact?.trim()" class="text-muted" style="font-size: 5.2pt;">
                        {{ form.kop_contact }}
                      </div>
                    </div>

                    <img 
                      v-if="form.show_logo_right"
                      :src="previewLogoRight" 
                      alt="Logo Kanan" 
                      :style="{ height: `${Math.round(form.logo_size * 0.72)}px`, width: 'auto', objectFit: 'contain' }"
                      class="flex-shrink-0"
                    />
                    <div v-else style="width: 40px;" class="flex-shrink-0"></div>
                  </div>

                  <!-- Double Divider Line -->
                  <div style="border-top: 2px solid #0f172a; border-bottom: 0.8px solid #0f172a; height: 3px; margin: 4px 0 10px 0;"></div>

                  <!-- Judul Dokumen & Nomor -->
                  <div class="text-center mb-2">
                    <div class="fw-bold fs-12 text-uppercase" style="letter-spacing: 0.5px; color: #0f172a;">
                      KWITANSI TANDA TERIMA PEMBAYARAN RESMI
                    </div>
                    <div class="font-monospace text-muted" style="font-size: 7pt;">
                      Nomor Kwitansi: KW/SA-{{ dbEventEdition }}/{{ dbEventYear }}/SA26-DEMO
                    </div>
                  </div>

                  <!-- Mock Metadata Grid -->
                  <div class="p-2 mb-2 rounded-2" style="background-color: #f8fafc; border: 1px solid #e2e8f0; font-size: 6.8pt; line-height: 1.4;">
                    <div class="d-flex justify-content-between">
                      <div>
                        <div><strong style="color: #64748b;">Telah Diterima Dari :</strong> <span class="fw-bold" style="color: #1e3a8a;">MTs Negeri 1 Jember</span></div>
                        <div><strong style="color: #64748b;">Pembina / PIC :</strong> Ahmad Fauzi, S.Pd.</div>
                      </div>
                      <div class="text-end">
                        <div><strong style="color: #64748b;">Tanggal :</strong> {{ todayFormatted }}</div>
                        <span class="badge bg-success-subtle text-success" style="font-size: 6pt; font-weight: 800;">LUNAS / TERVERIFIKASI</span>
                      </div>
                    </div>
                  </div>

                  <!-- Mini Itemization Table -->
                  <table class="w-100 mb-2" style="border-collapse: collapse; font-size: 6.8pt;">
                    <thead>
                      <tr style="background-color: #f8fafc; color: #0f172a; border-bottom: 2px solid #64748b;">
                        <th style="padding: 4px 6px; border: 1px solid #cbd5e1;">Deskripsi Layanan / Lomba</th>
                        <th style="padding: 4px 6px; border: 1px solid #cbd5e1; text-align: right; width: 90px;">Jumlah</th>
                      </tr>
                    </thead>
                    <tbody>
                      <tr>
                        <td style="padding: 4px 6px; border: 1px solid #cbd5e1;">
                          <div class="fw-bold" style="color: #0f172a;">Olimpiade Matematika Terpadu</div>
                          <div class="d-flex align-items-center gap-1 mt-0.5" style="font-size: 5.8pt; color: #475569;">
                            <span>Delegasi:</span>
                            <strong style="color: #0f172a;">Rian Hidayat</strong>
                            <span class="badge bg-light text-dark border px-1" style="font-size: 5.2pt;">Kelas 9A</span>
                          </div>
                        </td>
                        <td style="padding: 4px 6px; border: 1px solid #cbd5e1; text-align: right; font-weight: 600;">Rp 60.000</td>
                      </tr>
                      <tr style="background-color: #f1f5f9; font-weight: bold;">
                        <td style="padding: 4px 6px; border: 1px solid #cbd5e1;">TOTAL PEMBAYARAN</td>
                        <td style="padding: 4px 6px; border: 1px solid #cbd5e1; text-align: right; color: #047857; font-weight: 800;">Rp 60.000</td>
                      </tr>
                    </tbody>
                  </table>

                  <!-- Terbilang Box -->
                  <div class="p-1.5 px-2 mb-2 rounded-1 d-flex gap-1" style="background-color: #f8fafc; border: 1px solid #cbd5e1; border-left: 3px solid #2563eb; font-size: 6.5pt;">
                    <span class="fw-bold text-primary">TERBILANG:</span>
                    <span class="fst-italic fw-semibold text-dark"># Enam Puluh Ribu Rupiah #</span>
                  </div>
                </div>

                <!-- ==========================================
                     PREVIEW 2: TEMA BISNIS (MODERN EKSEKUTIF)
                     ========================================== -->
                <div v-else>
                  <!-- Top Gradient Accent Bar -->
                  <div style="height: 3.5px; background: linear-gradient(90deg, #1e3a8a 0%, #2563eb 55%, #059669 100%); border-radius: 2px 2px 0 0; margin-bottom: 12px;"></div>

                  <!-- Modern Business Header Split -->
                  <div class="d-flex justify-content-between align-items-start pb-2.5 mb-2.5 border-bottom gap-2">
                    <div class="d-flex align-items-start gap-2">
                      <img 
                        :src="previewLogoLeft" 
                        alt="Logo" 
                        :style="{ height: `${Math.round(form.logo_size * 0.62)}px`, width: 'auto', objectFit: 'contain' }"
                        class="flex-shrink-0"
                      />
                      <div>
                        <div style="font-size: 8pt; font-weight: 700; color: #0f172a; letter-spacing: 0.1px; line-height: 1.2;">{{ dbEventName }}</div>
                        <div style="font-size: 6.6pt; font-weight: 600; color: #1d4ed8; line-height: 1.25;">{{ form.kop_school || dbSchoolName }}</div>
                        <div class="text-muted" style="font-size: 5.3pt; font-weight: 400; line-height: 1.35; margin-top: 1px;">
                          {{ form.kop_address || schoolProfile?.school_address || 'Balung Kidul, Jember' }}
                        </div>
                      </div>
                    </div>

                    <div class="text-end flex-shrink-0">
                      <div class="text-uppercase" style="font-size: 11.5pt; font-weight: 700; color: #0f172a; letter-spacing: 1.4px; line-height: 1.05; margin-bottom: 4px;">
                        KWITANSI
                      </div>
                      <div style="padding-right: 7px; border-right: 2px solid #2563eb; display: inline-flex; flex-direction: column; align-items: flex-end; gap: 1.5px;">
                        <div style="font-size: 5.6pt; line-height: 1.2;">
                          <span style="color: #64748b; text-transform: uppercase; margin-right: 4px;">No. Kwitansi</span>
                          <span style="font-weight: 600; color: #1e3a8a; font-variant-numeric: tabular-nums;">KW/SA-{{ dbEventEdition }}/{{ dbEventYear }}/SA26-DEMO</span>
                        </div>
                        <div style="font-size: 5.4pt; line-height: 1.2;">
                          <span style="color: #64748b; text-transform: uppercase; margin-right: 4px;">Tanggal</span>
                          <span style="font-weight: 500; color: #334155;">{{ todayFormatted }}</span>
                        </div>
                      </div>
                      <div class="mt-1">
                        <span style="display: inline-flex; align-items: center; gap: 3px; background: #ecfdf5; color: #047857; border: 1px solid #a7f3d0; border-radius: 999px; padding: 1.5px 6px; font-size: 5pt; font-weight: 600; letter-spacing: 0.3px;">
                          <i class="ri-checkbox-circle-fill"></i> LUNAS • TERVERIFIKASI
                        </span>
                      </div>
                    </div>
                  </div>

                  <!-- Modular Info Cards Grid -->
                  <div class="row g-2 mb-2.5">
                    <div class="col-7">
                      <div class="p-2 rounded-2 bg-light border" style="font-size: 6.2pt; line-height: 1.4;">
                        <div style="font-size: 5.3pt; font-weight: 600; color: #64748b; text-transform: uppercase; letter-spacing: 0.5px;">TELAH DITERIMA DARI</div>
                        <div style="font-size: 7.4pt; font-weight: 700; color: #0f172a;">MTs Negeri 1 Jember</div>
                        <div style="color: #475569;">PIC: <span style="font-weight: 500; color: #1e293b;">Ahmad Fauzi, S.Pd.</span></div>
                        <div style="color: #475569;">WA: <span style="font-weight: 500; color: #1e293b;">0812-7777-8888</span></div>
                      </div>
                    </div>
                    <div class="col-5">
                      <div class="p-2 rounded-2 bg-light border text-end" style="font-size: 6.2pt; line-height: 1.4;">
                        <div style="font-size: 5.3pt; font-weight: 600; color: #64748b; text-transform: uppercase; letter-spacing: 0.5px;">KODE REGISTRASI</div>
                        <div class="font-monospace" style="font-weight: 600; color: #047857; font-size: 6.8pt;">SA26-DEMO</div>
                        <div style="color: #64748b; font-size: 5.5pt;">Metode: Transfer Bank</div>
                      </div>
                    </div>
                  </div>

                  <!-- Refined Business Item Table (Halus & Rincian Delegasi Terstruktur) -->
                  <table class="w-100 mb-2.5" style="border-collapse: collapse; font-size: 6.3pt;">
                    <thead>
                      <tr style="background-color: #f8fafc; color: #475569; border-top: 1px solid #cbd5e1; border-bottom: 1.5px solid #cbd5e1;">
                        <th style="padding: 5px 5px; font-weight: 600; font-size: 5.5pt; text-transform: uppercase; letter-spacing: 0.4px; text-align: left; width: 32%;">Layanan / Lomba</th>
                        <th style="padding: 5px 5px; font-weight: 600; font-size: 5.5pt; text-transform: uppercase; letter-spacing: 0.4px; text-align: left;">Rincian Delegasi</th>
                        <th style="padding: 5px 5px; font-weight: 600; font-size: 5.5pt; text-transform: uppercase; letter-spacing: 0.4px; text-align: right; width: 72px;">Biaya</th>
                      </tr>
                    </thead>
                    <tbody>
                      <tr style="border-bottom: 1px solid #e2e8f0;">
                        <td style="padding: 7px 5px; vertical-align: top;">
                          <div style="font-weight: 600; color: #0f172a; font-size: 6.6pt;">Olimpiade Matematika</div>
                          <div style="font-size: 5.3pt; color: #64748b; margin-top: 1px;">Reguler (Satuan)</div>
                        </td>
                        <td style="padding: 7px 5px; vertical-align: top;">
                          <div style="font-size: 5pt; font-weight: 500; color: #64748b; text-transform: uppercase; margin-bottom: 2px;">2 Peserta Terdaftar</div>
                          <div style="display: flex; justify-content: space-between; align-items: baseline; gap: 6px; padding: 2px 0; border-bottom: 1px dashed #e2e8f0;">
                            <span style="font-weight: 500; color: #1e293b; font-size: 6pt;"><span style="color: #94a3b8; font-weight: 400; margin-right: 3px;">01.</span>Rian Hidayat</span>
                            <span style="font-size: 5pt; color: #475569; background: #f8fafc; border: 1px solid #e2e8f0; padding: 0.5px 4px; border-radius: 3px; white-space: nowrap;">Kelas 9A</span>
                          </div>
                          <div style="display: flex; justify-content: space-between; align-items: baseline; gap: 6px; padding-top: 2px;">
                            <span style="font-weight: 500; color: #1e293b; font-size: 6pt;"><span style="color: #94a3b8; font-weight: 400; margin-right: 3px;">02.</span>Siti Aisyah</span>
                            <span style="font-size: 5pt; color: #475569; background: #f8fafc; border: 1px solid #e2e8f0; padding: 0.5px 4px; border-radius: 3px; white-space: nowrap;">Kelas 8B</span>
                          </div>
                        </td>
                        <td style="padding: 7px 5px; vertical-align: top; text-align: right; font-weight: 600; color: #0f172a; font-variant-numeric: tabular-nums;">Rp 60.000</td>
                      </tr>
                    </tbody>
                  </table>

                  <!-- Split Summary & Terbilang -->
                  <div class="row g-2 mb-2 align-items-start">
                    <div class="col-6">
                      <div class="p-1.5 px-2 rounded-1" style="background: #f8fafc; border: 1px solid #e2e8f0; border-left: 2.5px solid #2563eb; font-size: 5.8pt; color: #1e293b;">
                        <div style="font-size: 5pt; font-weight: 600; color: #1e40af; text-transform: uppercase;">Terbilang Pembayaran</div>
                        <div style="font-style: italic; font-weight: 500;"># Enam Puluh Ribu Rupiah #</div>
                      </div>
                    </div>
                    <div class="col-6">
                      <div class="p-1.5 rounded-2 bg-light border" style="font-size: 6pt;">
                        <div class="d-flex justify-content-between text-muted pb-1">
                          <span>Subtotal</span>
                          <span style="font-weight: 500; color: #1e293b;">Rp 60.000</span>
                        </div>
                        <div class="d-flex justify-content-between align-items-center p-1 px-1.5 rounded-1 border" style="background-color: #ecfdf5; border-color: #a7f3d0 !important; color: #065f46;">
                          <span style="font-size: 5.5pt; font-weight: 600; text-transform: uppercase;">Total Akhir</span>
                          <span style="color: #047857; font-size: 7.5pt; font-weight: 700;">Rp 60.000</span>
                        </div>
                      </div>
                    </div>
                  </div>
                </div>

                <!-- BOTTOM PORTION: SIGNATURE & OFFICIAL STEMPEL (SHARED LIVE PREVIEW — TANPA CAP LUNAS DI TEMA BISNIS) -->
                <div class="mt-auto pt-2">
                  <div class="d-grid gap-3 px-2 position-relative" style="grid-template-columns: 1fr 1fr; align-items: end;">
                    <!-- Sisi Kiri: Penyetor -->
                    <div class="d-flex flex-column align-items-center text-center" style="font-size: 6.4pt;">
                      <div class="text-muted" style="font-size: 5.8pt; min-height: 12px;">&nbsp;</div>
                      <div style="font-weight: 600; color: #334155;">Penyetor / Pembina Kontingen</div>
                      <div style="height: 44px;"></div>
                      <div style="font-weight: 600; color: #0f172a; border-bottom: 1px solid #cbd5e1; padding: 0 8px 2px 8px; min-width: 115px;">Ahmad Fauzi, S.Pd.</div>
                      <div class="text-muted mt-0.5" style="font-size: 5.5pt;">MTs Negeri 1 Jember</div>
                    </div>

                    <!-- Sisi Kanan: Penandatangan Panitia & Stempel (Sinkron Database) -->
                    <div class="d-flex flex-column align-items-center text-center position-relative" style="font-size: 6.4pt;">
                      <div class="text-muted" style="font-size: 5.8pt; min-height: 12px;">{{ form.sig_city || 'Balung - Jember' }}, {{ todayFormatted }}</div>
                      <div style="font-weight: 600; color: #334155;">
                        {{ form.treasurer_role || 'Bendahara Pelaksana' }}
                      </div>

                      <div class="d-flex align-items-center justify-content-center position-relative w-100" style="height: 44px;">
                        <!-- Opsi A: QR Code Terverifikasi -->
                        <div 
                          v-if="form.stamp_type === 'qrcode'"
                          class="d-inline-flex align-items-center gap-1 bg-white"
                          :style="{
                            padding: '2px 5px',
                            borderRadius: '4px',
                            border: `1px solid ${form.stamp_color}`,
                            userSelect: 'none',
                            zIndex: 2,
                            textAlign: 'left'
                          }"
                        >
                          <div class="bg-white d-flex align-items-center justify-content-center" style="width: 24px; height: 24px;">
                            <i class="ri-qr-code-line text-dark" style="font-size: 20px;"></i>
                          </div>
                          <div style="line-height: 1.15;">
                            <div style="font-size: 4pt; font-weight: 700; text-transform: uppercase;" :style="{ color: form.stamp_color }">DIVERIFIKASI RESMI</div>
                            <div style="font-size: 3.8pt; font-weight: 600; color: #334155;">{{ form.stamp_top_text || 'SEMARAK ALIYAH' }}</div>
                          </div>
                        </div>

                        <!-- Opsi B: Stempel Kustom -->
                        <template v-else>
                          <div 
                            v-if="form.stamp_mode === 'image' && previewStampImage"
                            class="position-absolute"
                            :style="{
                              top: '50%',
                              left: '50%',
                              transform: `translate(-100%, -50%) rotate(${form.stamp_rotation}deg)`,
                              pointerEvents: 'none',
                              userSelect: 'none',
                              zIndex: 2,
                              opacity: 0.85
                            }"
                          >
                            <img :src="previewStampImage" alt="Stempel Panitia" style="width: 50px; height: 50px; object-fit: contain;" />
                          </div>

                          <div 
                            v-else
                            class="position-absolute d-flex flex-column align-items-center justify-content-center"
                            :style="{
                              top: '50%',
                              left: '50%',
                              width: '48px',
                              height: '48px',
                              borderRadius: '50%',
                              border: `1.5px solid ${form.stamp_color}`,
                              color: form.stamp_color,
                              transform: `translate(-105%, -50%) rotate(${form.stamp_rotation}deg)`,
                              pointerEvents: 'none',
                              userSelect: 'none',
                              opacity: 0.85,
                              zIndex: 2
                            }"
                          >
                            <div 
                              class="d-flex flex-column align-items-center justify-content-center text-center"
                              :style="{
                                width: '40px',
                                height: '40px',
                                borderRadius: '50%',
                                border: `0.7px dashed ${form.stamp_color}`,
                                padding: '1px'
                              }"
                            >
                              <span style="font-size: 3.4pt; font-weight: 700; text-transform: uppercase; line-height: 1;">
                                {{ form.stamp_top_text || 'SEMARAK ALIYAH' }}
                              </span>
                              <span :style="{ color: form.stamp_color, fontSize: '5pt', margin: '1px 0' }">
                                {{ form.stamp_center_text || '★' }}
                              </span>
                              <span style="font-size: 3.2pt; font-weight: 700; text-transform: uppercase; line-height: 1;">
                                {{ form.stamp_bottom_text || 'PANITIA' }}
                              </span>
                            </div>
                          </div>
                        </template>

                        <!-- Signature Image Layer -->
                        <img
                          v-if="previewSignatureImage"
                          :src="previewSignatureImage"
                          alt="Signature"
                          style="height: 34px; max-width: 90px; object-fit: contain; position: relative; z-index: 1;"
                        />
                      </div>

                      <div style="font-weight: 600; color: #0f172a; border-bottom: 1px solid #cbd5e1; padding: 0 8px 2px 8px; min-width: 115px; position: relative; z-index: 3;">
                        {{ resolvedPreviewTreasurerName }}
                      </div>
                      <div v-if="resolvedPreviewSubrole" class="text-muted mt-0.5" style="font-size: 5.5pt; position: relative; z-index: 3;">
                        {{ resolvedPreviewSubrole }}
                      </div>
                    </div>
                  </div>

                  <!-- Catatan Kaki Dokumen (Rapi & Sinkron Nama Sekolah Database) -->
                  <div class="d-flex justify-content-between align-items-end gap-2 pt-2 mt-3 border-top">
                    <div class="flex-grow-1" style="min-width: 0;">
                      <div style="font-size: 5.6pt; font-weight: 600; color: #1e293b; display: flex; align-items: center; gap: 3px; flex-wrap: wrap;">
                        <i class="ri-shield-check-line text-success"></i>
                        <span>{{ dbSchoolName }}</span>
                        <span style="color: #cbd5e1;">•</span>
                        <span style="font-weight: 500; color: #475569;">{{ dbEventName }}</span>
                      </div>
                      <div class="text-muted" style="font-size: 5.1pt; line-height: 1.4;">
                        {{ resolvedPreviewFooterNote }}
                      </div>
                    </div>
                    <div class="text-end flex-shrink-0 ps-2 border-start">
                      <div class="font-monospace" style="font-size: 5.2pt; font-weight: 600; color: #334155;">DOC: SA-{{ dbEventEdition }}/SA26-DEMO</div>
                      <div style="font-size: 4.8pt; color: #94a3b8;">Dicetak: {{ todayFormatted }} {{ nowTimeFormatted }}</div>
                    </div>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Reset Confirmation Modal -->
      <VelzonConfirmModal
        :show="isResetModalOpen"
        title="Kembalikan ke Standar Awal?"
        :message="`Apakah Anda yakin ingin mengembalikan seluruh konfigurasi KOP Surat, Logo, Tema Desain, dan Stempel Invoice resmi ke standar bawaan sistem ${dbEventName}?`"
        confirmText="Ya, Reset Sekarang"
        cancelText="Batal"
        variant="danger"
        @confirm="executeReset"
        @cancel="isResetModalOpen = false"
      />
    </div>
  </VelzonLayout>
</template>

<style scoped>
.cursor-pointer {
  cursor: pointer;
}
.transition-all {
  transition: all 0.2s ease-in-out;
}
.nav-tabs-custom .nav-link {
  border: 1px solid transparent;
  border-top-left-radius: 8px;
  border-top-right-radius: 8px;
  color: #64748b;
  background-color: transparent;
  transition: all 0.15s ease-in-out;
}
.nav-tabs-custom .nav-link:hover {
  color: #0f172a;
}
.nav-tabs-custom .nav-link.active {
  color: #2563eb !important;
  background-color: var(--bs-card-bg, #ffffff);
  border-color: #e2e8f0 #e2e8f0 transparent;
  box-shadow: 0 -2px 6px rgba(0,0,0,0.03);
}
:global(.dark) .nav-tabs-custom .nav-link:hover {
  color: #ffffff;
}
:global(.dark) .nav-tabs-custom .nav-link.active {
  background-color: #1f2937;
  border-color: #374151 #374151 transparent;
}
.preview-paper-sheet {
  background-color: #ffffff !important;
  color: #0f172a !important;
}
.preview-paper-sheet * {
  color-scheme: light;
}
.preview-paper-sheet .text-muted {
  color: #475569 !important;
}
.preview-paper-sheet .text-dark {
  color: #0f172a !important;
}
.preview-paper-sheet .bg-light {
  background-color: #f8fafc !important;
}
.preview-paper-sheet .bg-white {
  background-color: #ffffff !important;
}
.preview-paper-sheet th {
  background-color: #f8fafc !important;
  color: #0f172a !important;
}
.preview-paper-sheet td {
  color: #1e293b !important;
  border-color: #cbd5e1 !important;
}

/* Preset Role Pills — High Contrast Light & Dark Mode (Rule 2 & 3) */
.inv-preset-pill {
  background-color: #f8fafc;
  color: #1e293b;
  border: 1px solid #cbd5e1;
  font-weight: 500;
  transition: all 0.15s ease;
}
.inv-preset-pill:hover {
  background-color: #eff6ff;
  color: #1d4ed8;
  border-color: #93c5fd;
}
.inv-preset-pill-active,
.inv-preset-pill-active:hover {
  background-color: #2563eb;
  color: #ffffff;
  border-color: #2563eb;
}
:global([data-bs-theme="dark"]) .inv-preset-pill,
:global(.dark) .inv-preset-pill {
  background-color: #1e293b;
  color: #e2e8f0;
  border-color: #475569;
}
:global([data-bs-theme="dark"]) .inv-preset-pill:hover,
:global(.dark) .inv-preset-pill:hover {
  background-color: rgba(59, 130, 246, 0.22);
  color: #93c5fd;
  border-color: #60a5fa;
}
:global([data-bs-theme="dark"]) .inv-preset-pill-active,
:global(.dark) .inv-preset-pill-active {
  background-color: #2563eb;
  color: #ffffff;
  border-color: #3b82f6;
}

/* High-contrast Badge & Info Pill Helpers for Light & Dark Modes (Rule 2 & 3) */
.inv-contrast-badge,
.inv-contrast-alert {
  border-width: 1px;
  border-style: solid;
  font-weight: 600;
}
.inv-contrast-success {
  background-color: #dcfce7;
  color: #166534;
  border-color: #86efac;
}
.inv-contrast-warning {
  background-color: #fef3c7;
  color: #92400e;
  border-color: #fcd34d;
}
:global([data-bs-theme="dark"]) .inv-contrast-success,
:global(.dark) .inv-contrast-success {
  background-color: rgba(34, 197, 94, 0.2);
  color: #86efac;
  border-color: rgba(134, 239, 172, 0.38);
}
:global([data-bs-theme="dark"]) .inv-contrast-warning,
:global(.dark) .inv-contrast-warning {
  background-color: rgba(234, 179, 8, 0.2);
  color: #fde047;
  border-color: rgba(253, 224, 71, 0.38);
}
</style>
