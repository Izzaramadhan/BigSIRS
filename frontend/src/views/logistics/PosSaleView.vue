<script setup>
import { ref, onMounted } from 'vue';
import { useRouter } from 'vue-router';
import { usePosSales } from '@/composables/logistics/usePosSales';
import AppToast from '@/components/common/AppToast.vue';
import PosSaleTable from './components/PosSaleTable.vue';
import PosSaleFormModal from './components/PosSaleFormModal.vue';
import PosSaleDeleteDialog from './components/PosSaleDeleteDialog.vue';
import PosSaleVoidDialog from './components/PosSaleVoidDialog.vue';

const router = useRouter();

const {
  sales,
  customers,
  loading,
  submitting,
  filters,
  paginationInfo,
  fetchSales,
  fetchCustomers,
  setPage,
  setPerPage,
  createSale,
  updateSale,
  voidSale,
  deleteSale
} = usePosSales();

// Modal States
const isFormModalOpen = ref(false);
const isDeleteDialogOpen = ref(false);
const isVoidDialogOpen = ref(false);

const saleToEdit = ref(null);
const saleToDelete = ref(null);
const saleToVoid = ref(null);

const formErrors = ref({});
const formSubmitError = ref('');
const deleteError = ref('');
const voidError = ref('');
const refreshError = ref('');

// Toast Notification State
const toast = ref({
  show: false,
  type: 'success',
  title: '',
  message: ''
});

const showToast = ({ type = 'success', title, message }) => {
  toast.value = { show: true, type, title, message };
};

const closeToast = () => {
  toast.value.show = false;
};

onMounted(async () => {
  await Promise.allSettled([
    fetchSales(),
    fetchCustomers()
  ]);
});

// Handlers
const openAddModal = () => {
  saleToEdit.value = null;
  formErrors.value = {};
  formSubmitError.value = '';
  isFormModalOpen.value = true;
};

const handleOpenEdit = (sale) => {
  saleToEdit.value = sale;
  formErrors.value = {};
  formSubmitError.value = '';
  isFormModalOpen.value = true;
};

const closeFormModal = () => {
  if (submitting.value) return;
  isFormModalOpen.value = false;
  formErrors.value = {};
  formSubmitError.value = '';
};

const handleViewDetail = (sale) => {
  if (router) {
    router.push({ name: 'logistics.pos.detail', params: { id: sale.id } });
  }
};

const handleOpenDelete = (sale) => {
  saleToDelete.value = sale;
  deleteError.value = '';
  isDeleteDialogOpen.value = true;
};

const closeDeleteDialog = () => {
  if (submitting.value) return;
  isDeleteDialogOpen.value = false;
  deleteError.value = '';
};

const handleOpenVoid = (sale) => {
  saleToVoid.value = sale;
  voidError.value = '';
  isVoidDialogOpen.value = true;
};

const closeVoidDialog = () => {
  if (submitting.value) return;
  isVoidDialogOpen.value = false;
  voidError.value = '';
};

const handleRetryRefresh = async () => {
  const res = await fetchSales();
  if (res?.success !== false) {
    refreshError.value = '';
  } else if (res.message) {
    refreshError.value = res.message;
  }
};

const handleSearch = (query) => {
  filters.search = query;
  setPage(1);
  fetchSales({ search: query });
};

const handleResetFilter = () => {
  filters.search = '';
  setPage(1);
  fetchSales({ search: '' });
};

const handleFormSubmit = async (payload) => {
  if (submitting.value) return;
  formErrors.value = {};
  formSubmitError.value = '';

  if (saleToEdit.value) {
    const res = await updateSale(saleToEdit.value.id, payload);
    if (res.inFlight) return;
    if (res.success) {
      isFormModalOpen.value = false;
      saleToEdit.value = null;
      showToast({
        type: 'success',
        title: 'Berhasil',
        message: 'Data penjualan bebas berhasil diperbarui.'
      });
      if (res.refreshFailed) {
        refreshError.value = res.refreshMessage || 'Perubahan tersimpan, tetapi daftar gagal dimuat ulang.';
      } else {
        refreshError.value = '';
      }
    } else {
      formErrors.value = res.fieldErrors || {};
      formSubmitError.value = res.message || 'Terjadi kesalahan saat memperbarui data penjualan.';
      showToast({
        type: 'error',
        title: 'Gagal Memperbarui',
        message: formSubmitError.value
      });
    }
    return;
  }

  const res = await createSale(payload);
  if (res.inFlight) return;
  if (res.success && res.data?.id && res.data?.status) {
    isFormModalOpen.value = false;
    refreshError.value = '';
    showToast({
      type: 'success',
      title: 'Berhasil Disimpan',
      message: 'Data penjualan bebas berhasil ditambahkan.'
    });
    router.push({ name: 'logistics.pos.detail', params: { id: res.data.id } });
  } else {
    formErrors.value = res.fieldErrors || {};
    formSubmitError.value = res.message || 'Terjadi kesalahan saat menyimpan data penjualan.';
    showToast({
      type: 'error',
      title: 'Gagal Menyimpan',
      message: formSubmitError.value
    });
  }
};

