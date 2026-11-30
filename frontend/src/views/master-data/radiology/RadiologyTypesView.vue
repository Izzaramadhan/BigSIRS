<script setup>
import { onMounted } from 'vue';
import { Plus } from 'lucide-vue-next';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseConfirmDialog from '@/components/ui/BaseConfirmDialog.vue';
import BaseListState from '@/components/ui/BaseListState.vue';
import BasePageHeader from '@/components/ui/BasePageHeader.vue';
import BasePagination from '@/components/ui/BasePagination.vue';
import RadiologyTypeFilters from '@/components/master-data/radiology/RadiologyTypeFilters.vue';
import RadiologyTypeModal from '@/components/master-data/radiology/RadiologyTypeModal.vue';
import RadiologyTypeTable from '@/components/master-data/radiology/RadiologyTypeTable.vue';
import { useRadiologyCrudView } from '@/composables/master-data/radiology/useRadiologyCrudView';
import { useRadiologyTypes } from '@/composables/master-data/radiology/useRadiologyTypes';

const {
  items,
  pagination,
  filters,
  sort,
  loading,
  submitting,
  error,
  fetchTypes,
  createType,
  updateType,
  deleteType,
  setPage,
  setSort,
} = useRadiologyTypes();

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
  fetchList: fetchTypes,
  createItem: createType,
  updateItem: updateType,
  deleteItem: deleteType,
  messages: {
    createSuccess: 'Item radiologi berhasil ditambahkan.',
    updateSuccess: 'Item radiologi berhasil diperbarui.',
    deleteSuccess: 'Item radiologi berhasil dihapus.',
    deleteError: 'Item radiologi gagal dihapus. Silakan coba lagi.',
    deleteSubject: 'item radiologi',
  },
});

onMounted(() => {
  fetchTypes();
});
</script>

<template>
  <div class="flex flex-col gap-6">
    <BasePageHeader
      title="Tipe Rad"
      description="Kelola master data tipe radiologi."
      :breadcrumbs="['Dashboard', 'Master Data', 'Data Radiologi', 'Tipe Rad']"
    >
      <template #actions>
        <BaseButton @click="openAddModal">
          <template #icon><Plus class="size-4" aria-hidden="true" /></template>
          Tambah Item Rad
        </BaseButton>
      </template>
    </BasePageHeader>

    <RadiologyTypeFilters
      :filters="filters"
      :loading="loading"
      @filter="handleFilter"
      @refresh="fetchTypes"
    />

    <BaseListState
      v-if="(error && !items.length) || (!loading && items.length === 0)"
      :error="error && !items.length ? error : ''"
      :filtered="hasActiveFilter"
      empty-title="Belum ada data tipe radiologi"
      add-text="Tambah Item Rad"
      @retry="fetchTypes"
      @reset="handleResetFilters"
      @add="openAddModal"
    />

    <template v-else>
      <RadiologyTypeTable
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

    <RadiologyTypeModal
      :is-open="formModalOpen"
      :type="selectedItem"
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
