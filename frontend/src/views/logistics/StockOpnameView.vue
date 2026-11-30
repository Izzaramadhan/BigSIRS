<script setup>
import { onMounted, ref } from 'vue';
import { PackageSearch } from 'lucide-vue-next';
import BaseAlert from '@/components/ui/BaseAlert.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseListState from '@/components/ui/BaseListState.vue';
import BasePageHeader from '@/components/ui/BasePageHeader.vue';
import BasePagination from '@/components/ui/BasePagination.vue';
import { useToast } from '@/composables/core/useToast';
import { useStockOpnames } from '@/composables/logistics/useStockOpnames';
import StockOpnameEditModal from './components/StockOpnameEditModal.vue';
import StockOpnameFilters from './components/StockOpnameFilters.vue';
import StockOpnameTable from './components/StockOpnameTable.vue';

const {
  stocks,
  warehouses,
  filters,
  hasActiveFilters,
  paginationInfo,
  loading,
  warehouseLoading,
  submitting,
  error,
  warehouseError,
  refreshError,
  fetchWarehouses,
  fetchStockOpnames,
  applyFilters,
  resetFilters,
  setPage,
  setPerPage,
  updateStock
} = useStockOpnames();

const toast = useToast();

// Edit Modal State
const isEditModalOpen = ref(false);
const selectedStockItem = ref(null);
const apiErrors = ref({});
const submitError = ref('');

// Lifecycle: Load initial data
onMounted(async () => {
  await Promise.allSettled([fetchWarehouses(), fetchStockOpnames()]);
});

// Actions
const handleOpenEdit = (item) => {
  selectedStockItem.value = item;
  apiErrors.value = {};
  submitError.value = '';
  isEditModalOpen.value = true;
};

const handleCloseEdit = () => {
  if (submitting.value) return;
  isEditModalOpen.value = false;
  selectedStockItem.value = null;
  apiErrors.value = {};
  submitError.value = '';
};

const handleSaveEdit = async (payload, stockRowId = selectedStockItem.value?.id) => {
  const targetId = stockRowId ?? selectedStockItem.value?.id;
  if (submitting.value || !targetId) return;

  apiErrors.value = {};
  submitError.value = '';
  const res = await updateStock(targetId, payload);
  if (res.inFlight) return;

  if (res.success) {
    isEditModalOpen.value = false;
    selectedStockItem.value = null;
    apiErrors.value = {};
    submitError.value = '';

    if (res.refreshFailed) {
      toast.success(
        res.refreshMessage ||
          'Koreksi stok sudah tersimpan, tetapi daftar perlu disegarkan.',
        'Koreksi Tersimpan, Perlu Segarkan'
      );
    } else {
      toast.success(res.message || 'Stok opname berhasil diperbarui.');
    }
  } else {
    apiErrors.value = res.fieldErrors || res.errors || {};
    submitError.value = res.message || 'Terjadi kesalahan saat memperbarui stok.';
    toast.error(submitError.value, 'Gagal Memperbarui');
  }
};

const handleRefresh = async () => {
  if (loading.value) return;
  const res = await fetchStockOpnames();
  if (res.stale) return;

  if (res.success) {
    toast.success(
      'Saldo stok sediaan berhasil disegarkan dari server.',
      'Data Diperbarui'
    );
  } else {
    toast.error(
      res.message || 'Gagal memuat saldo stok sediaan.',
      'Gagal Menyegarkan'
    );
  }
};

const handleRetryWarehouses = async () => {
  if (warehouseLoading.value) return;
  const res = await fetchWarehouses();
  if (!res.success) {
    toast.error(
      res.message || 'Pilihan gudang masih gagal dimuat.',
      'Gagal Memuat Gudang'
    );
  }
};
</script>

<template>
  <div class="flex min-w-0 flex-col gap-6">
    <BasePageHeader
      title="Data Stok Opname"
      description="Kelola dan sesuaikan stok sediaan pada setiap gudang logistik."
      :breadcrumbs="['Logistik', 'Stok Opname']"
    />

    <StockOpnameFilters
      :filters="filters"
      :warehouses="warehouses"
      :per-page="paginationInfo.per_page"
      :loading="loading"
      :warehouse-error="warehouseError"
      :warehouse-loading="warehouseLoading"
      @apply="applyFilters"
      @reset="resetFilters"
      @retry-warehouses="handleRetryWarehouses"
      @update:per-page="setPerPage"
      @refresh="handleRefresh"
    />

    <BaseAlert v-if="refreshError" tone="warning" class="refresh-alert-banner">
      <div class="flex flex-col gap-0.5">
        <strong class="font-semibold">
          Koreksi Stok Sudah Tersimpan, Tetapi Daftar Perlu Disegarkan.
        </strong>
        <span>{{ refreshError }} Jangan ulangi koreksi yang sama.</span>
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

    <BaseListState
      v-if="error"
      framed
      :error="error"
      error-title="Gagal Memuat Daftar Stok"
      retry-text="Coba Lagi"
      @retry="handleRefresh"
    />

    <template v-else>
      <StockOpnameTable
        :items="stocks"
        :loading="loading"
        :offset="(paginationInfo.current_page - 1) * paginationInfo.per_page"
        @edit="handleOpenEdit"
      >
        <template #empty>
          <BaseListState
            :framed="false"
            :filtered="hasActiveFilters"
            empty-search-title="Data Tidak Ditemukan"
            empty-search-description="Tidak ada stok sediaan yang sesuai dengan pencarian atau filter."
            reset-text="Reset Filter"
            :empty-icon="PackageSearch"
            empty-title="Belum Ada Data Stok"
            empty-description="Belum terdapat stok sediaan pada gudang logistik."
            @reset="resetFilters"
          />
        </template>
      </StockOpnameTable>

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

    <StockOpnameEditModal
      :is-open="isEditModalOpen"
      :item="selectedStockItem"
      :is-submitting="submitting"
      :api-errors="apiErrors"
      :submit-error="submitError"
      @close="handleCloseEdit"
      @submit="handleSaveEdit"
    />
  </div>
</template>
