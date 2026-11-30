<script setup>
import { onMounted } from 'vue';
import { Plus } from 'lucide-vue-next';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseConfirmDialog from '@/components/ui/BaseConfirmDialog.vue';
import BaseListState from '@/components/ui/BaseListState.vue';
import BasePageHeader from '@/components/ui/BasePageHeader.vue';
import BasePagination from '@/components/ui/BasePagination.vue';
import MedicinePackageFilters from '@/components/master-data/logistics/MedicinePackageFilters.vue';
import MedicinePackageFormModal from '@/components/master-data/logistics/MedicinePackageFormModal.vue';
import MedicinePackageTable from '@/components/master-data/logistics/MedicinePackageTable.vue';
import { useMasterDataModalCrud } from '@/composables/master-data/shared/useMasterDataModalCrud';
import { useMedicinePackages } from '@/composables/master-data/logistics/useMedicinePackages';

const {
  items,
  pagination,
  filters,
  sort,
  loading,
  submitting,
  error,
  fetchMedicinePackages,
  createMedicinePackage,
  updateMedicinePackage,
  deleteMedicinePackage,
  setPage,
  setSort,
} = useMedicinePackages();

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
  fetchList: fetchMedicinePackages,
  createItem: createMedicinePackage,
  updateItem: updateMedicinePackage,
  deleteItem: deleteMedicinePackage,
  cloneOnEdit: (item) => JSON.parse(JSON.stringify(item)),
  messages: {
    createSuccess: 'Paket obat berhasil ditambahkan.',
    updateSuccess: 'Paket obat berhasil diperbarui.',
    deleteSuccess: 'Paket obat berhasil dihapus.',
    deleteError: 'Paket obat gagal dihapus. Silakan coba lagi.',
    deleteSubject: 'paket obat',
  },
});

onMounted(() => {
  fetchMedicinePackages();
});
</script>

<template>
  <div class="flex flex-col gap-6">
    <BasePageHeader
      title="Master Paket Obat"
      description="Kelola komposisi dan master data paket obat."
      :breadcrumbs="['Dashboard', 'Master Data', 'Logistik', 'Master Paket Obat']"
    >
      <template #actions>
        <BaseButton @click="openAddModal">
          <template #icon><Plus class="size-4" aria-hidden="true" /></template>
          Tambah Paket Obat
        </BaseButton>
      </template>
    </BasePageHeader>

    <MedicinePackageFilters
      :filters="filters"
      :loading="loading"
      @filter="handleFilter"
      @refresh="fetchMedicinePackages"
    />

    <BaseListState
      v-if="(error && !items.length) || (!loading && items.length === 0)"
      :error="error && !items.length ? error : ''"
      :filtered="hasActiveFilter"
      empty-title="Belum ada data paket obat"
      add-text="Tambah Paket Obat"
      @retry="fetchMedicinePackages"
      @reset="handleResetFilters"
      @add="openAddModal"
    />

    <template v-else>
      <MedicinePackageTable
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

    <MedicinePackageFormModal
      :is-open="formModalOpen"
      :package-data="selectedItem"
      :is-submitting="submitting"
      :errors="formErrors"
      @close="formModalOpen = false"
      @submit="handleFormSubmit"
    />

    <BaseConfirmDialog
      :open="deleteDialogOpen"
      title="Hapus Paket Obat"
      :message="deleteMessage"
      confirm-text="Ya, Hapus"
      :loading="submitting"
      @close="closeDeleteDialog"
      @confirm="handleDeleteConfirm"
    />
  </div>
</template>
