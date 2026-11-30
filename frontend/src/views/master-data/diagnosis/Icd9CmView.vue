<script setup>
import { onMounted } from 'vue';
import { Plus } from 'lucide-vue-next';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseConfirmDialog from '@/components/ui/BaseConfirmDialog.vue';
import BaseListState from '@/components/ui/BaseListState.vue';
import BasePageHeader from '@/components/ui/BasePageHeader.vue';
import BasePagination from '@/components/ui/BasePagination.vue';
import Icd9CmFilters from '@/components/master-data/icd9-cms/Icd9CmFilters.vue';
import Icd9CmFormModal from '@/components/master-data/icd9-cms/Icd9CmFormModal.vue';
import Icd9CmTable from '@/components/master-data/icd9-cms/Icd9CmTable.vue';
import { useMasterDataModalCrud } from '@/composables/master-data/shared/useMasterDataModalCrud';
import { useIcd9Cms } from '@/composables/master-data/diagnosis/useIcd9Cms';

const {
  items,
  pagination,
  filters,
  sort,
  loading,
  submitting,
  error,
  fetchIcd9Cms,
  createIcd9Cm,
  updateIcd9Cm,
  deleteIcd9Cm,
  setPage,
  setSort,
} = useIcd9Cms();

const fetchCurrentPage = () => fetchIcd9Cms(pagination.current_page);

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
  closeFormModal,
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
  fetchList: fetchCurrentPage,
  createItem: createIcd9Cm,
  updateItem: updateIcd9Cm,
  deleteItem: deleteIcd9Cm,
  formatDeleteName: (item) => `${item?.code || ''} - ${item?.name || ''}`,
  messages: {
    createSuccess: 'Data ICD-9 berhasil ditambahkan.',
    updateSuccess: 'Data ICD-9 berhasil diperbarui.',
    deleteSuccess: 'Data ICD-9 berhasil dihapus.',
    deleteError: 'Data ICD-9 gagal dihapus. Silakan coba lagi.',
    deleteSubject: 'data ICD-9',
  },
});

onMounted(() => {
  fetchIcd9Cms();
});
</script>

<template>
  <div class="flex flex-col gap-6">
    <BasePageHeader
      title="ICD-9"
      description="Kelola referensi kode prosedur medis dan tindakan ICD-9."
      :breadcrumbs="['Dashboard', 'Master Data', 'Data Diagnosa', 'ICD-9']"
    >
      <template #actions>
        <BaseButton @click="openAddModal">
          <template #icon><Plus class="size-4" aria-hidden="true" /></template>
          Tambah ICD-9
        </BaseButton>
      </template>
    </BasePageHeader>

    <Icd9CmFilters
      :filters="filters"
      :loading="loading"
      @filter="handleFilter"
      @refresh="fetchCurrentPage"
    />

    <BaseListState
      v-if="(error && !items.length) || (!loading && items.length === 0)"
      :error="error && !items.length ? error : ''"
      :filtered="hasActiveFilter"
      empty-title="Belum ada data ICD-9"
      add-text="Tambah ICD-9"
      @retry="fetchCurrentPage"
      @reset="handleResetFilters"
      @add="openAddModal"
    />

    <template v-else>
      <Icd9CmTable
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

    <Icd9CmFormModal
      :is-open="formModalOpen"
      :item="selectedItem"
      :code="selectedItem"
      :is-submitting="submitting"
      :errors="formErrors"
      @close="closeFormModal"
      @submit="handleFormSubmit"
    />

    <BaseConfirmDialog
      :open="deleteDialogOpen"
      title="Hapus ICD-9"
      :message="deleteMessage"
      confirm-text="Ya, Hapus"
      :loading="submitting"
      @close="closeDeleteDialog"
      @confirm="handleDeleteConfirm"
    />
  </div>
</template>
