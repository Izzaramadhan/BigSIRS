<script setup>
import { ref, watch, onMounted } from 'vue';
import { Plus } from 'lucide-vue-next';
import BaseAlert from '@/components/ui/BaseAlert.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BasePageHeader from '@/components/ui/BasePageHeader.vue';
import { useDebouncedRef } from '@/composables/core/useDebouncedRef';
import { useToast } from '@/composables/core/useToast';
import { useInvoices } from '@/composables/logistics/useInvoices';
import InvoiceSummaryCards from './components/InvoiceSummaryCards.vue';
import InvoiceFilters from './components/InvoiceFilters.vue';
import InvoiceTable from './components/InvoiceTable.vue';
import InvoiceFormModal from './components/InvoiceFormModal.vue';
import InvoiceDetailModal from './components/InvoiceDetailModal.vue';
import InvoiceDeleteDialog from './components/InvoiceDeleteDialog.vue';

const toast = useToast();

const {
  suppliers,
  medicines,
  filters,
  appliedFilters,
  sort,
  paginationInfo,
  loading,
  submitting,
  error,
  referenceError,
  refreshError,
  summary,
  paginatedInvoices,
  isOverdue,
  getDueStatusText,
  setPage,
  setPerPage,
  setSort,
  setSearch,
  applyFilters,
  resetFilters,
  addInvoice,
  updateInvoice,
  deleteInvoice,
  formatRupiah,
  formatDateIndo,
  exportInvoicesCsv,
  fetchInvoices,
  fetchSummary,
  loadInitialData
} = useInvoices();

const searchInput = ref(filters.search || '');
const debouncedSearch = useDebouncedRef(searchInput, 300);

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

onMounted(async () => {
  await loadInitialData();
});

const isFormModalOpen = ref(false);
const isDetailModalOpen = ref(false);
const isDeleteDialogOpen = ref(false);

const selectedInvoice = ref(null);
const invoiceToDelete = ref(null);
const deleteError = ref('');

const openAddModal = () => {
  selectedInvoice.value = null;
  isFormModalOpen.value = true;
};

const handleOpenEdit = (invoice) => {
  selectedInvoice.value = { ...invoice };
  isFormModalOpen.value = true;
};

const handleOpenDetail = (invoice) => {
  selectedInvoice.value = invoice;
  isDetailModalOpen.value = true;
};

const handleOpenDelete = (invoice) => {
  deleteError.value = '';
  invoiceToDelete.value = invoice;
  isDeleteDialogOpen.value = true;
};

const closeFormModal = () => {
  if (submitting.value) return;
  isFormModalOpen.value = false;
};

const closeDeleteDialog = () => {
  if (submitting.value) return;
  isDeleteDialogOpen.value = false;
  deleteError.value = '';
};

const handleFormSubmit = async (payloadOrEvent) => {
  if (submitting.value) return;

  let payload = payloadOrEvent;
  let onSuccess = null;
  let onError = null;

  if (payloadOrEvent && typeof payloadOrEvent === 'object' && payloadOrEvent.payload) {
    payload = payloadOrEvent.payload;
    onSuccess = payloadOrEvent.onSuccess;
    onError = payloadOrEvent.onError;
  }

  const isEditing = Boolean(selectedInvoice.value);
  const res = isEditing
    ? await updateInvoice(selectedInvoice.value.id, payload)
    : await addInvoice(payload);

  if (res.success) {
    isFormModalOpen.value = false;
    selectedInvoice.value = null;
    toast.success(
      isEditing ? 'Data Faktur berhasil diperbarui.' : 'Data Faktur berhasil ditambahkan.',
      'Berhasil'
    );
    if (typeof onSuccess === 'function') onSuccess(res.data);
  } else {
    if (typeof onError === 'function') onError(res);
    toast.error(
      res.message || 'Silakan periksa kembali isian formulir faktur.',
      isEditing ? 'Gagal Memperbarui' : 'Gagal Menyimpan'
    );
  }
};

