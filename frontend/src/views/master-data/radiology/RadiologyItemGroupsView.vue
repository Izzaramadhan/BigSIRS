<script setup>
import { onMounted } from 'vue';
import { Plus } from 'lucide-vue-next';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseConfirmDialog from '@/components/ui/BaseConfirmDialog.vue';
import BaseListState from '@/components/ui/BaseListState.vue';
import BasePageHeader from '@/components/ui/BasePageHeader.vue';
import BasePagination from '@/components/ui/BasePagination.vue';
import RadiologyItemGroupFilters from '@/components/master-data/radiology/RadiologyItemGroupFilters.vue';
import RadiologyItemGroupModal from '@/components/master-data/radiology/RadiologyItemGroupModal.vue';
import RadiologyItemGroupTable from '@/components/master-data/radiology/RadiologyItemGroupTable.vue';
import { useRadiologyCrudView } from '@/composables/master-data/radiology/useRadiologyCrudView';
import { useRadiologyItemGroups } from '@/composables/master-data/radiology/useRadiologyItemGroups';

const {
  items,
  pagination,
  filters,
  sort,
  loading,
  submitting,
  error,
  fetchGroups,
  createGroup,
  updateGroup,
  deleteGroup,
  setPage,
  setSort,
} = useRadiologyItemGroups();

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
  fetchList: fetchGroups,
  createItem: createGroup,
  updateItem: updateGroup,
  deleteItem: deleteGroup,
  messages: {
    createSuccess: 'Kelompok item radiologi berhasil ditambahkan.',
    updateSuccess: 'Kelompok item radiologi berhasil diperbarui.',
    deleteSuccess: 'Kelompok item radiologi berhasil dihapus.',
    deleteError: 'Kelompok item radiologi gagal dihapus. Silakan coba lagi.',
    deleteSubject: 'kelompok item radiologi',
  },
});

onMounted(() => {
  fetchGroups();
});
</script>

<template>
  <div class="flex flex-col gap-6">
    <BasePageHeader
      title="Kelompok Item Rad"
      description="Kelola master data kelompok item radiologi."
      :breadcrumbs="['Dashboard', 'Master Data', 'Data Radiologi', 'Kelompok Item Rad']"
    >
      <template #actions>
        <BaseButton @click="openAddModal">
          <template #icon><Plus class="size-4" aria-hidden="true" /></template>
          Tambah Kelompok Item Rad
        </BaseButton>
      </template>
    </BasePageHeader>

    <RadiologyItemGroupFilters
      :filters="filters"
      :loading="loading"
      @filter="handleFilter"
      @refresh="fetchGroups"
    />

    <BaseListState
      v-if="(error && !items.length) || (!loading && items.length === 0)"
      :error="error && !items.length ? error : ''"
      :filtered="hasActiveFilter"
      empty-title="Belum ada data kelompok item radiologi"
      add-text="Tambah Kelompok Item Rad"
      @retry="fetchGroups"
      @reset="handleResetFilters"
      @add="openAddModal"
    />

    <template v-else>
      <RadiologyItemGroupTable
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

    <RadiologyItemGroupModal
      :is-open="formModalOpen"
      :group="selectedItem"
      :is-submitting="submitting"
      :errors="formErrors"
      @close="formModalOpen = false"
      @submit="handleFormSubmit"
    />

    <BaseConfirmDialog
      :open="deleteDialogOpen"
      title="Hapus Kelompok Item Radiologi"
      :message="deleteMessage"
      confirm-text="Ya, Hapus"
      :loading="submitting"
      @close="closeDeleteDialog"
      @confirm="handleDeleteConfirm"
    />
  </div>
</template>
