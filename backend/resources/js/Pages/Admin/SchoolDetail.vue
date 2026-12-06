<script setup>
import { ref, computed, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import VelzonLayout from '@/Layouts/VelzonLayout.vue';
import CustomSelect from '@/Components/CustomSelect.vue';
import IndoDatePicker from '@/Components/IndoDatePicker.vue';
import { useTableSession } from '@/Composables/useTableSession';
import { useToast } from '@/Composables/useToast';
import { useConfirmDialog } from '@/Composables/useConfirmDialog';
import { usePermission } from '@/Composables/usePermission';
import { getWaChatUrl } from '@/Utils/whatsapp';

const props = defineProps({
  school: { type: Object, required: true },
  registrations: { type: Array, default: () => [] },
  students: { type: Array, default: () => [] },
  documents: { type: Array, default: () => [] },
  accounts: { type: Array, default: () => [] },
  competitions: { type: Array, default: () => [] },
  summary: { type: Object, default: () => ({}) },
});

const toast = useToast();
const { confirm: confirmDialog } = useConfirmDialog();
const { can, isSuperAdmin } = usePermission();
const canDelete = computed(() => isSuperAdmin.value || can('registrants.delete'));

// -----------------------------------------------------------------------------
// SESSION LAST VIEW STATE
// -----------------------------------------------------------------------------
const sessionKey = `school-detail:${(props.school?.name || 'unknown').toLowerCase().replace(/[^a-z0-9]+/g, '-')}`;
const { lastViewedId, restoreState, bindWatchers, markLastViewed, resetSession } = useTableSession(sessionKey);

const restored = restoreState({
  activeTab: 'registrations',
  studentSearch: '',
  studentCompFilter: 'all',
});

const activeTab = ref(restored.activeTab || 'registrations');
const studentSearch = ref(restored.studentSearch || '');
const studentCompFilter = ref(restored.studentCompFilter || 'all');

bindWatchers({
  activeTab,
  studentSearch,
  studentCompFilter,
});

// Filter siswa berdasarkan cabang & keyword
const studentCompFilterOptions = computed(() => {
  const opts = [{ value: 'all', label: 'Semua Cabang Lomba Sekolah Ini' }];
  const seen = new Set();
  props.registrations.forEach(r => {
    if (!seen.has(String(r.competition_id))) {
      seen.add(String(r.competition_id));
      opts.push({
        value: String(r.competition_id),
        label: r.competition_title,
      });
    }
  });
  return opts;
});

const filteredStudents = computed(() => {
  const q = studentSearch.value.toLowerCase().trim();
  return props.students.filter(s => {
    if (studentCompFilter.value !== 'all' && String(s.competition_id) !== String(studentCompFilter.value)) {
      return false;
    }
    if (q) {
      return (
        (s.name && s.name.toLowerCase().includes(q)) ||
        (s.nisn && s.nisn.toLowerCase().includes(q)) ||
        (s.competition_title && s.competition_title.toLowerCase().includes(q)) ||
        (s.reg_code && s.reg_code.toLowerCase().includes(q)) ||
        (s.grade && s.grade.toLowerCase().includes(q))
      );
    }
    return true;
  });
});

function resetStudentFilters() {
  studentSearch.value = '';
  studentCompFilter.value = 'all';
  resetSession();
}

// -----------------------------------------------------------------------------
// FORMATTERS & HELPERS
// -----------------------------------------------------------------------------
function formatRupiah(num) {
  return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', minimumFractionDigits: 0 }).format(num || 0);
}

function getInitials(name) {
  if (!name) return 'PS';
  const parts = String(name).trim().split(/\s+/);
  if (parts.length === 1) return parts[0].substring(0, 2).toUpperCase();
  return (parts[0][0] + parts[1][0]).toUpperCase();
}

function isFemale(gender) {
  if (!gender || gender === '-') return false;
  const g = String(gender).toLowerCase().trim();
  return g === 'p' || g === 'perempuan' || g === 'putri' || g === 'wanita' || g === 'female' || g === 'akhwat';
}

function formatGenderLabel(gender) {
  if (isFemale(gender)) return 'P';
  if (gender && gender !== '-') return 'L';
  return '-';
}

function formatGenderFull(gender) {
  if (isFemale(gender)) return 'Perempuan';
  if (gender && gender !== '-') return 'Laki-laki';
  return '-';
}

function isImageFile(url) {
  if (!url) return false;
  return /\.(jpg|jpeg|png|webp|gif|svg)$/i.test(String(url));
}

function formatDateOnly(val) {
  if (!val) return '-';
  if (/^\d{2}\/\d{2}\/\d{4}/.test(String(val))) return String(val).slice(0, 10);
  const d = new Date(val);
  if (isNaN(d.getTime())) return String(val);
  const dd = String(d.getDate()).padStart(2, '0');
  const mm = String(d.getMonth() + 1).padStart(2, '0');
  const yyyy = d.getFullYear();
  return `${dd}/${mm}/${yyyy}`;
}

function getPhotoDownloadUrl(student, type = 'formal', index = 0) {
  if (!student?.registration_id || !student?.student_index) return null;
  const params = new URLSearchParams({ type });
  if (type === 'freestyle' && index > 0) params.set('index', String(index));
  return `/admin/pendaftar/${student.registration_id}/peserta/${student.student_index}/download-foto?${params.toString()}`;
}

function getMediaDownloadUrl(registrationId, hash, label = 'Foto_Original') {
  if (!registrationId || !hash) return null;
  const params = new URLSearchParams({ hash, label });
  return `/admin/pendaftar/${registrationId}/download-media?${params.toString()}`;
}

// -----------------------------------------------------------------------------
// QUICK VERIFY & ACTIONS
// -----------------------------------------------------------------------------
function toggleVerification(reg) {
  markLastViewed(reg.id);
  const isVerified = reg.payment_status === 'Terverifikasi' && reg.registration_status === 'Terverifikasi';
  const nextStatus = isVerified ? 'Menunggu Verifikasi' : 'Terverifikasi';

  router.post(`/admin/verify/${reg.id}`, {
    registration_status: nextStatus,
    payment_status: nextStatus,
  }, {
    preserveScroll: true,
    onSuccess: () => {
      toast.success(`Status #${reg.reg_code} diubah menjadi "${nextStatus}"!`, 'Verifikasi Diperbarui');
    },
    onError: () => {
      toast.error(`Gagal memperbarui verifikasi #${reg.reg_code}.`);
    }
  });
}

async function deleteRegistration(reg) {
  const confirmed = await confirmDialog({
    title: 'Hapus Delegasi Pendaftar?',
    message: `Yakin ingin menghapus delegasi "${reg.competition_title}" dari ${props.school.name} (#${reg.reg_code})? Data akan dihapus permanen.`,
    type: 'danger',
    confirmText: 'Ya, Hapus',
    cancelText: 'Batal',
  });
  if (!confirmed) return;

  router.delete(`/admin/pendaftar/${reg.id}`, {
    preserveScroll: true,
    onSuccess: () => {
      toast.success(`Delegasi #${reg.reg_code} berhasil dihapus.`);
    },
    onError: () => {
      toast.error(`Gagal menghapus delegasi #${reg.reg_code}.`);
    }
  });
}

// -----------------------------------------------------------------------------
// LIGHTBOX PREVIEW MODAL + UNDUH FOTO ORIGINAL
// -----------------------------------------------------------------------------
const previewModal = ref({
  isOpen: false,
  url: '',
  title: '',
  subtitle: '',
  downloadUrl: null,
});

function openPhotoLightbox(url, title, subtitle = '', downloadUrl = null) {
  if (!url) return;
  previewModal.value = {
    isOpen: true,
    url,
    title,
    subtitle,
    downloadUrl,
  };
}

function closePhotoLightbox() {
  previewModal.value.isOpen = false;
}

// -----------------------------------------------------------------------------
// EDIT BIODATA PESERTA MODAL
// -----------------------------------------------------------------------------
const showEditStudentModal = ref(false);
const editingStudent = ref(null);
const isSavingStudent = ref(false);
const editForm = ref({
  registration_id: null,
  student_index: 1,
  name: '',
  nisn: '',
  gender: 'Laki-laki',
  grade: 'Kelas 7',
  birth_date: '',
  wa_number: '',
  is_captain: false,
  team_role: '',
  custom_id: '',
});

const genderOptions = [
  { value: 'Laki-laki', label: 'Laki-laki (L)' },
  { value: 'Perempuan', label: 'Perempuan (P)' },
];

const gradeOptions = [
  { value: 'Kelas 7', label: 'Kelas 7 (Tujuh)' },
  { value: 'Kelas 8', label: 'Kelas 8 (Delapan)' },
  { value: 'Kelas 9', label: 'Kelas 9 (Sembilan)' },
  { value: 'Umum / Lainnya', label: 'Umum / Lainnya' },
];

const teamRoleOptions = [
  { value: 'Peserta Tunggal', label: 'Peserta Tunggal (Individu)' },
  { value: 'Ketua / Kapten', label: 'Ketua / Kapten Tim' },
  { value: 'Anggota', label: 'Anggota Regu' },
];

function openEditStudent(student) {
  markLastViewed(student.uid);
  editingStudent.value = student;
  const g = isFemale(student.gender) ? 'Perempuan' : 'Laki-laki';
  let gr = student.grade || 'Kelas 7';
  if (gr && !gr.toLowerCase().startsWith('kelas') && gr !== '-') {
    gr = 'Kelas ' + gr;
  }

  editForm.value = {
    registration_id: student.registration_id,
    student_index: student.student_index || 1,
    name: student.name || '',
    nisn: (student.nisn && student.nisn !== '-') ? student.nisn : '',
    gender: g,
    grade: gr || 'Kelas 7',
    birth_date: student.birth_date || '',
    wa_number: (student.wa_number && student.wa_number !== '-') ? student.wa_number : '',
    is_captain: Boolean(student.is_captain),
    team_role: student.team_role || (student.is_captain ? 'Ketua / Kapten' : (student.participant_type === 'tim' ? 'Anggota' : 'Peserta Tunggal')),
    custom_id: student.custom_id || '',
  };
  showEditStudentModal.value = true;
}

function saveStudent() {
  if (!editForm.value.name.trim()) {
    toast.error('Nama lengkap peserta wajib diisi!');
    return;
  }
  isSavingStudent.value = true;
  router.post(`/admin/pendaftar/${editForm.value.registration_id}/update-participant-single`, {
    student_index: editForm.value.student_index,
    name: editForm.value.name,
    nisn: editForm.value.nisn,
    gender: editForm.value.gender,
    grade: editForm.value.grade,
    birth_date: editForm.value.birth_date,
    wa_number: editForm.value.wa_number,
    is_captain: editForm.value.is_captain,
    team_role: editForm.value.team_role,
    custom_id: editForm.value.custom_id,
  }, {
    preserveScroll: true,
    onSuccess: () => {
      isSavingStudent.value = false;
      showEditStudentModal.value = false;
      toast.success(`Biodata "${editForm.value.name}" berhasil diperbarui!`);
    },
    onError: (errs) => {
      isSavingStudent.value = false;
      const msg = typeof errs === 'object' ? Object.values(errs)[0] : 'Gagal memperbarui biodata siswa.';
      toast.error(msg);
    }
  });
}

// -----------------------------------------------------------------------------
// GANTI CABANG LOMBA MODAL
// -----------------------------------------------------------------------------
const showSwitchModal = ref(false);
const activeSwitchReg = ref(null);
const isSwitchingComp = ref(false);
const switchForm = ref({
  new_competition_id: '',
  adjust_fee: true,
  reason: '',
});

const switchCompOptions = computed(() => {
  return props.competitions.map(c => {
    const isCurrent = activeSwitchReg.value && String(c.id) === String(activeSwitchReg.value.competition_id);
    const pType = (c.participant_type === 'tim' || c.participant_type === 'beregu') ? 'Tim' : 'Individu';
    const numFee = c.fee ?? 0;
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
  return props.competitions.find(c => String(c.id) === String(switchForm.value.new_competition_id)) || null;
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

function submitSwitchCompetition() {
  if (!activeSwitchReg.value || !switchForm.value.new_competition_id) {
    toast.error('Silakan pilih cabang lomba tujuan terlebih dahulu!');
    return;
  }
  isSwitchingComp.value = true;
  router.post(`/admin/pendaftar/${activeSwitchReg.value.id}/switch-competition`, {
    new_competition_id: switchForm.value.new_competition_id,
    adjust_fee: switchForm.value.adjust_fee,
    reason: switchForm.value.reason,
  }, {
    preserveScroll: true,
    onSuccess: () => {
      isSwitchingComp.value = false;
      showSwitchModal.value = false;
      toast.success('Cabang lomba berhasil dipindahkan!');
    },
    onError: (errs) => {
      isSwitchingComp.value = false;
      const msg = typeof errs === 'object' ? Object.values(errs)[0] : 'Gagal memindahkan cabang lomba.';
      toast.error(msg);
    }
  });
}
</script>

<template>
  <VelzonLayout>
    <Head :title="`Detail Kontingen: ${school.name} | Admin Semarak Aliyah`" />

    <div class="container-fluid px-2 px-sm-3">
      <!-- ============================================================== -->
      <!-- HEADER & BREADCRUMB                                            -->
      <!-- ============================================================== -->
      <div class="row mb-3">
        <div class="col-12">
          <div class="page-title-box d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2 pb-2 border-bottom">
            <div class="d-flex align-items-center gap-2.5 flex-wrap">
              <Link
                href="/admin/pendaftar"
                class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1 rounded-pill"
                v-tooltip="'Kembali ke Data Pendaftar Masuk (memulihkan filter terakhir)'"
              >
                <i class="ri-arrow-left-line"></i>
                <span>Data Pendaftar</span>
              </Link>
              <div>
                <h4 class="fs-17 fw-bold text-dark mb-0 d-flex align-items-center gap-2 flex-wrap">
                  <i class="ri-building-2-line text-primary"></i>
                  <span>{{ school.name }}</span>
                  <span
                    class="badge fs-10 px-2 py-0.5 rounded-pill"
                    :class="school.jenjang === 'MTs' ? 'bg-success-subtle text-success' : 'bg-info-subtle text-info'"
                  >
                    {{ school.jenjang || 'SMP/MTs' }}
                  </span>
                  <span
                    v-if="school.status && school.status !== '-'"
                    class="badge bg-secondary-subtle text-secondary fs-10 px-2 py-0.5 rounded-pill"
                  >
                    {{ school.status }}
                  </span>
                  <span
                    class="badge fs-10 px-2 py-0.5 rounded-pill"
                    :class="school.has_all_in ? 'bg-warning text-dark fw-bold' : 'bg-primary-subtle text-primary'"
                  >
                    <i v-if="school.has_all_in" class="ri-vip-crown-fill me-0.5"></i>
                    {{ school.package_type }}
                  </span>
                </h4>
                <p class="text-muted fs-11 mb-0 mt-0.5">
                  NPSN: <span class="font-monospace fw-semibold text-dark">{{ school.npsn }}</span>
                  • Kec. <span class="fw-semibold text-dark">{{ school.kecamatan }}</span>
                  <span v-if="school.alamat && school.alamat !== '-'"> • {{ school.alamat }}</span>
                </p>
              </div>
            </div>

            <!-- Action Buttons Bar -->
            <div class="d-flex align-items-center gap-2 flex-wrap">
              <a
                v-if="registrations.length > 0"
                :href="`/admin/sekolah-terdaftar/cetak-formulir?school=${encodeURIComponent(school.name)}`"
                target="_blank"
                class="btn btn-sm btn-primary d-inline-flex align-items-center gap-1.5 rounded-pill shadow-sm"
                v-tooltip="'Cetak Lembar Pendaftaran Kontingen Sekolah (A4)'"
              >
                <i class="ri-printer-line"></i>
                <span>Cetak Formulir</span>
              </a>
              <a
                v-if="registrations.length > 0"
                :href="`/admin/sekolah-terdaftar/download-formulir-pdf?school=${encodeURIComponent(school.name)}`"
                class="btn btn-sm btn-outline-danger d-inline-flex align-items-center gap-1.5 rounded-pill"
                v-tooltip="'Unduh Dokumen PDF Lengkap Kontingen Sekolah'"
              >
                <i class="ri-file-pdf-2-line"></i>
                <span>Download PDF</span>
              </a>
              <a
                v-if="school.mentor_wa && school.mentor_wa !== '-'"
                :href="getWaChatUrl(school.mentor_wa, `Halo Bapak/Ibu ${school.mentor_name || 'Pembina'} (${school.name}), kami dari Panitia Semarak Aliyah XIV...`)"
                target="_blank"
                class="btn btn-sm btn-success d-inline-flex align-items-center gap-1.5 rounded-pill shadow-sm"
                v-tooltip="`Hubungi Pembina (${school.mentor_name}) via WhatsApp`"
              >
                <i class="ri-whatsapp-line"></i>
                <span>WA Pembina</span>
              </a>
            </div>
          </div>
        </div>
      </div>

      <!-- ============================================================== -->
      <!-- SUMMARY STAT CARDS                                             -->
      <!-- ============================================================== -->
      <div class="row g-2 g-sm-3 mb-4">
        <div class="col-6 col-md-3">
          <div class="card border-0 shadow-sm h-100 mb-0">
            <div class="card-body p-3">
              <p class="text-uppercase fw-semibold text-muted fs-11 mb-1">Cabang Diikuti</p>
              <div class="d-flex align-items-center justify-content-between">
                <h4 class="fs-20 fw-bold text-primary mb-0">{{ summary.total_competitions || 0 }} <span class="fs-11 text-muted fw-normal">Cabang</span></h4>
                <span class="avatar-title bg-primary-subtle text-primary rounded p-2 fs-18"><i class="ri-medal-line"></i></span>
              </div>
              <div class="fs-11 text-muted mt-1">{{ summary.verified_registrations || 0 }} berkas terverifikasi</div>
            </div>
          </div>
        </div>

        <div class="col-6 col-md-3">
          <div class="card border-0 shadow-sm h-100 mb-0">
            <div class="card-body p-3">
              <p class="text-uppercase fw-semibold text-muted fs-11 mb-1">Total Delegasi Siswa</p>
              <div class="d-flex align-items-center justify-content-between">
                <h4 class="fs-20 fw-bold text-dark mb-0">{{ summary.total_students || 0 }} <span class="fs-11 text-muted fw-normal">Siswa</span></h4>
                <span class="avatar-title bg-info-subtle text-info rounded p-2 fs-18"><i class="ri-team-line"></i></span>
              </div>
              <div class="fs-11 text-muted mt-1">{{ summary.total_individual || 0 }} Individu • {{ summary.total_team || 0 }} Tim</div>
            </div>
          </div>
        </div>

        <div class="col-6 col-md-3">
          <div class="card border-0 shadow-sm h-100 mb-0">
            <div class="card-body p-3">
              <p class="text-uppercase fw-semibold text-muted fs-11 mb-1">Biaya & Pembayaran</p>
              <div class="d-flex align-items-center justify-content-between">
                <h4 class="fs-17 fw-bold text-success mb-0 font-monospace">{{ formatRupiah(summary.total_fee) }}</h4>
                <span class="avatar-title bg-success-subtle text-success rounded p-2 fs-18"><i class="ri-wallet-3-line"></i></span>
              </div>
              <div class="mt-1">
                <span
                  class="badge fs-10"
                  :class="summary.payment_summary === 'Lunas' ? 'bg-success-subtle text-success' : (summary.payment_summary === 'Menunggu Verifikasi' ? 'bg-warning-subtle text-warning' : 'bg-danger-subtle text-danger')"
                >
                  {{ summary.payment_summary || 'Belum Lunas' }} ({{ summary.paid_registrations || 0 }}/{{ summary.total_competitions || 0 }})
                </span>
              </div>
            </div>
          </div>
        </div>

        <div class="col-6 col-md-3">
          <div class="card border-0 shadow-sm h-100 mb-0">
            <div class="card-body p-3">
              <p class="text-uppercase fw-semibold text-muted fs-11 mb-1">Pembina & Gate Hadir</p>
              <div class="fw-bold text-dark fs-13 text-truncate">{{ school.mentor_name }}</div>
              <div class="fs-11 text-muted font-monospace">{{ school.mentor_wa }}</div>
              <div class="mt-1">
                <span class="badge bg-info-subtle text-info fs-10">
                  <i class="ri-qr-code-line me-0.5"></i> Gate Hadir: {{ summary.checked_in_count || 0 }}/{{ summary.total_competitions || 0 }}
                </span>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- ============================================================== -->
      <!-- TABS CONTINGENT DETAIL                                         -->
      <!-- ============================================================== -->
      <div class="card border-0 shadow-sm rounded-4 overflow-hidden mb-4">
        <div class="card-header bg-white border-bottom p-0">
          <ul class="nav nav-tabs nav-tabs-custom card-header-tabs m-0 px-3" role="tablist">
            <li class="nav-item">
              <button
                type="button"
                class="nav-link py-3 px-3.5 fs-13 fw-bold d-flex align-items-center gap-2"
                :class="{ 'active text-primary': activeTab === 'registrations' }"
                @click="activeTab = 'registrations'"
              >
                <i class="ri-trophy-line fs-16"></i>
                <span>Cabang Lomba Diikuti</span>
                <span class="badge bg-primary-subtle text-primary fs-10 rounded-pill">{{ registrations.length }}</span>
              </button>
            </li>
            <li class="nav-item">
              <button
                type="button"
                class="nav-link py-3 px-3.5 fs-13 fw-bold d-flex align-items-center gap-2"
                :class="{ 'active text-primary': activeTab === 'students' }"
                @click="activeTab = 'students'"
              >
                <i class="ri-user-star-line fs-16"></i>
                <span>Peserta Siswa & Foto Original</span>
                <span class="badge bg-info-subtle text-info fs-10 rounded-pill">{{ students.length }}</span>
              </button>
            </li>
            <li class="nav-item">
              <button
                type="button"
                class="nav-link py-3 px-3.5 fs-13 fw-bold d-flex align-items-center gap-2"
                :class="{ 'active text-primary': activeTab === 'documents' }"
                @click="activeTab = 'documents'"
              >
                <i class="ri-folder-shield-2-line fs-16"></i>
                <span>Berkas, Pembayaran & Akun</span>
                <span class="badge bg-success-subtle text-success fs-10 rounded-pill">{{ documents.length + accounts.length }}</span>
              </button>
            </li>
          </ul>
        </div>

        <div class="card-body p-0">
          <!-- TAB 1: CABANG LOMBA DIIKUTI -->
          <div v-show="activeTab === 'registrations'">
            <div class="table-responsive">
              <table class="table table-hover align-middle mb-0">
                <thead class="table-light fs-11 text-uppercase text-muted">
                  <tr>
                    <th class="text-center" style="width: 45px;">#</th>
                    <th>Kode Registrasi</th>
                    <th>Cabang Perlombaan</th>
                    <th>Delegasi Siswa</th>
                    <th>Paket & Biaya</th>
                    <th>Status Berkas & Bayar</th>
                    <th class="text-center">Aksi</th>
                  </tr>
                </thead>
                <tbody class="fs-12">
                  <tr v-if="registrations.length === 0">
                    <td colspan="7" class="text-center py-5 text-muted fs-12">
                      Belum ada data pendaftaran cabang lomba untuk sekolah ini.
                    </td>
                  </tr>
                  <tr
                    v-for="(reg, idx) in registrations"
                    :key="reg.id"
                    :data-session-row-id="reg.id"
                    :class="{ 'table-last-viewed': String(lastViewedId) === String(reg.id) }"
                  >
                    <td class="text-center text-muted fw-semibold">{{ idx + 1 }}</td>
                    <td>
                      <Link
                        :href="`/admin/pendaftar/${reg.id}`"
                        @click="markLastViewed(reg.id)"
                        class="fw-bold font-monospace text-primary text-decoration-none"
                        v-tooltip="'Buka Halaman Verifikasi Detail Pendaftaran Ini'"
                      >
                        #{{ reg.reg_code }}
                      </Link>
                      <div class="fs-10 text-muted">{{ reg.created_at }}</div>
                      <span v-if="String(lastViewedId) === String(reg.id)" class="badge bg-primary-subtle text-primary fs-9 mt-0.5">
                        Terakhir dilihat
                      </span>
                    </td>
                    <td>
                      <div class="fw-bold text-dark">{{ reg.competition_title }}</div>
                      <div class="d-flex align-items-center gap-1 mt-0.5 flex-wrap">
                        <span class="badge bg-light text-muted border fs-10">{{ reg.category_name }}</span>
                        <span class="badge bg-secondary-subtle text-secondary fs-10">
                          {{ reg.participant_type === 'tim' ? 'Beregu / Tim' : 'Individu' }}
                        </span>
                        <span v-if="reg.draw_number" class="badge bg-warning-subtle text-warning fs-10 font-monospace">
                          Undian #{{ reg.draw_number }}
                        </span>
                      </div>
                    </td>
                    <td>
                      <span class="badge bg-info-subtle text-info fs-10 mb-0.5">{{ reg.participants_count }} Siswa</span>
                      <div class="fs-11 text-muted text-truncate" style="max-width: 240px;" v-tooltip="reg.participants_names">
                        {{ reg.participants_names || '-' }}
                      </div>
                    </td>
                    <td>
                      <span class="badge bg-light text-muted border fs-10">{{ reg.package_type }}</span>
                      <div class="fw-bold text-dark font-monospace fs-12 mt-0.5">{{ formatRupiah(reg.total_fee) }}</div>
                    </td>
                    <td>
                      <div class="d-flex flex-column gap-1">
                        <span
                          class="badge fs-10 w-fit"
                          :class="reg.registration_status === 'Terverifikasi' ? 'bg-success-subtle text-success' : (reg.registration_status === 'Ditolak' ? 'bg-danger-subtle text-danger' : 'bg-warning-subtle text-warning')"
                        >
                          Berkas: {{ reg.registration_status }}
                        </span>
                        <span
                          class="badge fs-10 w-fit"
                          :class="reg.payment_status === 'Terverifikasi' ? 'bg-success-subtle text-success' : (reg.payment_status === 'Ditolak' ? 'bg-danger-subtle text-danger' : 'bg-warning-subtle text-warning')"
                        >
                          Bayar: {{ reg.payment_status }}
                        </span>
                      </div>
                    </td>
                    <td class="text-center">
                      <div class="btn-group btn-group-sm">
                        <button
                          type="button"
                          class="btn btn-sm"
                          :class="(reg.payment_status === 'Terverifikasi' && reg.registration_status === 'Terverifikasi') ? 'btn-outline-warning' : 'btn-outline-success'"
                          @click="toggleVerification(reg)"
                          v-tooltip="(reg.payment_status === 'Terverifikasi' && reg.registration_status === 'Terverifikasi') ? 'Tarik Status Verifikasi' : 'Setujui Berkas & Bayar 1-Klik'"
                        >
                          <i :class="(reg.payment_status === 'Terverifikasi' && reg.registration_status === 'Terverifikasi') ? 'ri-close-line' : 'ri-check-line'"></i>
                        </button>
                        <button
                          type="button"
                          class="btn btn-sm btn-outline-warning text-dark fw-bold"
                          @click="openSwitchCompModal(reg)"
                          v-tooltip="'Ganti Cabang Lomba Pendaftaran Ini'"
                        >
                          <i class="ri-exchange-line"></i>
                        </button>
                        <a
                          :href="`/admin/invoice/${reg.id}`"
                          target="_blank"
                          class="btn btn-sm btn-outline-secondary"
                          v-tooltip="'Cetak Nota / Kwitansi Resmi'"
                        >
                          <i class="ri-file-paper-2-line"></i>
                        </a>
                        <Link
                          :href="`/admin/pendaftar/${reg.id}`"
                          @click="markLastViewed(reg.id)"
                          class="btn btn-sm btn-outline-primary"
                          v-tooltip="'Buka Halaman Verifikasi Detail & Edit Peserta'"
                        >
                          <i class="ri-survey-line"></i>
                        </Link>
                        <button
                          v-if="canDelete"
                          type="button"
                          class="btn btn-sm btn-outline-danger"
                          @click="deleteRegistration(reg)"
                          v-tooltip="'Hapus Delegasi Pendaftaran Ini'"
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

          <!-- TAB 2: PESERTA SISWA & GALERI FOTO ORIGINAL -->
          <div v-show="activeTab === 'students'">
            <div class="p-3 bg-light border-bottom d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2">
              <div class="d-flex flex-column flex-sm-row align-items-stretch align-items-sm-center gap-2 flex-grow-1">
                <div class="position-relative flex-grow-1" style="max-width: 320px;">
                  <input
                    v-model="studentSearch"
                    type="text"
                    class="form-control form-control-sm ps-4 fs-12"
                    placeholder="Cari nama siswa, NISN, kode reg..."
                  />
                  <i class="ri-search-line position-absolute top-50 start-0 translate-middle-y ms-2 text-muted fs-12"></i>
                </div>
                <div style="min-width: 240px;">
                  <CustomSelect
                    v-model="studentCompFilter"
                    :options="studentCompFilterOptions"
                    size="sm"
                    prefix-icon="ri-trophy-line"
                  />
                </div>
                <button
                  v-if="studentSearch || studentCompFilter !== 'all'"
                  type="button"
                  class="btn btn-sm btn-outline-secondary"
                  @click="resetStudentFilters"
                  v-tooltip="'Reset filter pencarian siswa'"
                >
                  <i class="ri-refresh-line me-1"></i> Reset
                </button>
              </div>
              <div class="fs-11 text-muted">
                Menampilkan <strong>{{ filteredStudents.length }}</strong> dari <strong>{{ students.length }}</strong> siswa
              </div>
            </div>

            <div class="table-responsive">
              <table class="table table-hover align-middle mb-0">
                <thead class="table-light fs-11 text-uppercase text-muted">
                  <tr>
                    <th class="text-center" style="width: 45px;">No</th>
                    <th class="text-center" style="width: 75px;">Pas Foto</th>
                    <th>Nama Lengkap & Biodata</th>
                    <th>NISN & Kelas</th>
                    <th>Cabang Lomba</th>
                    <th>Kontak Siswa</th>
                    <th class="text-center">Aksi & Unduh Foto</th>
                  </tr>
                </thead>
                <tbody class="fs-12">
                  <tr v-if="filteredStudents.length === 0">
                    <td colspan="7" class="text-center py-5 text-muted fs-12">
                      Tidak ada peserta siswa yang cocok dengan pencarian/filter.
                    </td>
                  </tr>
                  <tr
                    v-for="(st, idx) in filteredStudents"
                    :key="st.uid"
                    :data-session-row-id="st.uid"
                    :class="{ 'table-last-viewed': String(lastViewedId) === String(st.uid) }"
                  >
                    <td class="text-center text-muted fw-semibold">{{ idx + 1 }}</td>
                    <td class="text-center py-2">
                      <div v-if="st.photo || st.photo_freestyle" class="position-relative d-inline-block">
                        <div
                          class="rounded-3 border overflow-hidden cursor-pointer shadow-sm"
                          style="width: 46px; height: 56px; background: #f1f5f9;"
                          @click="openPhotoLightbox(
                            st.photo || st.photo_freestyle,
                            `Foto Siswa: ${st.name}`,
                            `${st.competition_title} • ${school.name}`,
                            st.photo ? getPhotoDownloadUrl(st, 'formal') : getPhotoDownloadUrl(st, 'freestyle', 0)
                          )"
                          v-tooltip="'Klik untuk memperbesar & mengunduh foto original'"
                        >
                          <img
                            :src="st.photo || st.photo_freestyle"
                            :alt="st.name"
                            loading="lazy"
                            decoding="async"
                            class="w-100 h-100 object-fit-cover"
                          />
                        </div>
                      </div>
                      <div
                        v-else
                        class="rounded-circle mx-auto border d-flex align-items-center justify-content-center fw-bold fs-11"
                        style="width: 42px; height: 42px;"
                        :class="isFemale(st.gender) ? 'bg-danger-subtle text-danger' : 'bg-primary-subtle text-primary'"
                        v-tooltip="'Belum mengunggah pas foto'"
                      >
                        {{ getInitials(st.name) }}
                      </div>
                    </td>
                    <td>
                      <div class="d-flex align-items-center gap-1.5 flex-wrap">
                        <span class="fw-bold text-dark fs-13">{{ st.name }}</span>
                        <span
                          v-if="st.gender && st.gender !== '-'"
                          class="badge fs-9 px-1.5 py-0.5"
                          :class="isFemale(st.gender) ? 'bg-danger-subtle text-danger' : 'bg-primary-subtle text-primary'"
                        >
                          {{ formatGenderLabel(st.gender) }}
                        </span>
                        <span v-if="st.is_captain" class="badge bg-warning text-dark fs-10 fw-bold">
                          <i class="ri-vip-crown-fill me-0.5"></i> Kapten
                        </span>
                      </div>
                      <div class="fs-11 text-muted mt-0.5">
                        <span v-if="st.birth_date">Tgl Lahir: {{ st.birth_date }} • </span>
                        <span>{{ st.team_role }}</span>
                      </div>
                    </td>
                    <td>
                      <div class="font-monospace fw-semibold text-dark fs-11">{{ st.nisn || '-' }}</div>
                      <div class="fs-11 text-muted">{{ st.grade || '-' }}</div>
                    </td>
                    <td>
                      <Link
                        :href="`/admin/pendaftar/${st.registration_id}`"
                        class="fw-semibold text-primary text-decoration-none d-block"
                        v-tooltip="'Buka detail pendaftaran cabang ini'"
                      >
                        {{ st.competition_title }}
                      </Link>
                      <span class="badge bg-light text-muted border fs-10 font-monospace">#{{ st.reg_code }}</span>
                    </td>
                    <td>
                      <a
                        v-if="st.wa_number"
                        :href="getWaChatUrl(st.wa_number)"
                        target="_blank"
                        class="badge bg-success-subtle text-success text-decoration-none font-monospace fs-11"
                        v-tooltip="`Chat WhatsApp ${st.name}`"
                      >
                        <i class="ri-whatsapp-line me-0.5"></i> {{ st.wa_number }}
                      </a>
                      <span v-else class="text-muted fs-11">-</span>
                    </td>
                    <td class="text-center">
                      <div class="d-flex align-items-center justify-content-center gap-1 flex-wrap">
                        <button
                          type="button"
                          class="btn btn-xs btn-outline-warning text-dark fw-bold"
                          @click="openEditStudent(st)"
                          v-tooltip="'Edit Biodata Siswa Ini'"
                        >
                          <i class="ri-edit-line"></i>
                        </button>
                        <button
                          v-if="st.photo || st.photo_freestyle"
                          type="button"
                          class="btn btn-xs btn-outline-primary"
                          @click="openPhotoLightbox(
                            st.photo || st.photo_freestyle,
                            `Foto Siswa: ${st.name}`,
                            `${st.competition_title} • ${school.name}`,
                            st.photo ? getPhotoDownloadUrl(st, 'formal') : getPhotoDownloadUrl(st, 'freestyle', 0)
                          )"
                          v-tooltip="'Pratinjau Foto Penuh'"
                        >
                          <i class="ri-eye-line"></i>
                        </button>
                        <a
                          v-if="st.photo"
                          :href="getPhotoDownloadUrl(st, 'formal')"
                          class="btn btn-xs btn-success"
                          v-tooltip="'Unduh Pas Foto Formal Original (Resolusi Asli)'"
                        >
                          <i class="ri-download-2-line"></i>
                        </a>
                        <a
                          v-for="(fsUrl, fsIdx) in (st.photo_freestyle_list || [])"
                          :key="fsIdx"
                          :href="getPhotoDownloadUrl(st, 'freestyle', fsIdx)"
                          class="btn btn-xs btn-outline-success"
                          v-tooltip="`Unduh Foto Gaya Bebas Original #${fsIdx + 1}`"
                        >
                          <i class="ri-image-download-line"></i>
                        </a>
                      </div>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>

          <!-- TAB 3: DOKUMEN, BUKTI PEMBAYARAN & AKUN PORTAL -->
          <div v-show="activeTab === 'documents'" class="p-4">
            <div class="row g-4">
              <!-- Dokumen & Bukti Pembayaran -->
              <div class="col-lg-7">
                <h6 class="fs-13 fw-bold text-dark text-uppercase mb-3 d-flex align-items-center gap-1.5">
                  <i class="ri-file-shield-2-line text-primary"></i>
                  <span>Bukti Bayar & Berkas Pendaftaran ({{ documents.length }})</span>
                </h6>
                <div v-if="documents.length === 0" class="p-4 rounded-3 bg-light border text-center text-muted fs-12">
                  Belum ada file bukti transfer atau berkas lampiran yang diunggah.
                </div>
                <div v-else class="row g-2.5">
                  <div v-for="doc in documents" :key="doc.id" class="col-md-6">
                    <div class="p-3 rounded-3 bg-light border h-100 d-flex flex-column justify-content-between gap-2">
                      <div>
                        <div class="d-flex align-items-center justify-content-between gap-1 mb-1">
                          <span class="badge bg-primary-subtle text-primary fs-10">{{ doc.category }}</span>
                          <span class="font-monospace fs-10 text-muted">#{{ doc.reg_code }}</span>
                        </div>
                        <div class="fw-bold text-dark fs-12">{{ doc.title }}</div>
                        <div class="fs-11 text-muted text-truncate">{{ doc.competition_title }}</div>
                      </div>
                      <div class="d-flex align-items-center gap-1.5 pt-2 border-top">
                        <button
                          v-if="isImageFile(doc.url)"
                          type="button"
                          class="btn btn-xs btn-outline-primary flex-grow-1"
                          @click="openPhotoLightbox(doc.url, doc.title, `${doc.competition_title} • #${doc.reg_code}`, getMediaDownloadUrl(doc.registration_id, doc.media_hash, doc.title))"
                          v-tooltip="'Lihat pratinjau gambar'"
                        >
                          <i class="ri-zoom-in-line me-1"></i> Pratinjau
                        </button>
                        <a
                          :href="getMediaDownloadUrl(doc.registration_id, doc.media_hash, doc.title)"
                          class="btn btn-xs btn-success flex-grow-1 text-center"
                          v-tooltip="'Unduh berkas asli dari server'"
                        >
                          <i class="ri-download-2-line me-1"></i> Unduh Asli
                        </a>
                      </div>
                    </div>
                  </div>
                </div>
              </div>

              <!-- Akun Portal Sekolah -->
              <div class="col-lg-5">
                <h6 class="fs-13 fw-bold text-dark text-uppercase mb-3 d-flex align-items-center gap-1.5">
                  <i class="ri-user-settings-line text-success"></i>
                  <span>Akun Portal Sekolah Terhubung ({{ accounts.length }})</span>
                </h6>
                <div v-if="accounts.length === 0" class="p-4 rounded-3 bg-light border text-center text-muted fs-12">
                  Tidak ada akun portal pendaftar terhubung (pendaftaran diinput manual / tanpa akun).
                </div>
                <div v-else class="d-flex flex-column gap-2.5">
                  <div v-for="acc in accounts" :key="acc.id" class="p-3 rounded-3 bg-light border">
                    <div class="d-flex align-items-center justify-content-between gap-2 mb-1">
                      <span class="fw-bold text-dark fs-13">{{ acc.name }}</span>
                      <span class="badge fs-10" :class="acc.is_active ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger'">
                        {{ acc.is_active ? 'Aktif' : 'Nonaktif' }}
                      </span>
                    </div>
                    <div class="fs-11 text-muted">{{ acc.email }}</div>
                    <div class="d-flex align-items-center justify-content-between gap-2 mt-2 pt-2 border-top fs-11">
                      <span class="badge bg-secondary-subtle text-secondary">{{ acc.registrant_role || 'Pendamping' }}</span>
                      <a
                        v-if="acc.phone"
                        :href="getWaChatUrl(acc.phone)"
                        target="_blank"
                        class="text-success text-decoration-none font-monospace"
                        v-tooltip="'Chat WhatsApp pemilik akun'"
                      >
                        <i class="ri-whatsapp-line"></i> {{ acc.phone }}
                      </a>
                    </div>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- ============================================================== -->
    <!-- MODAL LIGHTBOX PENAMPIL FOTO + UNDUH FOTO ORIGINAL             -->
    <!-- ============================================================== -->
    <div
      v-if="previewModal.isOpen"
      class="modal fade show d-block"
      tabindex="-1"
      style="background: rgba(0,0,0,0.82); z-index: 1080;"
      @click.self="closePhotoLightbox"
    >
      <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow-2xl bg-dark text-white rounded-4 overflow-hidden">
          <div class="modal-header border-secondary p-3">
            <div>
              <h6 class="modal-title fs-14 text-white mb-0 d-flex align-items-center gap-2">
                <i class="ri-image-line text-primary"></i>
                <span>{{ previewModal.title }}</span>
              </h6>
              <small v-if="previewModal.subtitle" class="text-white-50 fs-11">{{ previewModal.subtitle }}</small>
            </div>
            <button type="button" class="btn-close btn-close-white" @click="closePhotoLightbox" v-tooltip="'Tutup Pratinjau'"></button>
          </div>
          <div class="modal-body p-2 text-center bg-black bg-opacity-50">
            <img
              :src="previewModal.url"
              :alt="previewModal.title"
              class="img-fluid rounded"
              style="max-height: 75vh; object-fit: contain;"
            />
          </div>
          <div class="modal-footer border-secondary p-2.5 d-flex justify-content-between flex-wrap gap-2">
            <span class="fs-11 text-white-50 text-truncate font-monospace" style="max-width: 280px;">
              {{ previewModal.url }}
            </span>
            <div class="d-flex gap-2">
              <a
                v-if="previewModal.downloadUrl"
                :href="previewModal.downloadUrl"
                class="btn btn-sm btn-success d-inline-flex align-items-center gap-1"
                v-tooltip="'Unduh file foto original tanpa kompresi'"
              >
                <i class="ri-download-2-line"></i>
                <span>Unduh Foto Original</span>
              </a>
              <a
                :href="previewModal.url"
                target="_blank"
                class="btn btn-sm btn-primary d-inline-flex align-items-center gap-1"
                v-tooltip="'Buka foto di tab baru'"
              >
                <i class="ri-external-link-line"></i> Buka Asli
              </a>
              <button type="button" class="btn btn-sm btn-secondary" @click="closePhotoLightbox">Tutup</button>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- ============================================================== -->
    <!-- MODAL EDIT BIODATA PESERTA                                     -->
    <!-- ============================================================== -->
    <div
      v-if="showEditStudentModal && editingStudent"
      class="modal fade show d-block"
      tabindex="-1"
      style="background: rgba(0,0,0,0.65); z-index: 1070;"
      @click.self="showEditStudentModal = false"
    >
      <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
          <div class="modal-header bg-warning-subtle text-dark border-bottom border-warning-subtle py-3 px-4">
            <div>
              <h5 class="modal-title fs-15 fw-bold text-dark mb-0">Edit Biodata Peserta Delegasi</h5>
              <span class="fs-11 text-muted">#{{ editingStudent.reg_code }} • {{ editingStudent.competition_title }}</span>
            </div>
            <button type="button" class="btn-close" @click="showEditStudentModal = false" :disabled="isSavingStudent"></button>
          </div>
          <div class="modal-body p-4">
            <form @submit.prevent="saveStudent">
              <div class="row g-3">
                <div class="col-12 col-md-7">
                  <label class="form-label fs-12 fw-bold text-dark mb-1">Nama Lengkap Siswa <span class="text-danger">*</span></label>
                  <input v-model="editForm.name" type="text" class="form-control form-control-sm fs-12" required />
                </div>
                <div class="col-12 col-md-5">
                  <label class="form-label fs-12 fw-bold text-dark mb-1">NISN</label>
                  <input v-model="editForm.nisn" type="text" maxlength="20" class="form-control form-control-sm font-monospace fs-12" />
                </div>
                <div class="col-12 col-md-6">
                  <label class="form-label fs-12 fw-bold text-dark mb-1">Jenis Kelamin</label>
                  <CustomSelect v-model="editForm.gender" :options="genderOptions" size="sm" prefix-icon="ri-genderless-line" />
                </div>
                <div class="col-12 col-md-6">
                  <label class="form-label fs-12 fw-bold text-dark mb-1">Kelas</label>
                  <CustomSelect v-model="editForm.grade" :options="gradeOptions" size="sm" prefix-icon="ri-graduation-cap-line" />
                </div>
                <div class="col-12 col-md-6">
                  <label class="form-label fs-12 fw-bold text-dark mb-1">Tanggal Lahir (dd/mm/yyyy)</label>
                  <IndoDatePicker v-model="editForm.birth_date" placeholder="dd/mm/yyyy" />
                </div>
                <div class="col-12 col-md-6">
                  <label class="form-label fs-12 fw-bold text-dark mb-1">No. WhatsApp Siswa</label>
                  <input v-model="editForm.wa_number" type="text" class="form-control form-control-sm font-monospace fs-12" placeholder="081234567890" />
                </div>
                <div class="col-12 col-md-6" v-if="editingStudent.participant_type === 'tim'">
                  <label class="form-label fs-12 fw-bold text-dark mb-1">Peran Tim</label>
                  <CustomSelect v-model="editForm.team_role" :options="teamRoleOptions" size="sm" prefix-icon="ri-team-line" />
                </div>
                <div :class="editingStudent.participant_type === 'tim' ? 'col-12 col-md-6' : 'col-12'">
                  <label class="form-label fs-12 fw-bold text-dark mb-1">ID Khusus / No. Dada</label>
                  <input v-model="editForm.custom_id" type="text" class="form-control form-control-sm font-monospace fs-12" />
                </div>
                <div class="col-12" v-if="editingStudent.participant_type === 'tim'">
                  <div class="form-check form-switch p-2 ps-5 rounded bg-light border">
                    <input v-model="editForm.is_captain" class="form-check-input" type="checkbox" role="switch" id="isCapSchoolDetail" />
                    <label class="form-check-label fs-12 fw-bold text-dark cursor-pointer" for="isCapSchoolDetail">
                      Jadikan sebagai Ketua / Kapten Tim
                    </label>
                  </div>
                </div>
              </div>
            </form>
          </div>
          <div class="modal-footer bg-light border-top py-2.5 px-4 d-flex justify-content-between">
            <button type="button" class="btn btn-sm btn-secondary" @click="showEditStudentModal = false" :disabled="isSavingStudent">Batal</button>
            <button type="button" class="btn btn-sm btn-primary" @click="saveStudent" :disabled="isSavingStudent">
              <span v-if="isSavingStudent" class="spinner-border spinner-border-sm me-1"></span>
              <span>{{ isSavingStudent ? 'Menyimpan...' : 'Simpan Perubahan' }}</span>
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- ============================================================== -->
    <!-- MODAL GANTI CABANG LOMBA                                       -->
    <!-- ============================================================== -->
    <div
      v-if="showSwitchModal && activeSwitchReg"
      class="modal fade show d-block"
      tabindex="-1"
      style="background: rgba(0,0,0,0.65); z-index: 1070;"
      @click.self="showSwitchModal = false"
    >
      <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
          <div class="modal-header bg-warning-subtle text-dark border-bottom border-warning-subtle py-3 px-4">
            <div>
              <h5 class="modal-title fs-15 fw-bold text-dark mb-0">Ganti Cabang Perlombaan</h5>
              <span class="fs-11 text-muted">#{{ activeSwitchReg.reg_code }} • {{ school.name }}</span>
            </div>
            <button type="button" class="btn-close" @click="showSwitchModal = false" :disabled="isSwitchingComp"></button>
          </div>
          <div class="modal-body p-4">
            <div class="p-3 rounded-3 bg-light border mb-3">
              <div class="fs-11 text-muted text-uppercase fw-bold">Cabang Saat Ini</div>
              <div class="fw-bold text-dark fs-13">{{ activeSwitchReg.competition_title }}</div>
              <div class="fs-11 text-muted mt-1">Biaya: <span class="font-monospace fw-bold text-dark">{{ formatRupiah(activeSwitchReg.total_fee) }}</span></div>
            </div>
            <div class="mb-3">
              <label class="form-label fs-12 fw-bold text-dark mb-1">Cabang Tujuan <span class="text-danger">*</span></label>
              <CustomSelect
                v-model="switchForm.new_competition_id"
                :options="switchCompOptions"
                placeholder="-- Pilih Cabang Baru --"
                size="md"
                searchable
              />
            </div>
            <div v-if="selectedNewComp" class="p-2.5 rounded-3 border mb-3 bg-light">
              <div v-if="activeSwitchReg.package_type === 'Paket All-In'" class="fs-11 text-dark">
                <i class="ri-vip-crown-fill text-warning me-1"></i> Paket All-In Komplit: Biaya tetap <strong>Rp 0</strong>.
              </div>
              <div v-else class="form-check form-switch">
                <input v-model="switchForm.adjust_fee" class="form-check-input" type="checkbox" role="switch" id="adjFeeSch" />
                <label class="form-check-label fs-12 fw-bold text-dark" for="adjFeeSch">
                  Sesuaikan biaya menjadi {{ formatRupiah(selectedNewComp.fee) }}
                </label>
              </div>
            </div>
            <div>
              <label class="form-label fs-12 fw-bold text-dark mb-1">Alasan Pergantian</label>
              <textarea v-model="switchForm.reason" class="form-control fs-12" rows="2" placeholder="Alasan perubahan cabang..."></textarea>
            </div>
          </div>
          <div class="modal-footer bg-light border-top py-2.5 px-4 d-flex justify-content-between">
            <button type="button" class="btn btn-sm btn-secondary" @click="showSwitchModal = false" :disabled="isSwitchingComp">Batal</button>
            <button type="button" class="btn btn-sm btn-primary" @click="submitSwitchCompetition" :disabled="isSwitchingComp">
              <span v-if="isSwitchingComp" class="spinner-border spinner-border-sm me-1"></span>
              <span>{{ isSwitchingComp ? 'Menyimpan...' : 'Simpan & Pindahkan' }}</span>
            </button>
          </div>
        </div>
      </div>
    </div>
  </VelzonLayout>
</template>
