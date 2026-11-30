<script setup>
import { ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import { PackageMinus, Plus } from 'lucide-vue-next';
import BaseAlert from '@/components/ui/BaseAlert.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseListState from '@/components/ui/BaseListState.vue';
import BasePageHeader from '@/components/ui/BasePageHeader.vue';
import BasePagination from '@/components/ui/BasePagination.vue';
import BaseSearchToolbar from '@/components/ui/BaseSearchToolbar.vue';
import { fieldControlClass } from '@/components/ui/fieldControlClass';
import { useDebouncedRef } from '@/composables/core/useDebouncedRef';
import { useToast } from '@/composables/core/useToast';
import { useGoodsIssues } from '@/composables/logistics/useGoodsIssues';
import GoodsIssueCancelDialog from './components/GoodsIssueCancelDialog.vue';
import GoodsIssueDeleteDialog from './components/GoodsIssueDeleteDialog.vue';
import GoodsIssueFormModal from './components/GoodsIssueFormModal.vue';
import GoodsIssueTable from './components/GoodsIssueTable.vue';
import {
  PER_PAGE_OPTIONS,
  mapGoodsIssueApiErrors,
  resolveGoodsIssueStatusCode
} from './components/goodsIssue.helpers';

const router = useRouter();
const toast = useToast();

const {
  officers,
  filters,
  appliedFilters,
  paginationInfo,
  loading,
  optionsLoading,
  submitting,
  error,
  optionsError,
  paginatedIssues,
  fetchIssues,
  fetchFormOptions,
  setSearch,
  resetFilters,
  setPage,
  setPerPage,
  createIssue,
  updateIssue,
  cancelIssue,
  deleteIssue
} = useGoodsIssues();

const searchInput = ref(filters.search || '');
const debouncedSearch = useDebouncedRef(searchInput, 350);

watch(
  () => appliedFilters.search,
  (val) => {
    const incoming = val || '';
    if (searchInput.value.trim() !== incoming.trim()) {
      searchInput.value = incoming;
    }
  }
);

watch(debouncedSearch, (val) => {
  const normalized = typeof val === 'string' ? val.trim() : '';
  const current = (appliedFilters.search || '').trim();
  if (normalized !== current) {
    setSearch(normalized);
  }
});

// Modal & Dialog States
const isFormModalOpen = ref(false);
const isDeleteDialogOpen = ref(false);
const isCancelDialogOpen = ref(false);

const issueToEdit = ref(null);
const issueToDelete = ref(null);
const issueToCancel = ref(null);
const formErrors = ref({});
const submitError = ref('');
const cancelError = ref('');

const openAddModal = () => {
  if (submitting.value) return;
  issueToEdit.value = null;
  formErrors.value = {};
  submitError.value = '';
  isFormModalOpen.value = true;
};

const closeFormModal = () => {
  if (submitting.value) return;
  isFormModalOpen.value = false;
  issueToEdit.value = null;
  formErrors.value = {};
  submitError.value = '';
};

const handleOpenEdit = (issue) => {
  if (submitting.value) return;
  if (resolveGoodsIssueStatusCode(issue) !== 'draft') {
    toast.error('Hanya dokumen berstatus Draft yang dapat diubah.', 'Tidak Dapat Diedit');
    return;
  }
  issueToEdit.value = issue;
  formErrors.value = {};
  submitError.value = '';
  isFormModalOpen.value = true;
};

const handleViewDetail = (issue) => {
  if (router && issue?.id) {
    router.push({ name: 'logistics.goods-issues.detail', params: { id: issue.id } });
  }
};

const handleOpenDelete = (issue) => {
  if (submitting.value) return;
  if (resolveGoodsIssueStatusCode(issue) !== 'draft') {
    toast.error(
      'Dokumen berstatus Selesai atau Dibatalkan tidak dapat dihapus. Gunakan Batalkan untuk dokumen Selesai.',
      'Tidak Dapat Dihapus'
    );
    return;
  }
  issueToDelete.value = issue;
  isDeleteDialogOpen.value = true;
};

const closeDeleteDialog = () => {
  if (submitting.value) return;
  isDeleteDialogOpen.value = false;
  issueToDelete.value = null;
};

const handleOpenCancel = (issue) => {
  if (submitting.value) return;
  if (resolveGoodsIssueStatusCode(issue) === 'cancelled') return;
  issueToCancel.value = issue;
  cancelError.value = '';
  isCancelDialogOpen.value = true;
};

const closeCancelDialog = () => {
  if (submitting.value) return;
  isCancelDialogOpen.value = false;
  issueToCancel.value = null;
  cancelError.value = '';
};

const handlePerPageChange = (event) => {
  setPerPage(Number(event.target.value));
};

const handleResetFilter = () => {
  searchInput.value = '';
  resetFilters();
};

const handleRefresh = async () => {
  if (loading.value) return;
  const res = await fetchIssues();
  if (res?.stale) return;

  if (res?.success) {
    toast.success('Data pengeluaran barang berhasil disegarkan.', 'Data Diperbarui');
  } else {
    toast.error(res?.message || 'Gagal menyegarkan data pengeluaran barang.', 'Gagal Memuat');
  }
};

const handleRetryOfficers = async () => {
  if (optionsLoading.value) return;
  const res = await fetchFormOptions();
  if (!res?.success) {
    toast.error(res?.message || 'Pilihan petugas gagal dimuat.', 'Gagal Memuat Petugas');
  }
};

const handleFormSubmit = async (payload) => {
  if (submitting.value) return;

  formErrors.value = {};
  submitError.value = '';

  if (issueToEdit.value) {
    const res = await updateIssue(issueToEdit.value.id, payload, true);
    if (res?.inFlight) return;

    if (res.success) {
      isFormModalOpen.value = false;
      issueToEdit.value = null;
      formErrors.value = {};
      submitError.value = '';
      if (res.refreshError) {
        toast.success(
          'Draft pengeluaran diperbarui, tetapi daftar gagal disegarkan. Silakan muat ulang.',
          'Berhasil, Perlu Segarkan'
        );
      } else {
        toast.success('Data draft pengeluaran barang berhasil diperbarui.');
      }
    } else {
      formErrors.value = mapGoodsIssueApiErrors(res.errors);
      submitError.value = res.message || 'Terjadi kesalahan saat memperbarui data pengeluaran.';
      toast.error(submitError.value, 'Gagal Memperbarui');
    }
    return;
  }

  const res = await createIssue(payload, true);
  if (res?.inFlight) return;

  if (res.success) {
    isFormModalOpen.value = false;
    formErrors.value = {};
    submitError.value = '';
    toast.success(
      'Draft pengeluaran barang dibuat. Silakan tambahkan detail sediaan lalu finalisasi.',
      'Draft Dibuat'
    );
    const createdId = res.data?.id;
    if (createdId && router) {
      router.push({ name: 'logistics.goods-issues.detail', params: { id: createdId } });
    }
  } else {
    formErrors.value = mapGoodsIssueApiErrors(res.errors);
    submitError.value = res.message || 'Terjadi kesalahan saat menyimpan pengeluaran.';
    toast.error(submitError.value, 'Gagal Menyimpan');
  }
};

const handleDeleteConfirm = async () => {
  if (!issueToDelete.value || submitting.value) return;
  const res = await deleteIssue(issueToDelete.value.id);
  if (res?.inFlight) return;

  if (res.success) {
    isDeleteDialogOpen.value = false;
    issueToDelete.value = null;
    if (res.refreshError) {
      toast.success('Draft dihapus, tetapi daftar gagal disegarkan.', 'Draft Dihapus');
    } else {
      toast.success('Draft pengeluaran barang telah berhasil dihapus.', 'Draft Dihapus');
    }
  } else {
    toast.error(res.message || 'Terjadi kesalahan saat menghapus data pengeluaran.', 'Gagal Menghapus');
  }
};

const handleCancelConfirm = async ({ id, reason }) => {
  if (!id || submitting.value) return;
  cancelError.value = '';
  const res = await cancelIssue(id, reason);
  if (res?.inFlight) return;

  if (res.success) {
    isCancelDialogOpen.value = false;
    issueToCancel.value = null;
    cancelError.value = '';
    if (res.refreshError) {
      toast.success('Dokumen dibatalkan, tetapi daftar gagal disegarkan.', 'Pengeluaran Dibatalkan');
    } else {
      toast.success('Dokumen pengeluaran berhasil dibatalkan.', 'Pengeluaran Dibatalkan');
    }
  } else {
    cancelError.value = res.message || 'Gagal membatalkan pengeluaran barang.';
    toast.error(cancelError.value, 'Gagal Membatalkan');
  }
};
</script>

<template>
  <div class="flex min-w-0 flex-col gap-6">
    <BasePageHeader
      title="Pengeluaran Barang"
      description="Kelola pengeluaran obat dan sediaan untuk kebutuhan nonpenjualan serta mutasi pengurangan kartu inventori."
      :breadcrumbs="['Logistik', 'Pengeluaran Barang']"
    >
      <template #actions>
        <BaseButton :disabled="submitting" @click="openAddModal">
          <template #icon><Plus class="size-4" aria-hidden="true" /></template>
          Tambah Pengeluaran
        </BaseButton>
      </template>
    </BasePageHeader>

    <BaseAlert v-if="optionsError" tone="warning">
      <span>{{ optionsError }}</span>
      <template #action>
        <BaseButton
          variant="secondary"
          size="sm"
          :disabled="optionsLoading"
          @click="handleRetryOfficers"
        >
          Coba Lagi
        </BaseButton>
      </template>
    </BaseAlert>

    <BaseSearchToolbar
      v-model="searchInput"
      label="Cari pengeluaran barang"
      placeholder="Cari tanggal, petugas, atau keperluan..."
      :loading="loading"
      refresh-title="Segarkan daftar pengeluaran"
      @refresh="handleRefresh"
    >
      <template #filters>
        <label for="goods-issue-per-page" class="flex items-center gap-2 text-sm text-fg-muted">
          <span>Tampilkan</span>
          <select
            id="goods-issue-per-page"
            :value="paginationInfo.per_page"
            :class="[fieldControlClass(), 'w-auto']"
            :disabled="loading"
            @change="handlePerPageChange"
          >
            <option v-for="size in PER_PAGE_OPTIONS" :key="size" :value="size">
              {{ size }}
            </option>
          </select>
          <span>data</span>
        </label>
      </template>
    </BaseSearchToolbar>

    <BaseListState
      v-if="error"
      framed
      :error="error"
      error-title="Gagal Memuat Daftar Pengeluaran"
      retry-text="Coba Lagi"
      @retry="handleRefresh"
    />

    <template v-else>
      <GoodsIssueTable
        :items="paginatedIssues"
        :pagination-info="paginationInfo"
        :loading="loading"
        @view="handleViewDetail"
        @edit="handleOpenEdit"
        @cancel="handleOpenCancel"
        @delete="handleOpenDelete"
      >
        <template #empty>
          <BaseListState
            :framed="false"
            :filtered="Boolean(appliedFilters.search)"
            empty-search-title="Data Pengeluaran Barang Tidak Ditemukan"
            empty-search-description="Tidak ada data pengeluaran yang cocok dengan kriteria pencarian Anda."
            reset-text="Reset Filter"
            :empty-icon="PackageMinus"
            empty-title="Belum Ada Pengeluaran Barang"
            empty-description="Belum terdapat dokumen pengeluaran barang nonpenjualan."
            add-text="Tambah Pengeluaran"
            @reset="handleResetFilter"
            @add="openAddModal"
          />
        </template>
      </GoodsIssueTable>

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

    <GoodsIssueFormModal
      :is-open="isFormModalOpen"
      :issue-to-edit="issueToEdit"
      :officers="officers"
      :officers-loading="optionsLoading"
      :officers-error="optionsError"
      :is-submitting="submitting"
      :api-errors="formErrors"
      :submit-error="submitError"
      @close="closeFormModal"
      @submit="handleFormSubmit"
      @retry-officers="handleRetryOfficers"
    />

    <GoodsIssueDeleteDialog
      :is-open="isDeleteDialogOpen"
      :issue="issueToDelete"
      :is-submitting="submitting"
      @close="closeDeleteDialog"
      @confirm="handleDeleteConfirm"
    />

    <GoodsIssueCancelDialog
      :is-open="isCancelDialogOpen"
      :issue="issueToCancel"
      :is-submitting="submitting"
      :error="cancelError"
      @close="closeCancelDialog"
      @confirm="handleCancelConfirm"
    />
  </div>
</template>
