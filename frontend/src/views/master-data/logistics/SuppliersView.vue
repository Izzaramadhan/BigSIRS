<script setup>
import { onMounted } from 'vue';
import { Plus } from 'lucide-vue-next';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseConfirmDialog from '@/components/ui/BaseConfirmDialog.vue';
import BaseListState from '@/components/ui/BaseListState.vue';
import BasePageHeader from '@/components/ui/BasePageHeader.vue';
import BasePagination from '@/components/ui/BasePagination.vue';
import SupplierFilters from '@/components/master-data/logistics/SupplierFilters.vue';
import SupplierFormModal from '@/components/master-data/logistics/SupplierFormModal.vue';
import SupplierTable from '@/components/master-data/logistics/SupplierTable.vue';
import { useMasterDataModalCrud } from '@/composables/master-data/shared/useMasterDataModalCrud';
import { useSuppliers } from '@/composables/master-data/logistics/useSuppliers';

const {
  items,
  pagination,
  filters,
  sort,
  loading,
  submitting,
  error,
  fetchSuppliers,
  createSupplier,
  updateSupplier,
  deleteSupplier,
  setPage,
  setSort,
} = useSuppliers();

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
  fetchList: fetchSuppliers,
  createItem: createSupplier,
  updateItem: updateSupplier,
  deleteItem: deleteSupplier,
  messages: {
    createSuccess: 'Supplier berhasil ditambahkan.',
    updateSuccess: 'Supplier berhasil diperbarui.',
    deleteSuccess: 'Supplier berhasil dihapus.',
    deleteError: 'Supplier gagal dihapus. Silakan coba lagi.',
    deleteSubject: 'supplier',
  },
});

onMounted(() => {
  fetchSuppliers();
});
</script>

<template>
  <div class="flex flex-col gap-6">
    <BasePageHeader
      title="Supplier"
      description="Kelola master data supplier."
      :breadcrumbs="['Dashboard', 'Master Data', 'Logistik', 'Supplier']"
    >
      <template #actions>
        <BaseButton @click="openAddModal">
          <template #icon><Plus class="size-4" aria-hidden="true" /></template>
          Tambah Supplier
        </BaseButton>
      </template>
    </BasePageHeader>

    <SupplierFilters
      :filters="filters"
      :loading="loading"
      @filter="handleFilter"
      @refresh="fetchSuppliers"
    />

    <BaseListState
      v-if="(error && !items.length) || (!loading && items.length === 0)"
      :error="error && !items.length ? error : ''"
      :filtered="hasActiveFilter"
      empty-title="Belum ada data supplier"
      add-text="Tambah Supplier"
      @retry="fetchSuppliers"
      @reset="handleResetFilters"
      @add="openAddModal"
    />

    <template v-else>
      <SupplierTable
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

    <SupplierFormModal
      :is-open="formModalOpen"
      :supplier="selectedItem"
      :is-submitting="submitting"
      :errors="formErrors"
      @close="formModalOpen = false"
      @submit="handleFormSubmit"
    />

    <BaseConfirmDialog
      :open="deleteDialogOpen"
      title="Hapus Supplier"
      :message="deleteMessage"
      confirm-text="Ya, Hapus"
      :loading="submitting"
      @close="closeDeleteDialog"
      @confirm="handleDeleteConfirm"
    />
  </div>
</template>
