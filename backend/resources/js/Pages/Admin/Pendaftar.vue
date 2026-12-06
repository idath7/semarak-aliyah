<script setup>
import { ref, computed, onMounted, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import VelzonLayout from '@/Layouts/VelzonLayout.vue';
import CustomSelect from '@/Components/CustomSelect.vue';
import ManualRegistrationModal from '@/Components/ManualRegistrationModal.vue';
import { initEcho } from '@/echo';
import { useTableSession } from '@/Composables/useTableSession';
import { useToast } from '@/Composables/useToast';
import { useConfirmDialog } from '@/Composables/useConfirmDialog';
import { usePermission } from '@/Composables/usePermission';
import { getWaChatUrl } from '@/Utils/whatsapp';

const props = defineProps({
  stats: { type: Object, default: () => ({}) },
  registrations: { type: Array, default: () => [] },
  competitions: { type: Array, default: () => [] },
  master_schools: { type: Array, default: () => [] },
  package_allin_price: { type: Number, default: 200000 },
  bank_accounts: { type: Array, default: () => [] },
  filters: { type: Object, default: () => ({}) },
});

const { lastViewedId, hasSavedSession, restoreState, bindWatchers, markLastViewed, resetSession } = useTableSession('pendaftar');

const restoredState = restoreState({
  search: '',
  status: 'all',
  competition: 'all',
  perPage: 25,
  page: 1,
}, props.filters);

const searchQuery = ref(restoredState.search || '');
const selectedStatus = ref(restoredState.status || 'all');
const selectedCompetition = ref(restoredState.competition || 'all');
const perPage = ref(restoredState.perPage ?? 25);
const currentPage = ref(Number(restoredState.page) || 1);

const registrationsList = ref([...props.registrations]);
const competitionsList = ref([...props.competitions]);

watch(() => props.registrations, (val) => {
  registrationsList.value = Array.isArray(val) ? [...val] : [];
}, { deep: true });

bindWatchers({
  search: searchQuery,
  status: selectedStatus,
  competition: selectedCompetition,
  perPage,
  page: currentPage,
});

watch([searchQuery, selectedStatus, selectedCompetition, perPage], () => {
  currentPage.value = 1;
});

const competitionFilterOptions = computed(() => {
  const opts = [{ value: 'all', label: 'Semua Cabang Lomba' }];
  competitionsList.value.forEach(c => {
    opts.push({
      value: String(c.id),
      label: c.title,
    });
  });
  return opts;
});

const perPageOptions = [
  { value: 10, label: '10 baris' },
  { value: 25, label: '25 baris' },
  { value: 50, label: '50 baris' },
  { value: 100, label: '100 baris' },
  { value: 'all', label: 'Semua data' },
];

// Input Manual modal state
const showManualModal = ref(false);
function openManualModal() {
  showManualModal.value = true;
}
function onManualSaved() {
  router.reload({ preserveScroll: true });
}

// Detail modal state
const showDetailModal = ref(false);
const activeDetailItem = ref(null);
const detailRegistrationStatus = ref('Menunggu Verifikasi');
const detailPaymentStatus = ref('Menunggu Verifikasi');
const verificationNotes = ref('');
const isProcessingVerification = ref(false);

// -----------------------------------------------------------------------------
// GANTI CABANG LOMBA STATE & HANDLERS
// -----------------------------------------------------------------------------
const showSwitchModal = ref(false);
const activeSwitchReg = ref(null);
const isSwitchingComp = ref(false);
const switchForm = ref({
  new_competition_id: '',
  adjust_fee: true,
  reason: '',
});

const switchCompetitionOptions = computed(() => {
  return competitionsList.value.map(c => {
    const isCurrent = activeSwitchReg.value && String(c.id) === String(activeSwitchReg.value.competition_id);
    const pType = (c.participant_type === 'tim' || c.participant_type === 'beregu') ? 'Tim' : 'Individu';
    const numFee = c.fee ?? c.registration_fee ?? 0;
    const feeStr = numFee ? `Rp ${new Intl.NumberFormat('id-ID').format(numFee)}` : 'Gratis';
    return {
      value: String(c.id),
      label: `${c.title} (${pType} • ${feeStr})${isCurrent ? ' - [Saat Ini]' : ''}`,
      disabled: isCurrent,
    };
  });
});

const selectedNewComp = computed(() => {
  if (!switchForm.value.new_competition_id) return null;
  return competitionsList.value.find(c => String(c.id) === String(switchForm.value.new_competition_id)) || null;
});

function openSwitchCompModal(reg) {
  markLastViewed(reg.id);
  activeSwitchReg.value = reg;
  switchForm.value = {
    new_competition_id: '',
    adjust_fee: reg.package_type !== 'Paket All-In',
    reason: '',
  };
  showSwitchModal.value = true;
}

function closeSwitchCompModal() {
  showSwitchModal.value = false;
  activeSwitchReg.value = null;
}

function submitSwitchCompetition() {
  if (!activeSwitchReg.value || !switchForm.value.new_competition_id) {
    toast.error('Silakan pilih cabang lomba tujuan terlebih dahulu!', 'Validasi Gagal');
    return;
  }

  isSwitchingComp.value = true;
  const regId = activeSwitchReg.value.id;

  router.post(`/admin/pendaftar/${regId}/switch-competition`, {
    new_competition_id: switchForm.value.new_competition_id,
    adjust_fee: switchForm.value.adjust_fee,
    reason: switchForm.value.reason,
  }, {
    preserveScroll: true,
    onSuccess: () => {
      isSwitchingComp.value = false;
      const newComp = selectedNewComp.value;
      if (newComp && activeSwitchReg.value) {
        activeSwitchReg.value.competition_id = newComp.id;
        activeSwitchReg.value.competition_title = newComp.title;
        if (activeSwitchReg.value.package_type !== 'Paket All-In' && switchForm.value.adjust_fee) {
          activeSwitchReg.value.total_fee = newComp.fee ?? newComp.registration_fee ?? 0;
        }
      }
      toast.success('Cabang lomba berhasil dipindahkan!', 'Berhasil');
      closeSwitchCompModal();
    },
    onError: (errs) => {
      isSwitchingComp.value = false;
      const msg = typeof errs === 'object' ? Object.values(errs)[0] : 'Gagal memindahkan cabang lomba.';
      toast.error(msg, 'Terjadi Kesalahan');
    }
  });
}

// Filtered registrations
const filteredRegistrations = computed(() => {
  return registrationsList.value.filter(reg => {
    const q = searchQuery.value.toLowerCase().trim();
    const matchQuery = !q || 
      reg.reg_code?.toLowerCase().includes(q) ||
      reg.school_name?.toLowerCase().includes(q) ||
      reg.mentor_name?.toLowerCase().includes(q) ||
      reg.participants_names?.toLowerCase().includes(q) ||
      reg.competition_title?.toLowerCase().includes(q);

    const matchStatus = selectedStatus.value === 'all' || 
      reg.payment_status === selectedStatus.value ||
      reg.registration_status === selectedStatus.value;
    const matchComp = selectedCompetition.value === 'all' || String(reg.competition_id) === String(selectedCompetition.value);

    return matchQuery && matchStatus && matchComp;
  });
});

const totalPages = computed(() => {
  if (perPage.value === 'all') return 1;
  const size = Number(perPage.value) || 25;
  return Math.max(1, Math.ceil(filteredRegistrations.value.length / size));
});

const safeCurrentPage = computed(() => {
  return Math.min(Math.max(1, currentPage.value), totalPages.value);
});

const paginatedRegistrations = computed(() => {
  if (perPage.value === 'all') return filteredRegistrations.value;
  const size = Number(perPage.value) || 25;
  const start = (safeCurrentPage.value - 1) * size;
  return filteredRegistrations.value.slice(start, start + size);
});

function rowNumber(idx) {
  if (perPage.value === 'all') return idx + 1;
  const size = Number(perPage.value) || 25;
  return (safeCurrentPage.value - 1) * size + idx + 1;
}

function goToPage(p) {
  if (p >= 1 && p <= totalPages.value) {
    currentPage.value = p;
  }
}

function resetAllFilters() {
  searchQuery.value = '';
  selectedStatus.value = 'all';
  selectedCompetition.value = 'all';
  perPage.value = 25;
  currentPage.value = 1;
  resetSession();
}

function getSchoolDetailUrl(schoolName) {
  return `/admin/pendaftar/sekolah?school=${encodeURIComponent(String(schoolName || '').trim())}`;
}

// Dynamic counts for filter pills
const countAll = computed(() => registrationsList.value.length);
const countPending = computed(() => registrationsList.value.filter(r => r.payment_status === 'Menunggu Verifikasi' || r.registration_status === 'Menunggu Verifikasi').length);
const countVerified = computed(() => registrationsList.value.filter(r => r.payment_status === 'Terverifikasi' && r.registration_status === 'Terverifikasi').length);
const countRejected = computed(() => registrationsList.value.filter(r => r.payment_status === 'Ditolak' || r.registration_status === 'Ditolak').length);

// Format Indonesian Currency
function formatRupiah(num) {
  return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', minimumFractionDigits: 0 }).format(num || 0);
}

const toast = useToast();
const { can, isSuperAdmin } = usePermission();
const { confirm: confirmDialog } = useConfirmDialog();
const canDelete = computed(() => isSuperAdmin.value || can('registrants.delete'));

async function deleteRegistration(reg) {
  if (!reg) return;
  const confirmed = await confirmDialog({
    title: 'Hapus Delegasi Pendaftar Masuk?',
    message: `Apakah Anda yakin ingin menghapus delegasi "${reg.competition_title}" dari ${reg.school_name} (Kode: #${reg.reg_code})? Seluruh data pendaftaran delegasi ini akan dihapus permanen dari sistem.`,
    type: 'danger',
    confirmText: 'Ya, Hapus Delegasi',
    cancelText: 'Batal',
  });

  if (!confirmed) return;

  router.delete(`/admin/pendaftar/${reg.id}`, {
    preserveScroll: true,
    onSuccess: () => {
      showDetailModal.value = false;
      const idx = registrationsList.value.findIndex(r => r.id === reg.id);
      if (idx !== -1) {
        registrationsList.value.splice(idx, 1);
      }
      toast.success(`Data delegasi #${reg.reg_code} (${reg.competition_title}) berhasil dihapus permanen!`, 'Delegasi Dihapus');
    },
    onError: (errs) => {
      const msg = typeof errs === 'object' ? (Object.values(errs)[0] || 'Gagal menghapus delegasi.') : 'Gagal menghapus delegasi.';
      toast.error(msg, 'Terjadi Kesalahan');
    }
  });
}

// Format Date string: dd/mm/yyyy
function formatDate(dateStr) {
  if (!dateStr) return '-';
  if (/^\d{2}\/\d{2}\/\d{4}$/.test(dateStr)) return dateStr;
  const m = String(dateStr).match(/^(\d{4})-(\d{2})-(\d{2})/);
  if (m) {
    return `${m[3]}/${m[2]}/${m[1]}`;
  }
  const d = new Date(dateStr);
  if (isNaN(d.getTime())) return dateStr;
  const day = String(d.getDate()).padStart(2, '0');
  const month = String(d.getMonth() + 1).padStart(2, '0');
  const year = d.getFullYear();
  return `${day}/${month}/${year}`;
}

// 1-Click Quick Verification Toggle for both pendaftaran & pembayaran
function toggleVerification(reg) {
  markLastViewed(reg.id);
  const isFullyVerified = reg.payment_status === 'Terverifikasi' && reg.registration_status === 'Terverifikasi';
  const nextStatus = isFullyVerified ? 'Menunggu Verifikasi' : 'Terverifikasi';
  router.post(`/admin/verify/${reg.id}`, { 
    registration_status: nextStatus,
    payment_status: nextStatus
  }, {
    preserveScroll: true,
    onSuccess: () => {
      reg.registration_status = nextStatus;
      reg.payment_status = nextStatus;
      toast.success(`Status pendaftaran & pembayaran #${reg.reg_code} diubah menjadi "${nextStatus}"!`, 'Verifikasi Diperbarui');
    },
    onError: () => {
      toast.error(`Gagal mengubah status pendaftaran #${reg.reg_code}.`, 'Terjadi Kesalahan');
    }
  });
}

// Open Detail Modal with dual verification state
function openDetailModal(reg) {
  markLastViewed(reg.id);
  activeDetailItem.value = reg;
  detailRegistrationStatus.value = reg.registration_status || 'Menunggu Verifikasi';
  detailPaymentStatus.value = reg.payment_status || 'Menunggu Verifikasi';
  verificationNotes.value = reg.verification_notes || '';
  showDetailModal.value = true;
}

// Submit Verification Decision from Modal for both Pendaftaran & Pembayaran
function submitVerificationDecision(regStatus, payStatus) {
  if (!activeDetailItem.value) return;
  isProcessingVerification.value = true;
  const regCode = activeDetailItem.value.reg_code;
  const targetReg = regStatus !== undefined ? regStatus : detailRegistrationStatus.value;
  const targetPay = payStatus !== undefined ? payStatus : detailPaymentStatus.value;

  router.post(`/admin/verify/${activeDetailItem.value.id}`, {
    registration_status: targetReg,
    payment_status: targetPay,
    notes: verificationNotes.value,
  }, {
    preserveScroll: true,
    onSuccess: () => {
      activeDetailItem.value.registration_status = targetReg;
      activeDetailItem.value.payment_status = targetPay;
      activeDetailItem.value.verification_notes = verificationNotes.value;
      const idx = registrationsList.value.findIndex(r => r.id === activeDetailItem.value.id);
      if (idx !== -1) {
        registrationsList.value[idx].registration_status = targetReg;
        registrationsList.value[idx].payment_status = targetPay;
        registrationsList.value[idx].verification_notes = verificationNotes.value;
      }
      isProcessingVerification.value = false;
      showDetailModal.value = false;
      toast.success(`Verifikasi pendaftaran & pembayaran #${regCode} berhasil disimpan!`, 'Verifikasi Berhasil');
    },
    onError: () => {
      isProcessingVerification.value = false;
      toast.error(`Gagal memperbarui status registrasi #${regCode}.`, 'Gagal Verifikasi');
    }
  });
}

// Quick WhatsApp Notification Dispatcher via OpenWA
const isSendingManualWa = ref(false);

async function sendQuickWa(msgType, customText = '') {
  if (!activeDetailItem.value) return;
  if (!activeDetailItem.value.mentor_wa || activeDetailItem.value.mentor_wa === '-') {
    toast.error('Nomor WhatsApp koordinator tidak tersedia untuk pendaftar ini.');
    return;
  }

  isSendingManualWa.value = true;
  try {
    const res = await fetch('/admin/pengaturan/wa-gateway/send-manual', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
      },
      body: JSON.stringify({
        registration_id: activeDetailItem.value.id,
        message_type: msgType,
        custom_message: customText,
      }),
    });
    const data = await res.json();
    if (data.success) {
      toast.success('Notifikasi WhatsApp berhasil dikirim ke nomor koordinator!', 'Pesan Terkirim');
    } else {
      toast.error(data.message || 'Gagal mengirim pesan WhatsApp.');
    }
  } catch (err) {
    toast.error('Kesalahan koneksi ke server: ' + err.message);
  } finally {
    isSendingManualWa.value = false;
  }
}

