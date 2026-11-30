<script setup>
import { computed, onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { Plus } from 'lucide-vue-next';
import BaseAlert from '@/components/ui/BaseAlert.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BasePageHeader from '@/components/ui/BasePageHeader.vue';
import { useToast } from '@/composables/core/useToast';
import { usePosSales } from '@/composables/logistics/usePosSales';
import PosSaleDeleteDialog from './components/PosSaleDeleteDialog.vue';
import PosSaleFormModal from './components/PosSaleFormModal.vue';
import PosSaleTable from './components/PosSaleTable.vue';
import PosSaleVoidDialog from './components/PosSaleVoidDialog.vue';

const router = useRouter();
const toast = useToast();

const {
  sales,
  customers,
  loading,
  customersLoading,
  submitting,
  error,
  errorMessage,
  customersError,
  filters,
  paginationInfo,
  fetchSales,
  fetchCustomers,
  setSearch,
  resetFilters,
  setPage,
  setPerPage,
  createSale,
  updateSale,
  voidSale,
  deleteSale
} = usePosSales();

const listError = computed(() => errorMessage.value || error.value || '');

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

onMounted(async () => {
  await Promise.allSettled([
    fetchSales(),
    fetchCustomers()
  ]);
});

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

const handleRetryList = async () => {
  if (loading.value) return;
  const res = await fetchSales();
  if (res?.success !== false) {
    refreshError.value = '';
  }
};

const handleRetryCustomers = async () => {
  if (customersLoading.value) return;
  await fetchCustomers();
};

const handleRetryRefresh = async () => {
  const res = await fetchSales({}, { preserveExistingOnError: true });
  if (res?.success !== false) {
    refreshError.value = '';
  } else if (res.message) {
    refreshError.value = res.message;
  }
};

const handleSearch = (query) => {
  return setSearch(query);
};

const handleResetFilter = () => {
  return resetFilters();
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
      toast.success('Data penjualan bebas berhasil diperbarui.', 'Berhasil');
      if (res.refreshFailed) {
        refreshError.value = res.refreshMessage || 'Perubahan tersimpan, tetapi daftar gagal dimuat ulang.';
      } else {
        refreshError.value = '';
      }
    } else {
      formErrors.value = res.fieldErrors || {};
      formSubmitError.value = res.message || 'Terjadi kesalahan saat memperbarui data penjualan.';
      toast.error(formSubmitError.value, 'Gagal Memperbarui');
    }
    return;
  }

  const res = await createSale(payload);
  if (res.inFlight) return;
  if (res.success && res.data?.id && res.data?.status) {
    isFormModalOpen.value = false;
    refreshError.value = '';
    toast.success('Data penjualan bebas berhasil ditambahkan.', 'Berhasil Disimpan');
    router.push({ name: 'logistics.pos.detail', params: { id: res.data.id } });
  } else {
    formErrors.value = res.fieldErrors || {};
    formSubmitError.value = res.message || 'Terjadi kesalahan saat menyimpan data penjualan.';
    toast.error(formSubmitError.value, 'Gagal Menyimpan');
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
    toast.success('Data penjualan bebas telah berhasil dihapus.', 'Data Dihapus');
    const refreshRes = await fetchSales({}, { preserveExistingOnError: true });
    if (refreshRes?.success === false) {
      refreshError.value = refreshRes.message || 'Data terhapus, tetapi daftar gagal dimuat ulang.';
    } else {
      refreshError.value = '';
    }
  } else {
    deleteError.value = res.message || 'Terjadi kesalahan saat menghapus data penjualan.';
    toast.error(deleteError.value, 'Gagal Menghapus');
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
    toast.success('Status transaksi berhasil diubah menjadi Dibatalkan.', 'Transaksi Dibatalkan');
    const refreshRes = await fetchSales({}, { preserveExistingOnError: true });
    if (refreshRes?.success === false) {
      refreshError.value = refreshRes.message || 'Transaksi berhasil dibatalkan, tetapi daftar gagal dimuat ulang.';
    } else {
      refreshError.value = '';
    }
  } else {
    voidError.value = res.message || 'Terjadi kesalahan saat membatalkan transaksi.';
    toast.error(voidError.value, 'Gagal Membatalkan');
  }
};
</script>

<template>
  <div class="flex min-w-0 flex-col gap-6">
    <BasePageHeader
      title="Penjualan Bebas"
      description="Kelola data penjualan sediaan secara langsung kepada pembeli."
      :breadcrumbs="['Logistik', 'Penjualan Bebas']"
    >
      <template #actions>
        <BaseButton @click="openAddModal">
          <template #icon><Plus class="size-4" aria-hidden="true" /></template>
          Tambah Penjualan Bebas
        </BaseButton>
      </template>
    </BasePageHeader>

    <div class="flex flex-col gap-5">
      <BaseAlert v-if="refreshError" tone="warning" role="alert">
        <div>
          <strong class="block">Perubahan Sudah Tersimpan, Tetapi Daftar Gagal Dimuat Ulang.</strong>
          <span class="text-xs">{{ refreshError }} Jangan ulangi transaksi yang sama.</span>
        </div>
        <template #action>
          <BaseButton
            variant="secondary"
            size="sm"
            :disabled="loading"
            @click="handleRetryRefresh"
          >
            Muat Ulang Daftar
          </BaseButton>
        </template>
      </BaseAlert>

      <BaseAlert v-if="customersError" tone="danger" role="alert">
        <div>
          <strong class="block">Referensi Pembeli Gagal Dimuat.</strong>
          <span class="text-xs">{{ customersError }}</span>
        </div>
        <template #action>
          <BaseButton
            variant="secondary"
            size="sm"
            :disabled="customersLoading"
            @click="handleRetryCustomers"
          >
            {{ customersLoading ? 'Memuat...' : 'Coba Lagi' }}
          </BaseButton>
        </template>
      </BaseAlert>

      <PosSaleTable
        :items="sales"
        :pagination-info="paginationInfo"
        :loading="loading"
        :error="listError"
        :search="filters.search"
        @view="handleViewDetail"
        @edit="handleOpenEdit"
        @void="handleOpenVoid"
        @delete="handleOpenDelete"
        @search="handleSearch"
        @reset-filter="handleResetFilter"
        @retry="handleRetryList"
        @page-change="setPage"
        @per-page-change="setPerPage"
      />
    </div>

    <PosSaleFormModal
      :is-open="isFormModalOpen"
      :sale-to-edit="saleToEdit"
      :customers="customers"
      :customers-loading="customersLoading"
      :customers-error="customersError"
      :is-submitting="submitting"
      :api-errors="formErrors"
      :submit-error="formSubmitError"
      @close="closeFormModal"
      @submit="handleFormSubmit"
      @retry-customers="handleRetryCustomers"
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
