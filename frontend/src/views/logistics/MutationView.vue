<script setup>
import { onMounted, ref } from 'vue';
import { ArrowLeftRight, Plus } from 'lucide-vue-next';
import BaseAlert from '@/components/ui/BaseAlert.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseListState from '@/components/ui/BaseListState.vue';
import BasePageHeader from '@/components/ui/BasePageHeader.vue';
import BasePagination from '@/components/ui/BasePagination.vue';
import { useToast } from '@/composables/core/useToast';
import { useMutations } from '@/composables/logistics/useMutations';
import { normalizeApiError } from '@/utils/http-error';
import MutationSummaryCards from './components/MutationSummaryCards.vue';
import MutationFilters from './components/MutationFilters.vue';
import MutationAuditBanner from './components/MutationAuditBanner.vue';
import MutationTable from './components/MutationTable.vue';
import MutationFormModal from './components/MutationFormModal.vue';
import MutationDetailModal from './components/MutationDetailModal.vue';

const {
  warehouses,
  medicines,
  filters,
  hasActiveFilters,
  paginationInfo,
  loading,
  warehouseLoading,
  submitting,
  exporting,
  error,
  warehouseError,
  summaryError,
  refreshError,
  summary,
  paginatedMutations,
  fetchInitialData,
  fetchWarehouses,
  fetchSummary,
  fetchMutations,
  setPage,
  setPerPage,
  applyFilters,
  resetFilters,
  addMutation,
  getMutationDetail,
  exportMutationsCsv
} = useMutations();

const toast = useToast();

onMounted(async () => {
  await fetchInitialData();
});

// Form Modal State
const isFormModalOpen = ref(false);
const formErrors = ref({});
const submitError = ref('');

// Detail Modal State
const isDetailModalOpen = ref(false);
const selectedMutation = ref(null);
const detailLoading = ref(false);
const detailError = ref('');
let latestDetailRequest = 0;
let lastRequestedMutation = null;

// Handlers
const openAddModal = () => {
  formErrors.value = {};
  submitError.value = '';
  isFormModalOpen.value = true;
};

const closeAddModal = () => {
  if (submitting.value) return;
  isFormModalOpen.value = false;
  formErrors.value = {};
  submitError.value = '';
};

const handleOpenDetail = async (mutation) => {
  if (!mutation?.id) return;
  const requestId = ++latestDetailRequest;
  lastRequestedMutation = mutation;

  selectedMutation.value = {
    id: mutation.id,
    mutationNumber: mutation.mutationNumber || `Mutasi #${mutation.id}`,
    dateDisplay: mutation.dateDisplay || '',
    mutationDate: mutation.mutationDate || '',
    sourceWarehouse: mutation.sourceWarehouse || '',
    targetWarehouse: mutation.targetWarehouse || '',
    notes: mutation.notes || '',
    totalValue: mutation.totalValue,
    items: null
  };
  detailLoading.value = true;
  detailError.value = '';
  isDetailModalOpen.value = true;

  try {
    const detail = await getMutationDetail(mutation.id);
    if (requestId !== latestDetailRequest) return;
    if (!detail || typeof detail !== 'object') {
      throw new Error('Format detail mutasi barang tidak valid.');
    }
    selectedMutation.value = detail;
  } catch (err) {
    if (requestId !== latestDetailRequest) return;
    const normalized = normalizeApiError(
      err,
      err?.message || 'Gagal memuat detail mutasi barang.'
    );
    detailError.value = normalized.message;
  } finally {
    if (requestId === latestDetailRequest) {
      detailLoading.value = false;
    }
  }
};

const closeDetailModal = () => {
  ++latestDetailRequest;
  isDetailModalOpen.value = false;
  detailLoading.value = false;
  detailError.value = '';
};

const handleRetryDetail = () => {
  if (lastRequestedMutation) {
    handleOpenDetail(lastRequestedMutation);
  }
};

const handleApplyFilters = (payload) => {
  applyFilters(payload);
};

const handleRefresh = async () => {
  if (loading.value) return;
  const res = await fetchMutations();
  if (res.stale) return;

  if (res.success) {
    toast.success('Daftar mutasi barang berhasil disegarkan.', 'Data Diperbarui');
  } else {
    toast.error(res.message || 'Gagal memuat daftar mutasi barang.', 'Gagal Menyegarkan');
  }
};

const handleRetryWarehouses = async () => {
  if (warehouseLoading.value) return;
  const res = await fetchWarehouses();
  if (!res.success) {
    toast.error(res.message || 'Pilihan gudang masih gagal dimuat.', 'Gagal Memuat Gudang');
  }
};

const handleRetrySummary = async () => {
  const res = await fetchSummary();
  if (!res.success && !res.stale) {
    toast.error(res.message || 'Ringkasan mutasi gagal dimuat.', 'Gagal Memuat Ringkasan');
  }
};

const handleFormSubmit = async (payload) => {
  if (submitting.value) return;

  formErrors.value = {};
  submitError.value = '';
  const res = await addMutation(payload);
  if (res.inFlight) return;

  if (res.success) {
    isFormModalOpen.value = false;
    formErrors.value = {};
    submitError.value = '';

    if (res.refreshFailed) {
      toast.success(
        res.refreshMessage ||
          'Mutasi barang sudah tersimpan, tetapi daftar perlu dimuat ulang.',
        'Mutasi Tersimpan, Perlu Muat Ulang'
      );
    } else {
      toast.success('Mutasi barang berhasil disimpan dan stok telah diperbarui.');
    }
  } else {
    formErrors.value = res.errors || res.fieldErrors || {};
    submitError.value = res.message || 'Gagal menyimpan mutasi barang.';
    toast.error(submitError.value);
  }
};

