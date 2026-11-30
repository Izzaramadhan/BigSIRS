<script setup>
import { onMounted } from 'vue';
import { Plus } from 'lucide-vue-next';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseConfirmDialog from '@/components/ui/BaseConfirmDialog.vue';
import BaseListState from '@/components/ui/BaseListState.vue';
import BasePageHeader from '@/components/ui/BasePageHeader.vue';
import BasePagination from '@/components/ui/BasePagination.vue';
import MedicineFilters from '@/components/master-data/logistics/MedicineFilters.vue';
import MedicineFormModal from '@/components/master-data/logistics/MedicineFormModal.vue';
import MedicineTable from '@/components/master-data/logistics/MedicineTable.vue';
import { useMasterDataModalCrud } from '@/composables/master-data/shared/useMasterDataModalCrud';
import { useMedicines } from '@/composables/master-data/logistics/useMedicines';

const {
  items,
  pagination,
  filters,
  sort,
  loading,
  submitting,
  error,
  fetchMedicines,
  createMedicine,
  updateMedicine,
  deleteMedicine,
  setPage,
  setSort,
} = useMedicines();

const {
  formModalOpen,
  deleteDialogOpen,
  selectedItem,
  formErrors,
  hasActiveFilter,
  pageInfo,
  deleteMessage,
  showToast,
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
  fetchList: fetchMedicines,
  createItem: createMedicine,
  updateItem: updateMedicine,
  deleteItem: deleteMedicine,
  messages: {
    createSuccess: 'Obat berhasil ditambahkan.',
    updateSuccess: 'Obat berhasil diperbarui.',
    deleteSuccess: 'Obat berhasil dihapus.',
    deleteError: 'Obat gagal dihapus. Silakan coba lagi.',
    deleteSubject: 'obat',
  },
});

onMounted(() => {
  fetchMedicines();
});
</script>

<template>
  <div class="flex flex-col gap-6">
    <BasePageHeader
      title="Obat"
      description="Kelola master data obat."
      :breadcrumbs="['Dashboard', 'Master Data', 'Logistik', 'Obat']"
    >
      <template #actions>
        <BaseButton @click="openAddModal">
          <template #icon><Plus class="size-4" aria-hidden="true" /></template>
          Tambah Obat
        </BaseButton>
      </template>
    </BasePageHeader>

    <MedicineFilters
      :filters="filters"
      :loading="loading"
      @filter="handleFilter"
      @refresh="fetchMedicines"
    />

    <BaseListState
      v-if="(error && !items.length) || (!loading && items.length === 0)"
      :error="error && !items.length ? error : ''"
      :filtered="hasActiveFilter"
      empty-title="Belum ada data obat"
      add-text="Tambah Obat"
      @retry="fetchMedicines"
      @reset="handleResetFilters"
      @add="openAddModal"
    />

    <template v-else>
      <MedicineTable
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

    <MedicineFormModal
      :is-open="formModalOpen"
      :medicine="selectedItem"
      :is-submitting="submitting"
      :errors="formErrors"
      @close="formModalOpen = false"
      @submit="handleFormSubmit"
      @toast="showToast"
    />

    <BaseConfirmDialog
      :open="deleteDialogOpen"
      title="Hapus Obat"
      :message="deleteMessage"
      confirm-text="Ya, Hapus"
      :loading="submitting"
      @close="closeDeleteDialog"
      @confirm="handleDeleteConfirm"
    />
  </div>
</template>