const handleDeleteConfirm = async () => {
  if (submitting.value || !saleToDelete.value) return;
  deleteError.value = '';
  const res = await deleteSale(saleToDelete.value.id);
  if (res.inFlight) return;
  if (res.success) {
    isDeleteDialogOpen.value = false;
    saleToDelete.value = null;
    showToast({
      type: 'success',
      title: 'Data Dihapus',
      message: 'Data penjualan bebas telah berhasil dihapus.'
    });
    const refreshRes = await fetchSales();
    if (refreshRes?.success === false) {
      refreshError.value = refreshRes.message || 'Data terhapus, tetapi daftar gagal dimuat ulang.';
    } else {
      refreshError.value = '';
    }
  } else {
    deleteError.value = res.message || 'Terjadi kesalahan saat menghapus data penjualan.';
    showToast({
      type: 'error',
      title: 'Gagal Menghapus',
      message: deleteError.value
    });
  }
};

const handleVoidConfirm = async ({ id, reason }) => {
  if (submitting.value || !id) return;
  voidError.value = '';
  const res = await voidSale(id, reason);
  if (res.inFlight) return;
  if (res.success) {
    isVoidDialogOpen.value = false;
    saleToVoid.value = null;
    showToast({
      type: 'success',
      title: 'Transaksi Dibatalkan',
      message: 'Status transaksi berhasil diubah menjadi Dibatalkan.'
    });
    const refreshRes = await fetchSales();
    if (refreshRes?.success === false) {
      refreshError.value = refreshRes.message || 'Transaksi berhasil dibatalkan, tetapi daftar gagal dimuat ulang.';
    } else {
      refreshError.value = '';
    }
  } else {
    voidError.value = res.message || 'Terjadi kesalahan saat membatalkan transaksi.';
    showToast({
      type: 'error',
      title: 'Gagal Membatalkan',
      message: voidError.value
    });
  }
};
</script>

<template>
  <div class="page-container pos-sales-page">
    <!-- Notification Toast -->
    <AppToast
      :show="toast.show"
      :type="toast.type"
      :title="toast.title"
      :message="toast.message"
      @close="closeToast"
    />

    <!-- Header Halaman Standar BigSIRS -->
    <div class="page-header">
      <div class="header-content">
        <div class="breadcrumbs">
          <span>Logistik</span>
          <span class="separator">/</span>
          <span class="current">Penjualan Bebas</span>
        </div>
        <div class="title-row">
          <h1 class="page-title">Penjualan Bebas</h1>
          <span class="module-badge">
            <span class="bullet-dot">•</span> SIMRS-LOG
          </span>
        </div>
        <p class="page-subtitle">
          Kelola data penjualan sediaan secara langsung kepada pembeli.
        </p>
      </div>

      <div class="header-actions">
        <button
          type="button"
          class="btn-primary"
          @click="openAddModal"
        >
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <line x1="12" y1="5" x2="12" y2="19"></line>
            <line x1="5" y1="12" x2="19" y2="12"></line>
          </svg>
          Tambah Penjualan Bebas
        </button>
      </div>
    </div>

    <!-- Page Content Flow -->
    <div class="page-content">
      <div
        v-if="refreshError"
        class="refresh-alert-banner"
        role="alert"
      >
        <div class="refresh-alert-content">
          <strong>Perubahan Sudah Tersimpan, Tetapi Daftar Gagal Dimuat Ulang.</strong>
          <span>{{ refreshError }} Jangan ulangi transaksi yang sama.</span>
        </div>
        <button
          type="button"
          class="btn-retry-refresh"
          :disabled="loading"
          @click="handleRetryRefresh"
        >
          Muat Ulang Daftar
        </button>
      </div>

      <!-- Tabel Penjualan Bebas (4 Kolom Sederhana) -->
      <PosSaleTable
        :items="sales"
        :pagination-info="paginationInfo"
        :loading="loading"
        :search="filters.search"
        @view="handleViewDetail"
        @edit="handleOpenEdit"
        @void="handleOpenVoid"
        @delete="handleOpenDelete"
        @search="handleSearch"
        @reset-filter="handleResetFilter"
        @page-change="setPage"
        @per-page-change="setPerPage"
      />
    </div>

    <!-- Interactive Modals & Dialogs -->
    <PosSaleFormModal
      :is-open="isFormModalOpen"
      :sale-to-edit="saleToEdit"
      :customers="customers"
      :is-submitting="submitting"
      :api-errors="formErrors"
      :submit-error="formSubmitError"
      @close="closeFormModal"
      @submit="handleFormSubmit"
    />

    <PosSaleDeleteDialog
      :is-open="isDeleteDialogOpen"
      :sale="saleToDelete"
      :submitting="submitting"
      :error="deleteError"
      @close="closeDeleteDialog"
      @confirm="handleDeleteConfirm"
    />

    <PosSaleVoidDialog
      :is-open="isVoidDialogOpen"
      :sale="saleToVoid"
      :submitting="submitting"
      :error="voidError"
      @close="closeVoidDialog"
      @confirm="handleVoidConfirm"
    />
  </div>
