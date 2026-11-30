<script setup>
import { onMounted } from 'vue';
import { Plus } from 'lucide-vue-next';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseConfirmDialog from '@/components/ui/BaseConfirmDialog.vue';
import BaseListState from '@/components/ui/BaseListState.vue';
import BasePageHeader from '@/components/ui/BasePageHeader.vue';
import BasePagination from '@/components/ui/BasePagination.vue';
import RadiologyCategoryFilters from '@/components/master-data/radiology/RadiologyCategoryFilters.vue';
import RadiologyCategoryModal from '@/components/master-data/radiology/RadiologyCategoryModal.vue';
import RadiologyCategoryTable from '@/components/master-data/radiology/RadiologyCategoryTable.vue';
import { useRadiologyCrudView } from '@/composables/master-data/radiology/useRadiologyCrudView';
import { useRadiologyCategories } from '@/composables/master-data/radiology/useRadiologyCategories';

const {
  items,
  pagination,
  filters,
  sort,
  loading,
  submitting,
  error,
  fetchCategories,
  createCategory,
  updateCategory,
  deleteCategory,
  setPage,
  setSort,
} = useRadiologyCategories();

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
} = useRadiologyCrudView({
  items,
  pagination,
  filters,
  submitting,
  fetchList: fetchCategories,
  createItem: createCategory,
  updateItem: updateCategory,
  deleteItem: deleteCategory,
  messages: {
    createSuccess: 'Kategori radiologi berhasil ditambahkan.',
    updateSuccess: 'Kategori radiologi berhasil diperbarui.',
    deleteSuccess: 'Kategori radiologi berhasil dihapus.',
    deleteError: 'Kategori radiologi gagal dihapus. Silakan coba lagi.',
    deleteSubject: 'kategori radiologi',
  },
});

onMounted(() => {
  fetchCategories();
});
</script>

<template>
  <div class="flex flex-col gap-6">
    <BasePageHeader
      title="Kategori Rad"
      description="Kelola master data kategori radiologi."
      :breadcrumbs="['Dashboard', 'Master Data', 'Data Radiologi', 'Kategori Rad']"
    >
      <template #actions>
        <BaseButton @click="openAddModal">
          <template #icon><Plus class="size-4" aria-hidden="true" /></template>
          Tambah Kategori Rad
        </BaseButton>
      </template>
    </BasePageHeader>

    <RadiologyCategoryFilters
      :filters="filters"
      :loading="loading"
      @filter="handleFilter"
      @refresh="fetchCategories"
    />

    <BaseListState
      v-if="(error && !items.length) || (!loading && items.length === 0)"
      :error="error && !items.length ? error : ''"
      :filtered="hasActiveFilter"
      empty-title="Belum ada data kategori radiologi"
      add-text="Tambah Kategori Rad"
      @retry="fetchCategories"
      @reset="handleResetFilters"
      @add="openAddModal"
    />

    <template v-else>
      <RadiologyCategoryTable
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

    <RadiologyCategoryModal
      :is-open="formModalOpen"
      :category="selectedItem"
      :is-submitting="submitting"
      :errors="formErrors"
      @close="formModalOpen = false"
      @submit="handleFormSubmit"
    />

    <BaseConfirmDialog
      :open="deleteDialogOpen"
      title="Hapus Kategori Radiologi"
      :message="deleteMessage"
      confirm-text="Ya, Hapus"
      :loading="submitting"
      @close="closeDeleteDialog"
      @confirm="handleDeleteConfirm"
    />
  </div>
</template>
