<script setup>
import { onMounted } from 'vue';
import { Plus } from 'lucide-vue-next';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseConfirmDialog from '@/components/ui/BaseConfirmDialog.vue';
import BaseListState from '@/components/ui/BaseListState.vue';
import BasePageHeader from '@/components/ui/BasePageHeader.vue';
import BasePagination from '@/components/ui/BasePagination.vue';
import RadiologyItemFilters from '@/components/master-data/radiology/RadiologyItemFilters.vue';
import RadiologyItemModal from '@/components/master-data/radiology/RadiologyItemModal.vue';
import RadiologyItemTable from '@/components/master-data/radiology/RadiologyItemTable.vue';
import { useRadiologyCrudView } from '@/composables/master-data/radiology/useRadiologyCrudView';
import { useRadiologyItems } from '@/composables/master-data/radiology/useRadiologyItems';

const {
  items,
  pagination,
  filters,
  sort,
  loading,
  submitting,
  error,
  fetchItems,
  createItem,
  updateItem,
  deleteItem,
  setPage,
  setSort,
} = useRadiologyItems();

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
  fetchList: fetchItems,
  createItem,
  updateItem,
  deleteItem,
  messages: {
    createSuccess: 'Item radiologi berhasil ditambahkan.',
    updateSuccess: 'Item radiologi berhasil diperbarui.',
    deleteSuccess: 'Item radiologi berhasil dihapus.',
    deleteError: 'Item radiologi gagal dihapus. Silakan coba lagi.',
    deleteSubject: 'item radiologi',
  },
});

onMounted(() => {
  fetchItems();
});
</script>

<template>
  <div class="flex flex-col gap-6">
    <BasePageHeader
      title="Item Rad"
      description="Kelola master data item radiologi."
      :breadcrumbs="['Dashboard', 'Master Data', 'Data Radiologi', 'Item Rad']"
    >
      <template #actions>
        <BaseButton @click="openAddModal">
          <template #icon><Plus class="size-4" aria-hidden="true" /></template>
          Tambah Item Rad
        </BaseButton>
      </template>
    </BasePageHeader>

    <RadiologyItemFilters
      :filters="filters"
      :loading="loading"
      @filter="handleFilter"
      @refresh="fetchItems"
    />

    <BaseListState
      v-if="(error && !items.length) || (!loading && items.length === 0)"
      :error="error && !items.length ? error : ''"
      :filtered="hasActiveFilter"
      empty-title="Belum ada data item radiologi"
      add-text="Tambah Item Rad"
      @retry="fetchItems"
      @reset="handleResetFilters"
      @add="openAddModal"
    />

    <template v-else>
      <RadiologyItemTable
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

    <RadiologyItemModal
      :is-open="formModalOpen"
      :item="selectedItem"
      :is-submitting="submitting"
      :errors="formErrors"
      @close="formModalOpen = false"
      @submit="handleFormSubmit"
    />

    <BaseConfirmDialog
      :open="deleteDialogOpen"
      title="Hapus Item Radiologi"
      :message="deleteMessage"
      confirm-text="Ya, Hapus"
      :loading="submitting"
      @close="closeDeleteDialog"
      @confirm="handleDeleteConfirm"
    />
  </div>
</template>