</template>

<style scoped>
.page-container {
  padding: 1.5rem 2rem 2.5rem 2rem;
  display: flex;
  flex-direction: column;
  gap: 1.5rem;
}

/* Page Header */
.page-header {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  flex-wrap: wrap;
  gap: 1.25rem;
  border-bottom: 1px solid var(--color-border-soft, #e2e8f0);
  padding-bottom: 1.25rem;
}

.breadcrumbs {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  font-size: 0.825rem;
  color: var(--color-text-muted, #64748b);
  margin-bottom: 0.4rem;
}

.breadcrumbs .separator {
  color: #cbd5e1;
}

.breadcrumbs .current {
  color: var(--color-primary, #087f78);
  font-weight: 600;
}

.title-row {
  display: flex;
  align-items: center;
  gap: 0.75rem;
  margin-bottom: 0.35rem;
}

.page-title {
  font-size: 1.65rem;
  font-weight: 700;
  color: var(--color-text-navy, #17243d);
  margin: 0;
  letter-spacing: -0.02em;
}

.module-badge {
  display: inline-flex;
  align-items: center;
  gap: 0.35rem;
  background-color: var(--color-primary-light, #e0f2f1);
  color: var(--color-primary, #008779);
  padding: 0.2rem 0.6rem;
  border-radius: 9999px;
  font-size: 0.75rem;
  font-weight: 700;
  letter-spacing: 0.04em;
}

.bullet-dot {
  font-size: 0.9rem;
  line-height: 1;
}

.page-subtitle {
  color: var(--color-text-muted, #64748b);
  font-size: 0.875rem;
  margin: 0;
  max-width: 680px;
  line-height: 1.45;
}

.header-actions {
  display: flex;
  align-items: center;
  gap: 0.75rem;
}

.btn-primary {
  display: inline-flex;
  align-items: center;
  gap: 0.5rem;
  background-color: var(--color-primary, #008779);
  color: #ffffff;
  padding: 0.6rem 1.2rem;
  border-radius: 8px;
  font-size: 0.875rem;
  font-weight: 600;
  border: 1px solid transparent;
  cursor: pointer;
  transition: all 0.2s ease;
  box-shadow: 0 1px 2px rgba(0, 0, 0, 0.05);
}

.btn-primary:hover {
  background-color: #007366;
  transform: translateY(-1px);
  box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
}

.btn-primary svg {
  width: 16px;
  height: 16px;
}

.page-content {
  display: flex;
  flex-direction: column;
  gap: 1.5rem;
}

.refresh-alert-banner {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 1rem;
  flex-wrap: wrap;
  padding: 0.9rem 1.15rem;
  border-radius: 10px;
  background-color: #fffbeb;
  border: 1px solid #fcd34d;
  color: #92400e;
  font-size: 0.85rem;
}

.refresh-alert-content {
  display: flex;
  flex-direction: column;
  gap: 0.2rem;
}

.btn-retry-refresh {
  padding: 0.45rem 0.9rem;
  border-radius: 7px;
  background-color: #ffffff;
  border: 1px solid #d97706;
  color: #92400e;
  font-size: 0.82rem;
  font-weight: 600;
  cursor: pointer;
}

.btn-retry-refresh:disabled {
  opacity: 0.6;
  cursor: not-allowed;
}
</style>
