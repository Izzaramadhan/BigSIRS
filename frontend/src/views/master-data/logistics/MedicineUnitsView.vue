<script setup>
import { onMounted } from 'vue';
import { Plus } from 'lucide-vue-next';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseConfirmDialog from '@/components/ui/BaseConfirmDialog.vue';
import BaseListState from '@/components/ui/BaseListState.vue';
import BasePageHeader from '@/components/ui/BasePageHeader.vue';
import BasePagination from '@/components/ui/BasePagination.vue';
import MedicineUnitFilters from '@/components/master-data/logistics/MedicineUnitFilters.vue';
import MedicineUnitFormModal from '@/components/master-data/logistics/MedicineUnitFormModal.vue';
import MedicineUnitTable from '@/components/master-data/logistics/MedicineUnitTable.vue';
import { useMasterDataModalCrud } from '@/composables/master-data/shared/useMasterDataModalCrud';
import { useMedicineUnits } from '@/composables/master-data/logistics/useMedicineUnits';

const {
  items,
  pagination,
  filters,
  sort,
  loading,
  submitting,
  error,
  fetchMedicineUnits,
  createMedicineUnit,
  updateMedicineUnit,
  deleteMedicineUnit,
  setPage,
  setSort,
} = useMedicineUnits();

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
  fetchList: fetchMedicineUnits,
  createItem: createMedicineUnit,
  updateItem: updateMedicineUnit,
  deleteItem: deleteMedicineUnit,
  messages: {
    createSuccess: 'Satuan obat berhasil ditambahkan.',
    updateSuccess: 'Satuan obat berhasil diperbarui.',
    deleteSuccess: 'Satuan obat berhasil dihapus.',
    deleteError: 'Satuan obat gagal dihapus. Silakan coba lagi.',
    deleteSubject: 'satuan obat',
  },
});

onMounted(() => {
  fetchMedicineUnits();
});
</script>

<template>
  <div class="flex flex-col gap-6">
    <BasePageHeader
      title="Satuan Obat"
      description="Kelola master data satuan obat."
      :breadcrumbs="['Dashboard', 'Master Data', 'Logistik', 'Satuan Obat']"
    >
      <template #actions>
        <BaseButton @click="openAddModal">
          <template #icon><Plus class="size-4" aria-hidden="true" /></template>
          Tambah Satuan Obat
        </BaseButton>
      </template>
    </BasePageHeader>

    <MedicineUnitFilters
      :filters="filters"
      :loading="loading"
      @filter="handleFilter"
      @refresh="fetchMedicineUnits"
    />

    <BaseListState
      v-if="(error && !items.length) || (!loading && items.length === 0)"
      :error="error && !items.length ? error : ''"
      :filtered="hasActiveFilter"
      empty-title="Belum ada data satuan obat"
      add-text="Tambah Satuan Obat"
      @retry="fetchMedicineUnits"
      @reset="handleResetFilters"
      @add="openAddModal"
    />

    <template v-else>
      <MedicineUnitTable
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

    <MedicineUnitFormModal
      :is-open="formModalOpen"
      :unit="selectedItem"
      :is-submitting="submitting"
      :errors="formErrors"
      @close="formModalOpen = false"
      @submit="handleFormSubmit"
    />

    <BaseConfirmDialog
      :open="deleteDialogOpen"
      title="Hapus Satuan Obat"
      :message="deleteMessage"
      confirm-text="Ya, Hapus"
      :loading="submitting"
      @close="closeDeleteDialog"
      @confirm="handleDeleteConfirm"
    />
  </div>
</template>
