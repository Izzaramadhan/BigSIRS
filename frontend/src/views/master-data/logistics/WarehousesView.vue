<script setup>
import { onMounted } from 'vue';
import { Plus } from 'lucide-vue-next';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseConfirmDialog from '@/components/ui/BaseConfirmDialog.vue';
import BaseListState from '@/components/ui/BaseListState.vue';
import BasePageHeader from '@/components/ui/BasePageHeader.vue';
import BasePagination from '@/components/ui/BasePagination.vue';
import WarehouseFilters from '@/components/master-data/logistics/WarehouseFilters.vue';
import WarehouseFormModal from '@/components/master-data/logistics/WarehouseFormModal.vue';
import WarehouseTable from '@/components/master-data/logistics/WarehouseTable.vue';
import { useMasterDataModalCrud } from '@/composables/master-data/shared/useMasterDataModalCrud';
import { useWarehouses } from '@/composables/master-data/logistics/useWarehouses';

const {
  items,
  pagination,
  filters,
  sort,
  loading,
  submitting,
  error,
  fetchWarehouses,
  createWarehouse,
  updateWarehouse,
  deleteWarehouse,
  setPage,
  setSort,
} = useWarehouses();

const {
  formModalOpen,
  deleteDialogOpen,
  selectedItem,
  formErrors,
  hasActiveFilter,
  pageInfo,
  deleteMessage,
  openAddModal,
  openEditModal,
  openDeleteDialog,
  closeDeleteDialog,
  handleFilter,
  handleResetFilters,
  handleFormSubmit,
  handleDeleteConfirm,
} = useMasterDataModalCrud({
  items,
  pagination,
  filters,
  submitting,
  fetchList: fetchWarehouses,
  createItem: createWarehouse,
  updateItem: updateWarehouse,
  deleteItem: deleteWarehouse,
  formatDeleteName: (item) =>
    item.code && item.code !== '-' ? `${item.code} - ${item.name}` : (item.name || ''),
  messages: {
    createSuccess: 'Gudang berhasil ditambahkan.',
    updateSuccess: 'Gudang berhasil diperbarui.',
    deleteSuccess: 'Gudang berhasil dihapus.',
    deleteError: 'Gudang gagal dihapus. Silakan coba lagi.',
    deleteSubject: 'gudang',
  },
});

onMounted(() => {
  fetchWarehouses();
});
</script>

<template>
  <div class="flex flex-col gap-6">
    <BasePageHeader
      title="Gudang"
      description="Kelola master data gudang."
      :breadcrumbs="['Dashboard', 'Master Data', 'Logistik', 'Gudang']"
    >
      <template #actions>
        <BaseButton @click="openAddModal">
          <template #icon><Plus class="size-4" aria-hidden="true" /></template>
          Tambah Gudang
        </BaseButton>
      </template>
    </BasePageHeader>

    <WarehouseFilters
      :filters="filters"
      :loading="loading"
      @filter="handleFilter"
      @refresh="fetchWarehouses"
    />

    <BaseListState
      v-if="(error && !items.length) || (!loading && items.length === 0)"
      :error="error && !items.length ? error : ''"
      :filtered="hasActiveFilter"
      empty-title="Belum ada data gudang"
      add-text="Tambah Gudang"
      @retry="fetchWarehouses"
      @reset="handleResetFilters"
      @add="openAddModal"
    />

    <template v-else>
      <WarehouseTable
        :items="items"
        :pagination="pagination"
        :sort="sort"
        :loading="loading"
        @sort="setSort"
        @edit="openEditModal"
        @delete="openDeleteDialog"
      />
      <BasePagination
        :page="pageInfo.page"
        :last-page="pageInfo.lastPage"
        :total="pageInfo.total"
        :from="pageInfo.from"
        :to="pageInfo.to"
        :disabled="loading"
        @change="setPage"
      />
    </template>

    <WarehouseFormModal
      :is-open="formModalOpen"
      :warehouse="selectedItem"
      :is-submitting="submitting"
      :errors="formErrors"
      @close="formModalOpen = false"
      @submit="handleFormSubmit"
    />

    <BaseConfirmDialog
      :open="deleteDialogOpen"
      title="Hapus Gudang"
      :message="deleteMessage"
      confirm-text="Ya, Hapus"
      :loading="submitting"
      @close="closeDeleteDialog"
      @confirm="handleDeleteConfirm"
    />
  </div>
</template>
