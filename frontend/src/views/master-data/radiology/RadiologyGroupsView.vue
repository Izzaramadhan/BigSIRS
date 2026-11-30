<script setup>
import { onMounted } from 'vue';
import { Plus } from 'lucide-vue-next';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseConfirmDialog from '@/components/ui/BaseConfirmDialog.vue';
import BaseListState from '@/components/ui/BaseListState.vue';
import BasePageHeader from '@/components/ui/BasePageHeader.vue';
import BasePagination from '@/components/ui/BasePagination.vue';
import RadiologyGroupFilters from '@/components/master-data/radiology/RadiologyGroupFilters.vue';
import RadiologyGroupModal from '@/components/master-data/radiology/RadiologyGroupModal.vue';
import RadiologyGroupTable from '@/components/master-data/radiology/RadiologyGroupTable.vue';
import { useRadiologyCrudView } from '@/composables/master-data/radiology/useRadiologyCrudView';
import { useRadiologyGroups } from '@/composables/master-data/radiology/useRadiologyGroups';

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
} = useRadiologyGroups();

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
    createSuccess: 'Grup radiologi berhasil ditambahkan.',
    updateSuccess: 'Grup radiologi berhasil diperbarui.',
    deleteSuccess: 'Grup radiologi berhasil dihapus.',
    deleteError: 'Grup radiologi gagal dihapus. Silakan coba lagi.',
    deleteSubject: 'grup radiologi',
  },
});

onMounted(() => {
  fetchItems();
});
</script>

<template>
  <div class="flex flex-col gap-6">
    <BasePageHeader
      title="Grup Rad"
      description="Kelola master data grup radiologi."
      :breadcrumbs="['Dashboard', 'Master Data', 'Data Radiologi', 'Grup Rad']"
    >
      <template #actions>
        <BaseButton @click="openAddModal">
          <template #icon><Plus class="size-4" aria-hidden="true" /></template>
          Tambah Grup Rad
        </BaseButton>
      </template>
    </BasePageHeader>

    <RadiologyGroupFilters
      :filters="filters"
      :loading="loading"
      @filter="handleFilter"
      @refresh="fetchItems"
    />

    <BaseListState
      v-if="(error && !items.length) || (!loading && items.length === 0)"
      :error="error && !items.length ? error : ''"
      :filtered="hasActiveFilter"
      empty-title="Belum ada data grup radiologi"
      add-text="Tambah Grup Rad"
      @retry="fetchItems"
      @reset="handleResetFilters"
      @add="openAddModal"
    />

    <template v-else>
      <RadiologyGroupTable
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

    <RadiologyGroupModal
      :is-open="formModalOpen"
      :group="selectedItem"
      :is-submitting="submitting"
      :errors="formErrors"
      @close="formModalOpen = false"
      @submit="handleFormSubmit"
    />

    <BaseConfirmDialog
      :open="deleteDialogOpen"
      title="Hapus Grup Radiologi"
      :message="deleteMessage"
      confirm-text="Ya, Hapus"
      :loading="submitting"
      @close="closeDeleteDialog"
      @confirm="handleDeleteConfirm"
    />
  </div>
</template>