const handleDeleteConfirm = async () => {
  if (submitting.value || !invoiceToDelete.value) return;
  deleteError.value = '';

  const res = await deleteInvoice(invoiceToDelete.value.id);
  if (res.success) {
    isDeleteDialogOpen.value = false;
    invoiceToDelete.value = null;
    toast.success('Data Faktur berhasil dihapus.', 'Berhasil');
  } else {
    const message = res.message || 'Data Faktur gagal dihapus.';
    deleteError.value = message;
    toast.error(message, 'Gagal Menghapus');
  }
};

const handleApplyFilters = (payload) => {
  applyFilters(payload);
};

const handleSearchChange = (query) => {
  const raw = typeof query === 'string' ? query : '';
  filters.search = raw;
  searchInput.value = raw;
};

const handleRetryList = () => {
  return Promise.all([fetchInvoices({ preserveRowsOnError: Boolean(refreshError.value) }), fetchSummary()]);
};

const handleExport = async () => {
  const exported = await exportInvoicesCsv();
  if (exported) {
    toast.success('Data faktur berhasil diekspor ke file CSV.', 'Ekspor Berhasil');
  } else {
    toast.error('Data faktur gagal diekspor ke file CSV.', 'Ekspor Gagal');
  }
};
</script>

<template>
  <div class="flex min-w-0 flex-col gap-6">
    <BasePageHeader
      title="Data Faktur"
      description="Kelola faktur pembelian obat dan sediaan dari supplier."
      :breadcrumbs="['Logistik', 'Faktur']"
    >
      <template #actions>
        <BaseButton @click="openAddModal">
          <template #icon><Plus class="size-4" aria-hidden="true" /></template>
          Tambah Faktur
        </BaseButton>
      </template>
    </BasePageHeader>

    <div class="flex flex-col gap-5">
      <InvoiceSummaryCards
        :summary="summary"
        :format-rupiah="formatRupiah"
      />

      <InvoiceFilters
        :filters="filters"
        :suppliers="suppliers"
        :loading="loading"
        @apply="handleApplyFilters"
        @reset="resetFilters"
      />

      <BaseAlert v-if="!error && referenceError" tone="danger" role="alert">
        <span>{{ referenceError }}</span>
        <template #action>
          <BaseButton
            variant="secondary"
            size="sm"
            :disabled="loading"
            @click="loadInitialData"
          >
            Coba Lagi
          </BaseButton>
        </template>
      </BaseAlert>

      <BaseAlert v-if="!error && refreshError" tone="warning" role="alert">
        <span>{{ refreshError }}</span>
        <template #action>
          <BaseButton
            variant="secondary"
            size="sm"
            :disabled="loading"
            @click="handleRetryList"
          >
            Coba Lagi
          </BaseButton>
        </template>
      </BaseAlert>

      <InvoiceTable
        :items="paginatedInvoices"
        :pagination-info="paginationInfo"
        :sort="sort"
        :search-query="filters.search"
        :loading="loading"
        :error="error || ''"
        :format-rupiah="formatRupiah"
        :format-date-indo="formatDateIndo"
        :is-overdue="isOverdue"
        :get-due-status-text="getDueStatusText"
        @view="handleOpenDetail"
        @edit="handleOpenEdit"
        @delete="handleOpenDelete"
        @sort="setSort"
        @page-change="setPage"
        @per-page-change="setPerPage"
        @search-change="handleSearchChange"
        @reset-filter="resetFilters"
        @export="handleExport"
        @add="openAddModal"
        @retry="loadInitialData"
      />
    </div>

    <InvoiceFormModal
      :is-open="isFormModalOpen"
      :invoice="selectedInvoice"
      :suppliers="suppliers"
      :medicines="medicines"
      :is-submitting="submitting"
      :format-rupiah="formatRupiah"
      @close="closeFormModal"
      @submit="handleFormSubmit"
    />

    <InvoiceDetailModal
      :is-open="isDetailModalOpen"
      :invoice="selectedInvoice"
      :format-rupiah="formatRupiah"
      :format-date-indo="formatDateIndo"
      :is-overdue="isOverdue"
      :get-due-status-text="getDueStatusText"
      @close="isDetailModalOpen = false"
    />

    <InvoiceDeleteDialog
      :is-open="isDeleteDialogOpen"
      :invoice="invoiceToDelete"
      :is-submitting="submitting"
      :error="deleteError"
      @close="closeDeleteDialog"
      @confirm="handleDeleteConfirm"
    />
  </div>
</template>