// Listen to Reverb broadcast events
onMounted(() => {
  try {
    const echo = initEcho();
    if (echo) {
      echo.channel('admin.dashboard')
        .listen('.gate.logged', (data) => {
          if (data?.registration) {
            const idx = registrationsList.value.findIndex(r => r.id === data.registration.id);
            if (idx !== -1) {
              registrationsList.value[idx].checkin_status = data.registration.checkin_status;
            }
          }
        });
    }
  } catch (e) {}
});
</script>

<template>
  <VelzonLayout>
    <Head title="Data Delegasi Pendaftar Masuk | Velzon" />

    <!-- ============================================================== -->
    <!-- PAGE TITLE & BREADCRUMB                                        -->
    <!-- ============================================================== -->
    <div class="row mb-3 mb-sm-4 align-items-center g-2">
      <div class="col-12 col-md-6">
        <div class="d-flex align-items-center gap-2 mb-1">
          <Link href="/admin" class="text-muted text-decoration-none fs-12 fs-sm-13">Dashboard</Link>
          <span class="text-muted fs-11 fs-sm-12">/</span>
          <span class="text-dark fw-semibold fs-12 fs-sm-13">Data Pendaftar</span>
        </div>
        <h4 class="fs-16 fs-sm-18 fw-bold mb-1 text-dark">Data Delegasi Pendaftar Masuk</h4>
        <p class="text-muted mb-0 fs-12 fs-sm-13">
          Pantau seluruh kontingen pendaftar, periksa berkas persyaratan, dan kelola status verifikasi pembayaran.
        </p>
      </div>
      <div class="col-12 col-md-6 text-start text-md-end mt-2 mt-md-0 d-flex flex-wrap justify-content-start justify-content-md-end align-items-center gap-1.5">
        <button type="button" class="btn btn-sm btn-primary d-inline-flex align-items-center gap-1 shadow-sm fs-11 fs-sm-12" @click="openManualModal">
          <i class="ri-user-add-line"></i> + Input Manual (Meja Panitia)
        </button>
        <Link href="/admin/sekolah-terdaftar" class="btn btn-sm btn-info text-white d-inline-flex align-items-center gap-1 shadow-xs fs-11 fs-sm-12">
          <i class="ri-community-line"></i> Sekolah Terdaftar
        </Link>
        <Link href="/admin/lomba" class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1 fs-11 fs-sm-12">
          <i class="ri-medal-line"></i> Kelola Lomba
        </Link>
        <a href="/admin/export" class="btn btn-sm btn-success d-inline-flex align-items-center gap-1 shadow-sm fs-11 fs-sm-12" title="Download rekapitulasi data pendaftar dalam format Microsoft Excel (.xlsx)">
          <i class="ri-file-excel-2-line"></i> Export Excel (.xlsx)
        </a>
      </div>
    </div>

    <!-- ============================================================== -->
    <!-- 4 KPI SUMMARY METRIC CARDS (Responsive 2x2 on Mobile)          -->
    <!-- ============================================================== -->
    <div class="row g-2 g-sm-3 mb-4">
      <!-- Card 1: Total Pendaftar -->
      <div class="col-6 col-md-6 col-xl-3">
        <div class="card card-animate border-0 shadow-sm h-100 mb-0">
          <div class="card-body p-3">
            <div class="d-flex align-items-center justify-content-between">
              <div class="min-w-0">
                <p class="text-uppercase fw-semibold text-muted fs-11 fs-sm-12 mb-1 text-truncate">Total Delegasi</p>
                <h4 class="fs-18 fs-sm-22 fw-bold mb-0 text-dark">
                  {{ stats.total_registrations || registrationsList.length }}
                  <span class="fs-11 fs-sm-12 text-muted fw-normal">Peserta</span>
                </h4>
                <span class="badge bg-primary-subtle text-primary fs-10 fs-sm-11 mt-1.5 text-truncate d-inline-block max-w-100">
                  <i class="ri-team-line align-middle me-0.5"></i> Semua Cabang
                </span>
              </div>
              <div class="avatar-xs avatar-sm-sm flex-shrink-0 ms-2">
                <span class="avatar-title bg-primary-subtle text-primary rounded fs-18 fs-sm-20">
                  <i class="ri-user-star-line"></i>
                </span>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Card 2: Terverifikasi -->
      <div class="col-6 col-md-6 col-xl-3">
        <div class="card card-animate border-0 shadow-sm h-100 mb-0">
          <div class="card-body p-3">
            <div class="d-flex align-items-center justify-content-between">
              <div class="min-w-0">
                <p class="text-uppercase fw-semibold text-muted fs-11 fs-sm-12 mb-1 text-truncate">Terverifikasi Sah</p>
                <h4 class="fs-18 fs-sm-22 fw-bold mb-0 text-success">
                  {{ countVerified }}
                  <span class="fs-11 fs-sm-12 text-muted fw-normal">Delegasi</span>
                </h4>
                <span class="badge bg-success-subtle text-success fs-10 fs-sm-11 mt-1.5 text-truncate d-inline-block max-w-100">
                  <i class="ri-shield-check-line align-middle me-0.5"></i> Lengkap
                </span>
              </div>
              <div class="avatar-xs avatar-sm-sm flex-shrink-0 ms-2">
                <span class="avatar-title bg-success-subtle text-success rounded fs-18 fs-sm-20">
                  <i class="ri-checkbox-circle-line"></i>
                </span>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Card 3: Menunggu Verifikasi -->
      <div class="col-6 col-md-6 col-xl-3">
        <div class="card card-animate border-0 shadow-sm h-100 mb-0">
          <div class="card-body p-3">
            <div class="d-flex align-items-center justify-content-between">
              <div class="min-w-0">
                <p class="text-uppercase fw-semibold text-muted fs-11 fs-sm-12 mb-1 text-truncate">Perlu Review</p>
                <h4 class="fs-18 fs-sm-22 fw-bold mb-0 text-warning">
                  {{ countPending }}
                  <span class="fs-11 fs-sm-12 text-muted fw-normal">Delegasi</span>
                </h4>
                <span class="badge bg-warning-subtle text-warning fs-10 fs-sm-11 mt-1.5 text-truncate d-inline-block max-w-100">
                  <i class="ri-time-line align-middle me-0.5"></i> Tindakan
                </span>
              </div>
              <div class="avatar-xs avatar-sm-sm flex-shrink-0 ms-2">
                <span class="avatar-title bg-warning-subtle text-warning rounded fs-18 fs-sm-20">
                  <i class="ri-error-warning-line"></i>
                </span>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Card 4: Total Dana Masuk -->
      <div class="col-6 col-md-6 col-xl-3">
        <div class="card card-animate border-0 shadow-sm h-100 mb-0">
          <div class="card-body p-3">
            <div class="d-flex align-items-center justify-content-between">
              <div class="min-w-0">
                <p class="text-uppercase fw-semibold text-muted fs-11 fs-sm-12 mb-1 text-truncate">Dana Masuk</p>
                <h4 class="fs-18 fs-sm-22 fw-bold mb-0 text-dark">
                  {{ formatRupiah(stats.total_fee) }}
                </h4>
                <span class="badge bg-info-subtle text-info fs-10 fs-sm-11 mt-1.5 text-truncate d-inline-block max-w-100">
                  <i class="ri-wallet-3-line align-middle me-0.5"></i> Registrasi
                </span>
              </div>
              <div class="avatar-xs avatar-sm-sm flex-shrink-0 ms-2">
                <span class="avatar-title bg-info-subtle text-info rounded fs-18 fs-sm-20">
                  <i class="ri-money-dollar-circle-line"></i>
                </span>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- ============================================================== -->
    <!-- SECTION: DATA DELEGASI TABLE & FILTERS                         -->
    <!-- ============================================================== -->
    <div class="row">
      <div class="col-12">
        <div class="card border-0 shadow-sm">
          <!-- Card Header with Filters & Search (Responsive Mobile & Desktop) -->
          <div class="card-header bg-white border-bottom py-3">
            <div class="row align-items-center g-2.5">
              <div class="col-12 col-lg-5">
                <h5 class="card-title mb-0 fs-14 fw-bold text-dark d-flex align-items-center gap-2 flex-wrap">
                  <span class="d-inline-flex align-items-center">
                    <i class="ri-team-line text-primary me-1.5 fs-16"></i> Daftar Delegasi Kontingen Masuk
                  </span>
                  <span
                    v-if="hasSavedSession && (searchQuery || selectedStatus !== 'all' || selectedCompetition !== 'all' || lastViewedId)"
                    class="badge bg-info-subtle text-info fs-10 fw-normal"
                    v-tooltip="'Filter, halaman, & baris terakhir dilihat dipulihkan otomatis dari sesi'"
                  >
                    <i class="ri-history-line me-0.5"></i> Last View Aktif
                  </span>
                </h5>
                <span class="text-muted fs-11">Menampilkan {{ paginatedRegistrations.length }} dari {{ filteredRegistrations.length }} data (Total {{ registrationsList.length }})</span>
              </div>

              <!-- Filter Tabs & Inputs -->
              <div class="col-12 col-lg-7">
                <div class="d-flex flex-column flex-sm-row align-items-stretch align-items-sm-center justify-content-lg-end gap-2">
                  <!-- Search Box -->
                  <div class="position-relative flex-grow-1" style="min-width: 0;">
                    <input 
                      v-model="searchQuery"
                      type="text" 
                      class="form-control form-control-sm ps-4 w-100 fs-12" 
                      placeholder="Cari sekolah, ID, nama peserta..."
                    />
                    <i class="ri-search-line position-absolute top-50 start-0 translate-middle-y ms-2 text-muted fs-12"></i>
                  </div>

                  <!-- Competition Dropdown Filter -->
                  <div class="flex-grow-1 flex-sm-grow-0" style="min-width: min(230px, 100%);">
                    <CustomSelect
                      v-model="selectedCompetition"
                      :options="competitionFilterOptions"
                      size="sm"
                      searchable
                      search-placeholder="Cari cabang lomba..."
                    />
                  </div>

                  <button
                    v-if="searchQuery || selectedStatus !== 'all' || selectedCompetition !== 'all' || lastViewedId"
                    type="button"
                    class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center justify-content-center gap-1 flex-shrink-0"
                    @click="resetAllFilters"
                    v-tooltip="'Reset semua filter & hapus sesi tampilan terakhir'"
                  >
                    <i class="ri-refresh-line"></i>
                    <span>Reset</span>
                  </button>
                </div>
              </div>
            </div>

            <!-- Status Filter Pills (Touch Scrollable on Mobile) -->
            <div class="d-flex align-items-center justify-content-between gap-2 mt-3 pt-2.5 border-top flex-wrap flex-sm-nowrap">
              <div class="d-flex align-items-center gap-1.5 overflow-x-auto pb-1 text-nowrap scrollbar-none w-100 w-sm-auto">
                <button 
                  @click="selectedStatus = 'all'" 
                  class="btn btn-xs rounded-pill flex-shrink-0 px-2.5 py-1"
                  :class="selectedStatus === 'all' ? 'btn-primary' : 'btn-outline-secondary'"
                >
                  Semua ({{ countAll }})
                </button>
                <button 
                  @click="selectedStatus = 'Menunggu Verifikasi'" 
                  class="btn btn-xs rounded-pill flex-shrink-0 px-2.5 py-1"
                  :class="selectedStatus === 'Menunggu Verifikasi' ? 'btn-warning text-dark font-bold' : 'btn-outline-warning'"
                >
                  Menunggu Review ({{ countPending }})
                </button>
                <button 
                  @click="selectedStatus = 'Terverifikasi'" 
                  class="btn btn-xs rounded-pill flex-shrink-0 px-2.5 py-1"
                  :class="selectedStatus === 'Terverifikasi' ? 'btn-success' : 'btn-outline-success'"
                >
                  Terverifikasi ({{ countVerified }})
                </button>
                <button 
                  @click="selectedStatus = 'Ditolak'" 
                  class="btn btn-xs rounded-pill flex-shrink-0 px-2.5 py-1"
                  :class="selectedStatus === 'Ditolak' ? 'btn-danger' : 'btn-outline-danger'"
                >
                  Ditolak ({{ countRejected }})
                </button>
              </div>

              <div class="text-muted fs-11 d-none d-lg-block flex-shrink-0">
                <i class="ri-information-line text-info align-middle me-1"></i>
                Klik status untuk memverifikasi 1-klik secara instan
              </div>
            </div>
          </div>

          <!-- Card Body: Desktop Table (Visible on md and up) -->
          <div class="card-body p-0 d-none d-md-block">
            <div class="table-responsive">
              <table class="table table-hover align-middle table-nowrap mb-0">
                <thead class="table-light">
                  <tr>
                    <th scope="col" style="width: 50px;" class="text-center">#</th>
                    <th scope="col">Kode Registrasi</th>
                    <th scope="col">Nama Lembaga / Kontingen</th>
                    <th scope="col">Pendamping & Kontak</th>
                    <th scope="col">Cabang Lomba & Paket</th>
                    <th scope="col">Status Verifikasi</th>
                    <th scope="col" class="text-center">Gate Masuk</th>
                    <th scope="col" class="text-center">Aksi</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-if="filteredRegistrations.length === 0">
                    <td colspan="8" class="text-center py-5 text-muted fs-13">
                      <i class="ri-search-eye-line fs-28 d-block mb-1 text-muted"></i>
                      Tidak ada data pendaftaran yang sesuai dengan pencarian atau filter.
                    </td>
                  </tr>
                  <tr
                    v-for="(reg, idx) in paginatedRegistrations"
                    :key="reg.id"
                    :data-session-row-id="reg.id"
                    :class="{ 'table-last-viewed': String(lastViewedId) === String(reg.id) }"
                  >
                    <td class="text-center text-muted fs-12">{{ rowNumber(idx) }}</td>
                    <td>
                      <span class="fw-bold font-mono text-primary fs-12">{{ reg.reg_code }}</span>
                      <small class="d-block text-muted fs-10">{{ formatDate(reg.created_at) }}</small>
                      <span v-if="String(lastViewedId) === String(reg.id)" class="badge bg-primary-subtle text-primary fs-9 mt-0.5">
                        Terakhir dilihat
                      </span>
                    </td>
                    <td>
                      <Link
                        :href="getSchoolDetailUrl(reg.school_name)"
                        @click="markLastViewed(reg.id)"
                        class="fw-bold text-dark fs-13 text-decoration-none d-inline-flex align-items-center gap-1 school-link-hover"
                        v-tooltip="`Buka halaman detail khusus kontingen ${reg.school_name}`"
                      >
                        <span>{{ reg.school_name }}</span>
                        <i class="ri-arrow-right-up-line text-primary fs-13 opacity-75"></i>
                      </Link>
                      <small class="text-muted fs-11 truncate d-block" style="max-width: 240px;">
                        <i class="ri-user-line me-1"></i>{{ reg.participants_names }}
                      </small>
                    </td>
                    <td>
                      <div class="fw-semibold fs-12 text-dark">{{ reg.mentor_name }}</div>
                      <div class="d-flex flex-column gap-1 mt-1">
                        <a 
                          :href="getWaChatUrl(reg.mentor_wa, `Halo Bapak/Ibu ${reg.mentor_name || 'Pembina'} (${reg.school_name || ''}), kami dari Panitia Semarak Aliyah terkait pendaftaran (Kode: ${reg.reg_code}) pada cabang ${reg.competition_title || reg.competition_id}: `)" 
                          target="_blank" 
                          class="badge bg-success-subtle text-success fs-10 text-decoration-none d-inline-flex align-items-center gap-1 w-fit"
                          :title="`Kirim WhatsApp ke ${reg.mentor_name}`"
                        >
                          <i class="ri-whatsapp-line align-middle"></i> {{ reg.mentor_wa }}
                        </a>
                        <a 
                          v-if="reg.custom_fields?.contact_email || reg.custom_fields?.email" 
                          :href="`mailto:${reg.custom_fields?.contact_email || reg.custom_fields?.email}`" 
                          class="badge bg-info-subtle text-info fs-10 text-decoration-none d-inline-flex align-items-center gap-1 w-fit"
                          :title="`Kirim Email ke ${reg.custom_fields?.contact_email || reg.custom_fields?.email}`"
                        >
                          <i class="ri-mail-line align-middle"></i> {{ reg.custom_fields?.contact_email || reg.custom_fields?.email }}
                        </a>
                      </div>
                    </td>
                    <td>
                      <div class="fw-semibold fs-12 text-dark">{{ reg.competition_title || reg.competition_id }}</div>
                      <div class="d-flex align-items-center gap-1 mt-0.5 flex-wrap">
                        <span class="badge bg-light text-muted border fs-10">{{ reg.package_type }}</span>
                        <span class="text-muted fs-11">• {{ formatRupiah(reg.total_fee) }}</span>
                        <span 
                          v-if="reg.custom_fields && Object.keys(reg.custom_fields).length > 0" 
                          class="badge bg-warning-subtle text-warning border border-warning-subtle fs-10"
                          title="Pendaftar melengkapi berkas/pertanyaan khusus cabang"
                        >
                          <i class="ri-survey-line fs-10"></i> {{ Object.keys(reg.custom_fields).length }} Field Khusus
                        </span>
                      </div>
                    </td>
                    <td>
                      <div class="d-flex flex-column gap-1">
                        <!-- Verifikasi Pendaftaran -->
                        <div class="d-flex align-items-center gap-1">
                          <span class="text-muted fs-10" style="min-width: 44px;">Berkas:</span>
                          <span 
                            class="badge fs-10 px-1.5 py-0.5 cursor-pointer"
                            :class="{
                              'bg-success-subtle text-success': reg.registration_status === 'Terverifikasi',
                              'bg-warning-subtle text-warning': reg.registration_status === 'Menunggu Verifikasi',
                              'bg-danger-subtle text-danger': reg.registration_status === 'Ditolak'
                            }"
                            @click="openDetailModal(reg)"
                            title="Klik untuk ubah status pendaftaran"
                          >
                            <i 
                              class="align-middle me-0.5"
                              :class="{
                                'ri-checkbox-circle-line': reg.registration_status === 'Terverifikasi',
                                'ri-time-line': reg.registration_status === 'Menunggu Verifikasi',
                                'ri-close-circle-line': reg.registration_status === 'Ditolak'
                              }"
                            ></i>
                            {{ reg.registration_status || 'Menunggu' }}
                          </span>
                        </div>

                        <!-- Verifikasi Pembayaran -->
                        <div class="d-flex align-items-center gap-1">
                          <span class="text-muted fs-10" style="min-width: 44px;">Bayar:</span>
                          <span 
                            class="badge fs-10 px-1.5 py-0.5 cursor-pointer"
                            :class="{
                              'bg-success-subtle text-success': reg.payment_status === 'Terverifikasi',
                              'bg-warning-subtle text-warning': reg.payment_status === 'Menunggu Verifikasi',
                              'bg-danger-subtle text-danger': reg.payment_status === 'Ditolak'
                            }"
                            @click="toggleVerification(reg)"
                            title="Klik untuk toggle status pembayaran"
                          >
                            <i 
                              class="align-middle me-0.5"
                              :class="{
                                'ri-money-dollar-circle-line': reg.payment_status === 'Terverifikasi',
                                'ri-time-line': reg.payment_status === 'Menunggu Verifikasi',
                                'ri-close-circle-line': reg.payment_status === 'Ditolak'
                              }"
                            ></i>
                            {{ reg.payment_status || 'Menunggu' }}
                          </span>
                        </div>
                      </div>
                    </td>
                    <td class="text-center">
                      <span 
                        class="badge fs-10"
                        :class="reg.checkin_status === 'checked_in' ? 'bg-info-subtle text-info' : 'bg-light text-muted border'"
                      >
                        <i 
                          class="align-middle me-0.5"
                          :class="reg.checkin_status === 'checked_in' ? 'ri-qr-code-line' : 'ri-time-line'"
                        ></i>
                        {{ reg.checkin_status === 'checked_in' ? 'Masuk' : 'Belum' }}
                      </span>
                    </td>
                    <td class="text-center">
                      <div class="btn-group btn-group-sm">
                        <!-- 1-Click Quick Verify Toggle -->
                        <button 
                          type="button" 
                          class="btn btn-sm"
                          :class="(reg.payment_status === 'Terverifikasi' && reg.registration_status === 'Terverifikasi') ? 'btn-outline-warning' : 'btn-outline-success'"
                          @click="toggleVerification(reg)"
                          v-tooltip="(reg.payment_status === 'Terverifikasi' && reg.registration_status === 'Terverifikasi') ? 'Tarik Verifikasi' : 'Verifikasi Cepat Keduanya'"
                        >
                          <i :class="(reg.payment_status === 'Terverifikasi' && reg.registration_status === 'Terverifikasi') ? 'ri-close-line' : 'ri-check-line'"></i>
                        </button>

                        <!-- Aksi Cepat: Modal Detail -->
                        <button 
                          type="button" 
                          class="btn btn-sm btn-outline-primary"
                          @click="openDetailModal(reg)"
                          v-tooltip="'Aksi Cepat: Ringkasan & Verifikasi Modal'"
                        >
                          <i class="ri-eye-line"></i>
                        </button>

                        <!-- Ganti Cabang Perlombaan -->
                        <button 
                          type="button" 
                          class="btn btn-sm btn-outline-warning text-dark fw-bold"
                          @click="openSwitchCompModal(reg)"
                          v-tooltip="'Ganti Cabang Perlombaan Pendaftar Ini'"
                        >
                          <i class="ri-exchange-line"></i>
                        </button>

                        <!-- Cetak Nota Invoice / Kwitansi Resmi -->
                        <a 
                          :href="'/admin/invoice/' + reg.id" 
                          target="_blank" 
                          class="btn btn-sm btn-outline-secondary"
                          @click="markLastViewed(reg.id)"
                          v-tooltip="'Cetak Nota Tagihan / Kwitansi Resmi (A4)'"
                        >
                          <i class="ri-file-paper-2-line"></i>
                        </a>

                        <!-- Cetak Formulir Pendaftaran Peserta -->
                        <a 
                          :href="'/admin/pendaftar/' + reg.id + '/cetak-formulir'" 
                          target="_blank" 
                          class="btn btn-sm btn-outline-primary"
                          @click="markLastViewed(reg.id)"
                          v-tooltip="'Cetak Formulir Pendaftaran & Biodata Peserta (A4)'"
                        >
                          <i class="ri-printer-line"></i>
                        </a>

                        <!-- Download PDF Formulir -->
                        <a 
                          :href="'/admin/pendaftar/' + reg.id + '/download-formulir-pdf'" 
                          class="btn btn-sm btn-outline-danger"
                          @click="markLastViewed(reg.id)"
                          v-tooltip="'Download PDF Formulir Pendaftaran (A4 Murni)'"
                        >
                          <i class="ri-file-pdf-2-line"></i>
                        </a>

                        <!-- Halaman Penuh: Verifikasi Detail & Formulir Cabang -->
                        <Link 
                          :href="'/admin/pendaftar/' + reg.id" 
                          @click="markLastViewed(reg.id)"
                          class="btn btn-sm btn-outline-info"
                          v-tooltip="'Buka Halaman Khusus Verifikasi Mendetail & Output Form Builder'"
                        >
                          <i class="ri-survey-line"></i>
                        </Link>

                        <!-- Hapus Delegasi Pendaftar Masuk (Super Admin) -->
                        <button 
                          v-if="canDelete"
                          type="button" 
                          class="btn btn-sm btn-outline-danger"
                          @click="deleteRegistration(reg)"
                          v-tooltip="'Hapus Delegasi Pendaftar Ini (Super Admin)'"
                        >
                          <i class="ri-delete-bin-line"></i>
                        </button>
                      </div>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>

          <!-- Card Body: Mobile Dedicated Cards View (Visible on < md) -->
          <div class="card-body p-2.5 p-sm-3 d-block d-md-none bg-light/30">
            <!-- Empty State -->
            <div v-if="filteredRegistrations.length === 0" class="text-center py-5 bg-white rounded-3 border text-muted fs-12">
              <i class="ri-search-eye-line fs-28 d-block mb-1 text-muted"></i>
              Tidak ada data pendaftaran yang sesuai dengan pencarian atau filter.
            </div>

            <!-- Mobile Registration Cards List -->
            <div v-else class="d-flex flex-column gap-2.5">
              <div 
                v-for="(reg, idx) in paginatedRegistrations" 
                :key="reg.id"
                class="card border rounded-3 shadow-none bg-white p-3 mb-0 transition-all"
                :class="{ 'border-primary': String(lastViewedId) === String(reg.id) }"
              >
                <!-- Top Row: #, Code, Date, Gate Masuk Badge -->
                <div class="d-flex align-items-center justify-content-between pb-2 mb-2 border-bottom">
                  <div class="d-flex align-items-center gap-1.5 min-w-0">
                    <span class="badge bg-light text-muted font-monospace fs-10 px-1.5 py-0.5">#{{ rowNumber(idx) }}</span>
                    <span class="fw-bold font-mono text-primary fs-12 text-truncate">{{ reg.reg_code }}</span>
                    <small class="text-muted fs-10 text-nowrap">• {{ formatDate(reg.created_at) }}</small>
                  </div>
                  <span 
                    class="badge fs-10 px-2 py-0.5 rounded-pill flex-shrink-0"
                    :class="reg.checkin_status === 'checked_in' ? 'bg-info-subtle text-info' : 'bg-light text-muted border'"
                    v-tooltip="'Status Gate Check-in Peserta'"
                  >
                    <i 
                      class="align-middle me-0.5"
                      :class="reg.checkin_status === 'checked_in' ? 'ri-qr-code-line' : 'ri-time-line'"
                    ></i>
                    {{ reg.checkin_status === 'checked_in' ? 'Gate Masuk' : 'Belum Gate' }}
                  </span>
                </div>

                <!-- School Name -->
                <div class="mb-2">
                  <h6 class="fs-13 fw-bold text-dark mb-1">
                    <Link
                      :href="getSchoolDetailUrl(reg.school_name)"
                      @click="markLastViewed(reg.id)"
                      class="d-inline-flex align-items-center gap-1.5 text-dark text-decoration-none school-link-hover"
                      v-tooltip="`Buka halaman detail kontingen ${reg.school_name}`"
                    >
                      <i class="ri-community-line text-primary fs-15 flex-shrink-0"></i>
                      <span class="text-truncate">{{ reg.school_name }}</span>
                      <i class="ri-arrow-right-up-line text-primary fs-12"></i>
                    </Link>
                  </h6>
                  <div class="d-flex align-items-center gap-1.5 flex-wrap fs-11">
                    <span class="badge bg-primary-subtle text-primary fw-semibold">
                      <i class="ri-medal-line me-0.5"></i> {{ reg.competition_title || reg.competition_id }}
                    </span>
                    <span class="badge bg-light text-muted border">{{ reg.package_type }}</span>
                    <span v-if="reg.total_fee" class="badge bg-success-subtle text-success font-monospace">
                      {{ formatRupiah(reg.total_fee) }}
                    </span>
                    <span 
                      v-if="reg.custom_fields && Object.keys(reg.custom_fields).length > 0" 
                      class="badge bg-warning-subtle text-warning border border-warning-subtle"
                      title="Pendaftar melengkapi berkas/pertanyaan khusus cabang"
                    >
                      <i class="ri-survey-line fs-10"></i> {{ Object.keys(reg.custom_fields).length }} Field Khusus
                    </span>
                  </div>
                </div>

                <!-- Delegation Participants Preview -->
                <div v-if="reg.participants_names" class="mb-2 p-2 rounded-2 bg-light border fs-11 text-muted">
                  <div class="fw-bold text-dark mb-0.5 d-flex align-items-center gap-1">
                    <i class="ri-user-star-line text-warning"></i> Delegasi Siswa:
                  </div>
                  <div style="display: -webkit-box; -webkit-line-clamp: 2; line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; line-height: 1.4;">
                    {{ reg.participants_names }}
                  </div>
                </div>

                <!-- Mentor & Contacts (WA & Email) -->
                <div class="d-flex flex-wrap align-items-center justify-content-between pt-1 mb-2 gap-1.5 fs-11">
                  <div class="d-flex align-items-center gap-1 min-w-0 text-muted">
                    <i class="ri-user-follow-line flex-shrink-0"></i>
                    <span class="text-truncate fw-medium text-dark">{{ reg.mentor_name || 'Tanpa Pendamping' }}</span>
                  </div>
                  <div class="d-flex align-items-center gap-1 flex-wrap">
                    <a 
                      v-if="reg.mentor_wa"
                      :href="getWaChatUrl(reg.mentor_wa, `Halo Bapak/Ibu ${reg.mentor_name || 'Pembina'} (${reg.school_name || ''}), kami dari Panitia Semarak Aliyah terkait pendaftaran (Kode: ${reg.reg_code}) pada cabang ${reg.competition_title || reg.competition_id}: `)" 
                      target="_blank" 
                      class="badge bg-success-subtle text-success border border-success-subtle text-decoration-none d-inline-flex align-items-center gap-1 px-2 py-1 rounded-pill flex-shrink-0"
                      title="Hubungi WhatsApp"
                    >
                      <i class="ri-whatsapp-line"></i> {{ reg.mentor_wa }}
                    </a>
                    <a 
                      v-if="reg.custom_fields?.contact_email || reg.custom_fields?.email" 
                      :href="`mailto:${reg.custom_fields?.contact_email || reg.custom_fields?.email}`" 
                      class="badge bg-info-subtle text-info border border-info-subtle text-decoration-none d-inline-flex align-items-center gap-1 px-2 py-1 rounded-pill flex-shrink-0"
                      title="Kirim Email"
                    >
                      <i class="ri-mail-line"></i> Email
                    </a>
                  </div>
                </div>

                <!-- Dual Verification Status Badges (Berkas & Bayar) with 1-click Modal / Toggle -->
                <div class="p-2 rounded-2 bg-light border mb-2.5 d-flex align-items-center justify-content-between gap-2 flex-wrap">
                  <!-- Verifikasi Berkas -->
                  <div class="d-flex align-items-center gap-1">
                    <span class="text-muted fs-10">Berkas:</span>
                    <span 
                      class="badge fs-10 px-2 py-0.5 cursor-pointer rounded-pill"
                      :class="{
                        'bg-success-subtle text-success': reg.registration_status === 'Terverifikasi',
                        'bg-warning-subtle text-warning': reg.registration_status === 'Menunggu Verifikasi',
                        'bg-danger-subtle text-danger': reg.registration_status === 'Ditolak'
                      }"
                      @click="openDetailModal(reg)"
                      title="Klik untuk ubah status pendaftaran"
                    >
                      <i 
                        class="align-middle me-0.5"
                        :class="{
                          'ri-checkbox-circle-line': reg.registration_status === 'Terverifikasi',
                          'ri-time-line': reg.registration_status === 'Menunggu Verifikasi',
                          'ri-close-circle-line': reg.registration_status === 'Ditolak'
                        }"
                      ></i>
                      {{ reg.registration_status || 'Menunggu' }}
                    </span>
                  </div>

                  <!-- Verifikasi Pembayaran -->
                  <div class="d-flex align-items-center gap-1">
                    <span class="text-muted fs-10">Bayar:</span>
                    <span 
                      class="badge fs-10 px-2 py-0.5 cursor-pointer rounded-pill"
                      :class="{
                        'bg-success-subtle text-success': reg.payment_status === 'Terverifikasi',
                        'bg-warning-subtle text-warning': reg.payment_status === 'Menunggu Verifikasi',
                        'bg-danger-subtle text-danger': reg.payment_status === 'Ditolak'
                      }"
                      @click="toggleVerification(reg)"
                      title="Klik untuk toggle status pembayaran"
                    >
                      <i 
                        class="align-middle me-0.5"
                        :class="{
                          'ri-money-dollar-circle-line': reg.payment_status === 'Terverifikasi',
                          'ri-time-line': reg.payment_status === 'Menunggu Verifikasi',
                          'ri-close-circle-line': reg.payment_status === 'Ditolak'
                        }"
                      ></i>
                      {{ reg.payment_status || 'Menunggu' }}
                    </span>
                  </div>
                </div>

                <!-- Complete Action Buttons: 4 features intact and touch-friendly -->
                <div class="pt-2 border-top d-flex align-items-center gap-1.5">
                  <!-- 1-Click Quick Verify Toggle Button -->
                  <button 
                    type="button" 
                    class="btn btn-xs flex-grow-1 d-inline-flex align-items-center justify-content-center gap-1 py-1.5 rounded-2 font-medium"
                    :class="(reg.payment_status === 'Terverifikasi' && reg.registration_status === 'Terverifikasi') ? 'btn-outline-warning' : 'btn-success text-white'"
                    @click="toggleVerification(reg)"
                    :title="(reg.payment_status === 'Terverifikasi' && reg.registration_status === 'Terverifikasi') ? 'Tarik Verifikasi' : 'Verifikasi Cepat Keduanya'"
                  >
                    <i :class="(reg.payment_status === 'Terverifikasi' && reg.registration_status === 'Terverifikasi') ? 'ri-close-line' : 'ri-check-line'"></i>
                    <span>{{ (reg.payment_status === 'Terverifikasi' && reg.registration_status === 'Terverifikasi') ? 'Tarik' : 'Verifikasi Cepat' }}</span>
                  </button>

                  <!-- Modal Detail Review Button -->
                  <button 
                    type="button" 
                    class="btn btn-xs btn-outline-primary flex-grow-1 d-inline-flex align-items-center justify-content-center gap-1 py-1.5 rounded-2 font-medium"
                    @click="openDetailModal(reg)"
                    title="Aksi Cepat: Ringkasan & Verifikasi Modal"
                  >
                    <i class="ri-eye-line"></i>
                    <span>Review</span>
                  </button>

                  <!-- Cetak Nota Invoice / Kwitansi Resmi -->
                  <a 
                    :href="'/admin/invoice/' + reg.id" 
                    target="_blank" 
                    class="btn btn-xs btn-outline-secondary px-2.5 py-1.5 rounded-2 text-muted flex-shrink-0"
                    title="Cetak Nota Tagihan / Kwitansi Resmi (A4)"
                  >
                    <i class="ri-file-paper-2-line fs-14"></i>
                  </a>

                  <!-- Cetak Formulir Peserta -->
                  <a 
                    :href="'/admin/pendaftar/' + reg.id + '/cetak-formulir'" 
                    target="_blank" 
                    class="btn btn-xs btn-outline-primary px-2.5 py-1.5 rounded-2 flex-shrink-0"
                    title="Cetak Formulir Pendaftaran Peserta (A4)"
                  >
                    <i class="ri-printer-line fs-14"></i>
                  </a>

                  <!-- Download PDF Formulir -->
                  <a 
                    :href="'/admin/pendaftar/' + reg.id + '/download-formulir-pdf'" 
                    class="btn btn-xs btn-outline-danger px-2.5 py-1.5 rounded-2 flex-shrink-0"
                    title="Download PDF Formulir Pendaftaran"
                  >
                    <i class="ri-file-pdf-2-line fs-14"></i>
                  </a>

                  <!-- Ganti Cabang Lomba -->
                  <button 
                    type="button" 
                    class="btn btn-xs btn-outline-warning text-dark px-2.5 py-1.5 rounded-2 flex-shrink-0"
                    @click="openSwitchCompModal(reg)"
                    title="Ganti Cabang Perlombaan"
                  >
                    <i class="ri-exchange-line fs-14"></i>
                  </button>

                  <!-- Halaman Penuh: Verifikasi Detail & Formulir Cabang -->
                  <Link 
                    :href="'/admin/pendaftar/' + reg.id" 
                    @click="markLastViewed(reg.id)"
                    class="btn btn-xs btn-outline-info px-2.5 py-1.5 rounded-2 flex-shrink-0"
                    v-tooltip="'Buka Halaman Khusus Verifikasi Mendetail & Output Form Builder'"
                  >
                    <i class="ri-survey-line fs-14"></i>
                  </Link>

                  <!-- Hapus Delegasi Pendaftar Masuk (Super Admin) -->
                  <button 
                    v-if="canDelete"
                    type="button" 
                    class="btn btn-xs btn-outline-danger px-2.5 py-1.5 rounded-2 flex-shrink-0"
                    @click="deleteRegistration(reg)"
                    v-tooltip="'Hapus Delegasi Ini'"
                  >
                    <i class="ri-delete-bin-line fs-14"></i>
                  </button>
                </div>
              </div>
            </div>
          </div>

          <!-- Card Footer: Pagination & Per-Page Session Control -->
          <div class="card-footer bg-white border-top py-3">
            <div class="d-flex flex-column flex-sm-row align-items-center justify-content-between gap-3">
              <div class="d-flex align-items-center gap-3 flex-wrap">
                <span class="text-muted fs-12">
                  Menampilkan
                  <strong class="text-dark">
                    {{ filteredRegistrations.length > 0 ? (perPage === 'all' ? 1 : (safeCurrentPage - 1) * Number(perPage) + 1) : 0 }}
                  </strong>
                  -
                  <strong class="text-dark">
                    {{ perPage === 'all' ? filteredRegistrations.length : Math.min(safeCurrentPage * Number(perPage), filteredRegistrations.length) }}
                  </strong>
                  dari
                  <strong class="text-dark">{{ filteredRegistrations.length }}</strong> delegasi
                </span>

                <div class="d-flex align-items-center gap-1.5">
                  <span class="text-muted fs-11">Baris:</span>
                  <div style="width: 120px;">
                    <CustomSelect
                      v-model="perPage"
                      :options="perPageOptions"
                      size="xs"
                    />
                  </div>
                </div>
              </div>

              <div v-if="totalPages > 1" class="d-flex align-items-center gap-1">
                <button
                  type="button"
                  class="btn btn-sm btn-outline-secondary"
                  :disabled="safeCurrentPage === 1"
                  @click="goToPage(safeCurrentPage - 1)"
                  v-tooltip="'Halaman Sebelumnya'"
                >
                  <i class="ri-arrow-left-s-line"></i>
                </button>
                <span class="px-2 fs-12 text-muted font-monospace">
                  {{ safeCurrentPage }} / {{ totalPages }}
                </span>
                <button
                  type="button"
                  class="btn btn-sm btn-outline-secondary"
                  :disabled="safeCurrentPage === totalPages"
                  @click="goToPage(safeCurrentPage + 1)"
                  v-tooltip="'Halaman Berikutnya'"
                >
                  <i class="ri-arrow-right-s-line"></i>
                </button>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- ============================================================== -->
    <!-- MODAL: DETAIL PENDAFTARAN & VERIFIKASI BERKAS                  -->
    <!-- ============================================================== -->
    <div 
      v-if="showDetailModal && activeDetailItem" 
      class="modal fade show d-block" 
      tabindex="-1" 
      style="background: rgba(0,0,0,0.55); z-index: 1060; overflow-y: auto;"
    >
      <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg my-2 my-sm-auto">
        <div class="modal-content border-0 shadow-lg">
          <div class="modal-header bg-light border-bottom d-flex flex-wrap align-items-center justify-content-between gap-2 py-2.5 px-3 px-sm-4">
            <div class="d-flex align-items-center gap-2 min-w-0">
              <span class="badge bg-primary fs-11 fs-sm-12 font-mono flex-shrink-0">{{ activeDetailItem.reg_code }}</span>
              <div class="min-w-0">
                <h5 class="modal-title fs-13 fs-sm-14 fw-bold text-dark mb-0 text-truncate">Aksi Cepat: Detail Pendaftar</h5>
                <span class="fs-10 text-muted d-none d-sm-block">Ringkasan kilat delegasi</span>
              </div>
            </div>
            <div class="d-flex align-items-center gap-1.5 ms-auto">
              <Link 
                :href="'/admin/pendaftar/' + activeDetailItem.id" 
                class="btn btn-xs btn-primary d-inline-flex align-items-center gap-1 shadow-sm fs-11"
                title="Buka halaman khusus verifikasi detail dengan seluruh output formulir cabang lomba"
              >
                <i class="ri-survey-line"></i> <span class="d-none d-sm-inline">Buka</span> Verifikasi Lengkap
              </Link>
              <button type="button" class="btn-close ms-1" @click="showDetailModal = false"></button>
            </div>
          </div>

          <div class="modal-body p-3 p-sm-4">
            <div class="row g-3 g-sm-4">
              <!-- Left Column: School & Mentor Info -->
              <div class="col-12 col-md-6 border-md-end border-bottom border-md-bottom-0 pb-3 pb-md-0">
                <h6 class="fs-13 fw-bold text-dark mb-3 text-uppercase" style="letter-spacing: 0.5px;">
                  <i class="ri-community-line text-primary me-1"></i> Informasi Lembaga & Pendamping
                </h6>

                <div class="mb-3">
                  <label class="form-label text-muted fs-11 text-uppercase mb-0">Nama Lembaga / Sekolah</label>
                  <div>
                    <Link
                      :href="getSchoolDetailUrl(activeDetailItem.school_name)"
                      @click="markLastViewed(activeDetailItem.id)"
                      class="fw-bold fs-14 text-primary text-decoration-none d-inline-flex align-items-center gap-1"
                      v-tooltip="'Buka halaman khusus detail kontingen sekolah ini'"
                    >
                      <span>{{ activeDetailItem.school_name }}</span>
                      <i class="ri-external-link-line fs-13"></i>
                    </Link>
                  </div>
                </div>

                <div class="mb-3">
                  <label class="form-label text-muted fs-11 text-uppercase mb-0">Guru / Pembina Pendamping</label>
                  <p class="fw-semibold fs-13 text-dark mb-0">{{ activeDetailItem.mentor_name }}</p>
                </div>

                <div class="mb-3">
                  <label class="form-label text-muted fs-11 text-uppercase mb-0">Nomor Kontak WhatsApp</label>
                  <div class="mt-1">
                    <a 
                      :href="getWaChatUrl(activeDetailItem.mentor_wa, `Halo Bapak/Ibu ${activeDetailItem.mentor_name || 'Pembina'} (${activeDetailItem.school_name || ''}), kami dari Panitia Semarak Aliyah terkait pendaftaran (Kode: ${activeDetailItem.reg_code}) pada cabang ${activeDetailItem.competition_title || activeDetailItem.competition_id}: `)" 
                      target="_blank" 
                      class="btn btn-xs btn-success d-inline-flex align-items-center gap-1"
                    >
                      <i class="ri-whatsapp-line"></i> Hubungi WA: {{ activeDetailItem.mentor_wa }}
                    </a>
                  </div>
                </div>

                <div class="mb-3">
                  <label class="form-label text-muted fs-11 text-uppercase mb-0">Cabang Lomba Terdaftar</label>
                  <p class="fw-bold fs-13 text-primary mb-0">{{ activeDetailItem.competition_title || activeDetailItem.competition_id }}</p>
                  <small class="badge bg-secondary-subtle text-secondary fs-10 mt-1">{{ activeDetailItem.package_type }}</small>
                </div>

                <div>
                  <label class="form-label text-muted fs-11 text-uppercase mb-0">Total Biaya Pendaftaran</label>
                  <h5 class="fw-bold text-dark mb-0">{{ formatRupiah(activeDetailItem.total_fee) }}</h5>
                </div>

                <!-- Custom Fields from Form Builder -->
                <div v-if="activeDetailItem.custom_fields && Object.keys(activeDetailItem.custom_fields).length > 0" class="mt-4 pt-3 border-top">
                  <h6 class="fs-12 fw-bold text-dark mb-2 text-uppercase d-flex align-items-center gap-1.5" style="letter-spacing: 0.5px;">
                    <i class="ri-survey-line text-warning"></i> Data Persyaratan Khusus Cabang
                  </h6>

                  <div class="d-flex flex-column gap-2">
                    <div 
                      v-for="(val, key) in activeDetailItem.custom_fields" 
                      :key="key"
                      class="p-2.5 rounded bg-light border text-start fs-12"
                    >
                      <div class="text-muted fs-11 fw-semibold text-uppercase mb-1">
                        {{ key.replace(/_/g, ' ') }}
                      </div>
                      
                      <!-- File Type with Download Link -->
                      <div v-if="typeof val === 'object' && val !== null && val.url">
                        <a 
                          :href="val.url" 
                          target="_blank" 
                          class="btn btn-xs btn-outline-primary d-inline-flex align-items-center gap-1.5"
                        >
                          <i class="ri-download-cloud-2-line"></i>
                          <span>{{ val.name || 'Lihat / Unduh Berkas' }}</span>
                          <span v-if="val.size" class="badge bg-secondary-subtle text-secondary fs-10 font-mono">
                            {{ (val.size / 1024 / 1024).toFixed(2) }} MB
                          </span>
                        </a>
                      </div>

                      <!-- Array Checkboxes, Multi-Files or Coordinators -->
                      <div v-else-if="Array.isArray(val)" class="fw-semibold text-dark">
                        <!-- Multi-File List -->
                        <div v-if="val.length > 0 && typeof val[0] === 'object' && val[0] !== null && val[0].url" class="d-flex flex-column gap-1.5">
                          <div v-for="(fItem, fIdx) in val" :key="fIdx">
                            <a 
                              :href="fItem.url" 
                              target="_blank" 
                              class="btn btn-xs btn-outline-primary d-inline-flex align-items-center gap-1.5"
                            >
                              <i class="ri-download-cloud-2-line"></i>
                              <span>{{ fItem.name || ('Berkas #' + (fIdx + 1)) }}</span>
                              <span v-if="fItem.size" class="badge bg-secondary-subtle text-secondary fs-10 font-mono">
                                {{ (fItem.size / 1024 / 1024).toFixed(2) }} MB
                              </span>
                            </a>
                          </div>
                        </div>
                        <div v-else-if="key === 'coordinators'" class="d-flex flex-column gap-1">
                          <div v-for="(c, cI) in val" :key="cI" class="p-1.5 bg-white rounded border fs-11">
                            <strong>{{ c.name || c.nama || ('Pendamping ' + (cI + 1)) }}</strong> - {{ c.role || c.jabatan || 'Guru Pendamping' }}
                            <span v-if="c.wa || c.phone" class="text-muted"> (WA: {{ c.wa || c.phone }})</span>
                          </div>
                        </div>
                        <span v-else>{{ val.join(', ') }}</span>
                      </div>

                      <!-- URL Link -->
                      <div v-else-if="typeof val === 'string' && (val.startsWith('http://') || val.startsWith('https://'))">
                        <a :href="val" target="_blank" class="text-primary text-decoration-underline d-inline-flex align-items-center gap-1">
                          <i class="ri-external-link-line"></i> {{ val }}
                        </a>
                      </div>

                      <!-- Email Link -->
                      <div v-else-if="typeof val === 'string' && /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(val)">
                        <a :href="`mailto:${val}`" class="text-info text-decoration-underline d-inline-flex align-items-center gap-1">
                          <i class="ri-mail-line"></i> {{ val }}
                        </a>
                      </div>

                      <!-- Text / Other -->
                      <div v-else class="fw-semibold text-dark whitespace-pre-line">
                        {{ val || '-' }}
                      </div>
                    </div>
                  </div>
                </div>
              </div>

              <!-- Right Column: Participants List & 2 Verifications Decision -->
              <div class="col-md-6">
                <h6 class="fs-13 fw-bold text-dark mb-3 text-uppercase" style="letter-spacing: 0.5px;">
                  <i class="ri-user-star-line text-primary me-1"></i> Daftar Nama Delegasi
                </h6>

                <div class="p-3 bg-light rounded border mb-3">
                  <div class="fw-medium fs-12 text-dark whitespace-pre-line" style="line-height: 1.6;">
                    {{ activeDetailItem.participants_names }}
                  </div>
                </div>

                <!-- Paket All-In Notice if Applicable -->
                <div v-if="activeDetailItem.package_type === 'Paket All-In'" class="alert alert-warning py-2.5 px-3 mb-3 border-warning-subtle">
                  <div class="d-flex align-items-center gap-1.5 fw-bold text-dark fs-12 mb-1">
                    <i class="ri-vip-crown-fill text-warning fs-14"></i>
                    <span>Paket All-In Komplit Sekolah</span>
                  </div>
                  <p class="text-muted fs-11 mb-0" style="line-height: 1.45;">
                    Jika <strong>Verifikasi Pendaftaran</strong> & <strong>Verifikasi Pembayaran</strong> keduanya disetujui ("Terverifikasi"), sekolah ini berhak mengisi delegasi di seluruh cabang lomba lainnya tanpa biaya pendaftaran (Rp 0).
                  </p>
                </div>

                <!-- 2 VERIFIKASI SEPARATE CONTROLS -->
                <div class="p-3 rounded border bg-light mb-3">
                  <div class="fw-bold fs-12 text-dark text-uppercase mb-2.5 d-flex align-items-center gap-1">
                    <i class="ri-shield-check-line text-primary"></i> Keputusan 2 Verifikasi Panitia
                  </div>

                  <!-- Control 1: Verifikasi Pendaftaran -->
                  <div class="mb-3">
                    <label class="form-label fs-11 fw-semibold text-muted text-uppercase mb-1 d-flex justify-content-between">
                      <span>1. Verifikasi Pendaftaran (Berkas & Kontingen)</span>
                      <span 
                        class="badge fs-10 px-1.5"
                        :class="{
                          'bg-success text-white': detailRegistrationStatus === 'Terverifikasi',
                          'bg-warning text-dark': detailRegistrationStatus === 'Menunggu Verifikasi',
                          'bg-danger text-white': detailRegistrationStatus === 'Ditolak'
                        }"
                      >
                        {{ detailRegistrationStatus }}
                      </span>
                    </label>
                    <CustomSelect v-model="detailRegistrationStatus" size="sm">
                      <option value="Terverifikasi">Terverifikasi (Data & Berkas Sah)</option>
                      <option value="Menunggu Verifikasi">Menunggu Verifikasi Tambahan</option>
                      <option value="Ditolak">Ditolak / Data Tidak Sesuai</option>
                    </CustomSelect>
                  </div>

                  <!-- Control 2: Verifikasi Pembayaran -->
                  <div class="mb-2">
                    <label class="form-label fs-11 fw-semibold text-muted text-uppercase mb-1 d-flex justify-content-between">
                      <span>2. Verifikasi Pembayaran (Transfer Bank)</span>
                      <span 
                        class="badge fs-10 px-1.5"
                        :class="{
                          'bg-success text-white': detailPaymentStatus === 'Terverifikasi',
                          'bg-warning text-dark': detailPaymentStatus === 'Menunggu Verifikasi',
                          'bg-danger text-white': detailPaymentStatus === 'Ditolak'
                        }"
                      >
                        {{ detailPaymentStatus }}
                      </span>
                    </label>
                    <CustomSelect v-model="detailPaymentStatus" size="sm">
                      <option value="Terverifikasi">Terverifikasi (Lunas / Transfer Diterima)</option>
                      <option value="Menunggu Verifikasi">Menunggu Konfirmasi Transfer</option>
                      <option value="Ditolak">Ditolak / Belum Ada Dana Masuk</option>
                    </CustomSelect>
                  </div>
                </div>

                <!-- Verification Notes Input -->
                <div class="mb-3">
                  <label class="form-label fs-12 fw-semibold text-dark">Catatan Verifikasi Panitia</label>
                  <textarea 
                    v-model="verificationNotes" 
                    rows="2" 
                    class="form-control fs-12"
                    placeholder="Contoh: Bukti transfer valid BSI, berkas lengkap..."
                  ></textarea>
                </div>

                <!-- Action Buttons -->
                <div class="d-flex flex-column gap-2">
                  <button 
                    type="button" 
                    class="btn btn-primary d-flex align-items-center justify-content-center gap-1.5 w-100"
                    :disabled="isProcessingVerification"
                    @click="submitVerificationDecision()"
                  >
                    <i class="ri-save-line"></i>
                    {{ isProcessingVerification ? 'Menyimpan...' : 'Simpan Keputusan Verifikasi' }}
                  </button>

                  <div class="d-flex gap-2">
                    <button 
                      type="button" 
                      class="btn btn-success flex-1 d-flex align-items-center justify-content-center gap-1 btn-sm"
                      :disabled="isProcessingVerification"
                      @click="submitVerificationDecision('Terverifikasi', 'Terverifikasi')"
                      title="Setujui Verifikasi Pendaftaran & Pembayaran Sekaligus"
                    >
                      <i class="ri-check-double-line"></i>
                      Setujui Keduanya
                    </button>

                    <button 
                      type="button" 
                      class="btn btn-danger flex-1 d-flex align-items-center justify-content-center gap-1 btn-sm"
                      :disabled="isProcessingVerification"
                      @click="submitVerificationDecision('Ditolak', 'Ditolak')"
                      title="Tolak Pendaftaran & Pembayaran"
                    >
                      <i class="ri-close-circle-line"></i>
                      Tolak Berkas
                    </button>
                  </div>

                  <!-- Quick WhatsApp Dispatcher via OpenWA -->
                  <div class="p-2.5 rounded border border-success-subtle bg-success-subtle mt-2">
                    <div class="d-flex align-items-center justify-content-between mb-1.5">
                      <div class="fw-bold fs-11 text-success d-flex align-items-center gap-1">
                        <i class="ri-whatsapp-line fs-14"></i> Kirim Notifikasi WA (OpenWA)
                      </div>
                      <span class="fs-10 text-muted font-monospace">{{ activeDetailItem.mentor_wa }}</span>
                    </div>
                    <div class="d-flex flex-wrap gap-1.5">
                      <button
                        type="button"
                        class="btn btn-sm btn-outline-success py-1 px-2 fs-10 rounded-pill d-flex align-items-center gap-1"
                        :disabled="isSendingManualWa"
                        @click="sendQuickWa('tpl_reg')"
                        title="Kirim pesan bahwa berkas sudah diverifikasi resmi"
                      >
                        <i class="ri-file-check-line"></i> Notif Berkas
                      </button>
                      <button
                        type="button"
                        class="btn btn-sm btn-outline-success py-1 px-2 fs-10 rounded-pill d-flex align-items-center gap-1"
                        :disabled="isSendingManualWa"
                        @click="sendQuickWa('tpl_pay')"
                        title="Kirim pesan bahwa pembayaran sudah lunas terverifikasi"
                      >
                        <i class="ri-secure-payment-line"></i> Notif Lunas
                      </button>
                      <button
                        type="button"
                        class="btn btn-sm btn-outline-secondary py-1 px-2 fs-10 rounded-pill d-flex align-items-center gap-1"
                        :disabled="isSendingManualWa"
                        @click="sendQuickWa('tpl_welcome')"
                        title="Kirim ulang bukti registrasi awal"
                      >
                        <i class="ri-refresh-line"></i> Resend Reg
                      </button>
                    </div>
                  </div>
                </div>
              </div>
            </div>
          </div>

          <div class="modal-footer bg-light border-top py-2.5 px-3 px-sm-4 d-flex flex-column flex-sm-row align-items-stretch align-items-sm-center justify-content-between gap-2">
            <div class="d-flex align-items-center gap-2 flex-wrap">
              <a 
                :href="'/admin/invoice/' + activeDetailItem.id" 
                target="_blank" 
                class="btn btn-sm btn-outline-primary d-inline-flex align-items-center justify-content-center gap-1.5 flex-grow-1 flex-sm-grow-0"
                title="Cetak Nota Tagihan / Kwitansi Resmi"
              >
                <i class="ri-file-paper-2-line"></i>
                <span>Cetak Nota / Kwitansi</span>
              </a>
              <Link 
                :href="'/admin/pendaftar/' + activeDetailItem.id" 
                class="btn btn-sm btn-primary d-inline-flex align-items-center justify-content-center gap-1.5 shadow-sm flex-grow-1 flex-sm-grow-0"
              >
                <i class="ri-survey-line"></i>
                <span>Buka Verifikasi Detail &rarr;</span>
              </Link>
              <button 
                type="button" 
                class="btn btn-sm btn-outline-warning text-dark fw-bold d-inline-flex align-items-center justify-content-center gap-1.5 flex-grow-1 flex-sm-grow-0"
                @click="openSwitchCompModal(activeDetailItem)"
                title="Ganti Cabang Perlombaan Pendaftar Ini"
              >
                <i class="ri-exchange-line"></i>
                <span>Ganti Cabang</span>
              </button>
              <button 
                v-if="canDelete"
                type="button" 
                class="btn btn-sm btn-outline-danger d-inline-flex align-items-center justify-content-center gap-1.5 flex-grow-1 flex-sm-grow-0"
                @click="deleteRegistration(activeDetailItem)"
                title="Hapus Data Delegasi Ini"
              >
                <i class="ri-delete-bin-line"></i>
                <span>Hapus Delegasi</span>
              </button>
            </div>
            <button type="button" class="btn btn-sm btn-secondary" @click="showDetailModal = false">Tutup Modal</button>
          </div>
        </div>
      </div>
    </div>

    <!-- MODAL: GANTI CABANG PERLOMBAAN -->
    <div 
      v-if="showSwitchModal && activeSwitchReg" 
      class="modal fade show d-block" 
      tabindex="-1" 
      style="background: rgba(0,0,0,0.65); z-index: 1065;"
      @click.self="closeSwitchCompModal"
    >
      <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
          <!-- Modal Header -->
          <div class="modal-header bg-warning-subtle text-dark border-bottom border-warning-subtle py-3 px-4">
            <div class="d-flex align-items-center gap-2.5">
              <div class="avatar-xs rounded-circle bg-warning text-dark d-flex align-items-center justify-content-center fw-bold fs-13">
                <i class="ri-exchange-line"></i>
              </div>
              <div>
                <h5 class="modal-title fs-15 fw-bold text-dark mb-0">
                  Ganti Cabang Perlombaan
                </h5>
                <span class="fs-11 text-muted">
                  #{{ activeSwitchReg.reg_code }} • {{ activeSwitchReg.school_name }}
                </span>
              </div>
            </div>
            <button type="button" class="btn-close" @click="closeSwitchCompModal" :disabled="isSwitchingComp"></button>
          </div>

          <!-- Modal Body -->
          <div class="modal-body p-4">
            <!-- Informasi Cabang Saat Ini -->
            <div class="p-3 rounded-3 bg-light border mb-3.5">
              <div class="text-muted fs-11 text-uppercase fw-bold mb-1" style="letter-spacing: 0.5px;">
                Cabang Perlombaan Saat Ini:
              </div>
              <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
                <div class="fw-bold fs-13 text-dark d-flex align-items-center gap-1.5">
                  <i class="ri-trophy-line text-warning"></i>
                  <span>{{ activeSwitchReg.competition_title || activeSwitchReg.competition_id }}</span>
                </div>
                <span class="badge bg-light text-muted border fs-11">
                  {{ activeSwitchReg.package_type || 'Satuan' }}
                </span>
              </div>
              <div class="d-flex align-items-center justify-content-between mt-2 pt-2 border-top fs-11 text-muted">
                <span>Total Biaya Saat Ini:</span>
                <span class="fw-bold font-monospace text-dark">{{ formatRupiah(activeSwitchReg.total_fee) }}</span>
              </div>
            </div>

            <form @submit.prevent="submitSwitchCompetition">
              <!-- Pilih Cabang Lomba Baru -->
              <div class="mb-3">
                <label class="form-label fs-12 fw-bold text-dark mb-1 d-flex justify-content-between">
                  <span>Pilih Cabang Lomba Tujuan <span class="text-danger">*</span></span>
                  <span v-if="selectedNewComp" class="badge bg-success-subtle text-success fs-10">
                    {{ selectedNewComp.category || 'Umum' }}
                  </span>
                </label>
                <CustomSelect
                  v-model="switchForm.new_competition_id"
                  :options="switchCompetitionOptions"
                  placeholder="-- Pilih Cabang Perlombaan Baru --"
                  size="md"
                  searchable
                  search-placeholder="Cari cabang lomba tujuan..."
                />
              </div>

              <!-- Pratinjau Perubahan Biaya -->
              <div v-if="selectedNewComp" class="p-2.5 rounded-3 border mb-3" :class="activeSwitchReg.package_type === 'Paket All-In' ? 'bg-warning-subtle text-dark border-warning-subtle' : 'bg-light text-dark'">
                <div v-if="activeSwitchReg.package_type === 'Paket All-In'" class="fs-11">
                  <i class="ri-vip-crown-fill text-warning me-1"></i>
                  <strong>Paket All-In Komplit:</strong> Biaya pendaftaran cabang baru tetap <strong>Rp 0</strong> (terikat paket kontingen sekolah).
                </div>
                <div v-else>
                  <div class="form-check form-switch mb-1">
                    <input 
                      v-model="switchForm.adjust_fee" 
                      class="form-check-input" 
                      type="checkbox" 
                      role="switch" 
                      id="adjustFeeSwitchPendaftar"
                    />
                    <label class="form-check-label fs-12 fw-bold text-dark cursor-pointer" for="adjustFeeSwitchPendaftar">
                      Sesuaikan Biaya Pendaftaran dengan Lomba Baru
                    </label>
                  </div>
                  <div class="fs-11 text-muted ps-4">
                    Biaya akan diubah dari <strong>{{ formatRupiah(activeSwitchReg.total_fee) }}</strong> menjadi <strong>{{ formatRupiah(selectedNewComp.fee ?? selectedNewComp.registration_fee) }}</strong>.
                  </div>
                </div>
              </div>

              <!-- Catatan Alasan Perubahan -->
              <div class="mb-2">
                <label class="form-label fs-12 fw-bold text-dark mb-1">
                  Alasan / Keterangan Pergantian Cabang Lomba
                </label>
                <textarea
                  v-model="switchForm.reason"
                  class="form-control fs-12"
                  rows="2"
                  placeholder="Contoh: Salah pilih cabang saat pengisian formulir online..."
                ></textarea>
                <small class="text-muted fs-11">Catatan ini akan dicatat dalam riwayat verifikasi.</small>
              </div>
            </form>
          </div>

          <!-- Modal Footer -->
          <div class="modal-footer bg-light border-top py-2.5 px-4 d-flex justify-content-between">
            <button 
              type="button" 
              class="btn btn-sm btn-secondary" 
              @click="closeSwitchCompModal" 
              :disabled="isSwitchingComp"
            >
              Batal
            </button>
            <button 
              type="button" 
              class="btn btn-sm btn-primary d-inline-flex align-items-center gap-1.5"
              @click="submitSwitchCompetition"
              :disabled="isSwitchingComp"
            >
              <span v-if="isSwitchingComp" class="spinner-border spinner-border-sm"></span>
              <i v-else class="ri-check-line"></i>
              <span>{{ isSwitchingComp ? 'Menyimpan...' : 'Simpan & Pindahkan Lomba' }}</span>
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- MODAL: INPUT MANUAL PENDAFTARAN & DELEGASI (MEJA PANITIA) -->
    <ManualRegistrationModal 
      v-model:show="showManualModal" 
      :competitions="competitionsList" 
      :master-schools="master_schools" 
      :package-allin-price="package_allin_price" 
      :bank-accounts="bank_accounts"
      @saved="onManualSaved"
    />
  </VelzonLayout>
</template>

<style scoped>
.school-link-hover {
  transition: color 0.15s ease;
}
.school-link-hover:hover {
  color: #2563eb !important;
  text-decoration: underline !important;
}
</style>