const handlePrint = () => {
  window.print();
};

const handleExport = async () => {
  if (exporting.value) return;
  try {
    await exportMutationsCsv();
    toast.success('Data mutasi barang berhasil diekspor ke file CSV.', 'Ekspor Berhasil');
  } catch (err) {
    toast.error(err?.message || 'Gagal mengekspor data mutasi barang.', 'Ekspor Gagal');
  }
};
</script>

<template>
  <div class="flex min-w-0 flex-col gap-6 print:p-0" :class="{ 'print:hidden': isDetailModalOpen }">
    <!-- 1. Header Halaman -->
    <div class="print:hidden">
      <BasePageHeader
        title="Mutasi Barang"
        description="Kelola perpindahan obat dan sediaan antarunit penyimpanan."
        :breadcrumbs="['Logistik Farmasi', 'Mutasi Barang']"
      >
        <template #actions>
          <BaseButton @click="openAddModal">
            <template #icon><Plus class="size-4" aria-hidden="true" /></template>
            Tambah Mutasi
          </BaseButton>
        </template>
      </BasePageHeader>
    </div>

    <!-- 2. Kartu Ringkasan -->
    <div class="print:hidden">
      <BaseAlert v-if="summaryError" tone="warning" class="mb-4">
        Ringkasan mutasi gagal dimuat: {{ summaryError }}
        <template #action>
          <BaseButton variant="secondary" size="sm" @click="handleRetrySummary">
            Muat Ulang Ringkasan
          </BaseButton>
        </template>
      </BaseAlert>
      <MutationSummaryCards :summary="summary" />
    </div>

    <!-- 3. Bagian Pencarian & Filter -->
    <div class="print:hidden">
      <MutationFilters
        :filters="filters"
        :warehouses="warehouses"
        :per-page="paginationInfo.per_page"
        :loading="loading"
        :warehouse-error="warehouseError"
        :warehouse-loading="warehouseLoading"
        :exporting="exporting"
        @apply="handleApplyFilters"
        @reset="resetFilters"
        @retry-warehouses="handleRetryWarehouses"
        @update:per-page="setPerPage"
        @refresh="handleRefresh"
        @print="handlePrint"
        @export="handleExport"
      />
    </div>

    <!-- 4. Informasi Audit Trail -->
    <div class="print:hidden">
      <MutationAuditBanner />
    </div>

    <!-- 5. Peringatan Post-Simpan bila penyegaran daftar gagal -->
    <BaseAlert v-if="refreshError" tone="warning" class="refresh-alert-banner print:hidden">
      <div class="flex flex-col gap-0.5">
        <strong class="font-semibold">
          Mutasi Sudah Tersimpan, Tetapi Daftar Perlu Dimuat Ulang.
        </strong>
        <span>{{ refreshError }} Jangan kirim ulang mutasi yang sama.</span>
      </div>
      <template #action>
        <BaseButton
          variant="secondary"
          size="sm"
          class="btn-retry-refresh"
          :disabled="loading"
          @click="handleRefresh"
        >
          Muat Ulang Daftar
        </BaseButton>
      </template>
    </BaseAlert>

    <!-- 6. Error State atau Tabel Daftar Mutasi + Paginasi -->
    <BaseListState
      v-if="error"
      framed
      :error="error"
      error-title="Gagal Memuat Daftar Mutasi"
      retry-text="Coba Lagi"
      @retry="handleRefresh"
    />

    <template v-else>
      <MutationTable
        :items="paginatedMutations"
        :pagination-info="paginationInfo"
        :offset="(paginationInfo.current_page - 1) * paginationInfo.per_page"
        :loading="loading"
        @view="handleOpenDetail"
      >
        <template #empty>
          <BaseListState
            :framed="false"
            :filtered="hasActiveFilters"
            empty-search-title="Data Mutasi Tidak Ditemukan"
            empty-search-description="Tidak ada riwayat mutasi barang yang cocok dengan kriteria filter."
            reset-text="Reset Filter"
            :empty-icon="ArrowLeftRight"
            empty-title="Belum Ada Mutasi Barang"
            empty-description="Belum terdapat catatan perpindahan stok antar gudang logistik."
            add-text="Tambah Mutasi"
            @reset="resetFilters"
            @add="openAddModal"
          />
        </template>
      </MutationTable>

      <BasePagination
        :page="paginationInfo.current_page"
        :last-page="paginationInfo.last_page"
        :total="paginationInfo.total"
        :from="paginationInfo.from"
        :to="paginationInfo.to"
        :disabled="loading"
        @change="setPage"
      />
    </template>

    <!-- 7. Modal Tambah Mutasi -->
    <MutationFormModal
      :is-open="isFormModalOpen"
      :warehouses="warehouses"
      :medicines="medicines"
      :api-errors="formErrors"
      :submit-error="submitError"
      :is-submitting="submitting"
      @close="closeAddModal"
      @submit="handleFormSubmit"
    />

    <!-- 8. Modal Detail Mutasi -->
    <MutationDetailModal
      :is-open="isDetailModalOpen"
      :mutation="selectedMutation"
      :loading="detailLoading"
      :error="detailError"
      @close="closeDetailModal"
      @retry="handleRetryDetail"
    />
  </div>
</template>
