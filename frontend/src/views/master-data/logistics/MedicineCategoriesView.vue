<script setup>
import { onMounted } from 'vue';
import { Plus } from 'lucide-vue-next';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseConfirmDialog from '@/components/ui/BaseConfirmDialog.vue';
import BaseListState from '@/components/ui/BaseListState.vue';
import BasePageHeader from '@/components/ui/BasePageHeader.vue';
import BasePagination from '@/components/ui/BasePagination.vue';
import MedicineCategoryFilters from '@/components/master-data/logistics/MedicineCategoryFilters.vue';
import MedicineCategoryFormModal from '@/components/master-data/logistics/MedicineCategoryFormModal.vue';
import MedicineCategoryTable from '@/components/master-data/logistics/MedicineCategoryTable.vue';
import { useMasterDataModalCrud } from '@/composables/master-data/shared/useMasterDataModalCrud';
import { useMedicineCategories } from '@/composables/master-data/logistics/useMedicineCategories';

const {
  items,
  pagination,
  filters,
  sort,
  loading,
  submitting,
  error,
  fetchMedicineCategories,
  createMedicineCategory,
  updateMedicineCategory,
  deleteMedicineCategory,
  setPage,
  setSort,
} = useMedicineCategories();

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
  fetchList: fetchMedicineCategories,
  createItem: createMedicineCategory,
  updateItem: updateMedicineCategory,
  deleteItem: deleteMedicineCategory,
  messages: {
    createSuccess: 'Kategori obat berhasil ditambahkan.',
    updateSuccess: 'Kategori obat berhasil diperbarui.',
    deleteSuccess: 'Kategori obat berhasil dihapus.',
    deleteError: 'Kategori obat gagal dihapus. Silakan coba lagi.',
    deleteSubject: 'kategori obat',
  },
});

onMounted(() => {
  fetchMedicineCategories();
});
</script>

<template>
  <div class="flex flex-col gap-6">
    <BasePageHeader
      title="Kategori Obat"
      description="Kelola master data kategori obat."
      :breadcrumbs="['Dashboard', 'Master Data', 'Logistik', 'Kategori Obat']"
    >
      <template #actions>
        <BaseButton @click="openAddModal">
          <template #icon><Plus class="size-4" aria-hidden="true" /></template>
          Tambah Kategori Obat
        </BaseButton>
      </template>
    </BasePageHeader>

    <MedicineCategoryFilters
      :filters="filters"
      :loading="loading"
      @filter="handleFilter"
      @refresh="fetchMedicineCategories"
    />

    <BaseListState
      v-if="(error && !items.length) || (!loading && items.length === 0)"
      :error="error && !items.length ? error : ''"
      :filtered="hasActiveFilter"
      empty-title="Belum ada data kategori obat"
      add-text="Tambah Kategori Obat"
      @retry="fetchMedicineCategories"
      @reset="handleResetFilters"
      @add="openAddModal"
    />

    <template v-else>
      <MedicineCategoryTable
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

    <MedicineCategoryFormModal
      :is-open="formModalOpen"
      :category="selectedItem"
      :is-submitting="submitting"
      :errors="formErrors"
      @close="formModalOpen = false"
      @submit="handleFormSubmit"
    />

    <BaseConfirmDialog
      :open="deleteDialogOpen"
      title="Hapus Kategori Obat"
      :message="deleteMessage"
      confirm-text="Ya, Hapus"
      :loading="submitting"
      @close="closeDeleteDialog"
      @confirm="handleDeleteConfirm"
    />
  </div>
</template>
