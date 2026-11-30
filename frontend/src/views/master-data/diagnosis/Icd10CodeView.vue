<script setup>
import { onMounted } from 'vue';
import { Plus } from 'lucide-vue-next';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseConfirmDialog from '@/components/ui/BaseConfirmDialog.vue';
import BaseListState from '@/components/ui/BaseListState.vue';
import BasePageHeader from '@/components/ui/BasePageHeader.vue';
import BasePagination from '@/components/ui/BasePagination.vue';
import Icd10CodeFilters from '@/components/master-data/icd10-codes/Icd10CodeFilters.vue';
import Icd10CodeFormModal from '@/components/master-data/icd10-codes/Icd10CodeFormModal.vue';
import Icd10CodeTable from '@/components/master-data/icd10-codes/Icd10CodeTable.vue';
import { useMasterDataModalCrud } from '@/composables/master-data/shared/useMasterDataModalCrud';
import { useIcd10Codes } from '@/composables/master-data/diagnosis/useIcd10Codes';

const {
  items,
  pagination,
  filters,
  sort,
  loading,
  submitting,
  error,
  fetchIcd10Codes,
  createIcd10Code,
  updateIcd10Code,
  deleteIcd10Code,
  setPage,
  setSort,
} = useIcd10Codes();

const fetchCurrentPage = () => fetchIcd10Codes(pagination.current_page);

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
  createItem: createIcd10Code,
  updateItem: updateIcd10Code,
  deleteItem: deleteIcd10Code,
  formatDeleteName: (item) => `${item?.code || ''} - ${item?.name || ''}`,
  messages: {
    createSuccess: 'Data ICD-10 berhasil ditambahkan.',
    updateSuccess: 'Data ICD-10 berhasil diperbarui.',
    deleteSuccess: 'Data ICD-10 berhasil dihapus.',
    deleteError: 'Data ICD-10 gagal dihapus. Silakan coba lagi.',
    deleteSubject: 'data ICD-10',
  },
});

onMounted(() => {
  fetchIcd10Codes();
});
</script>

<template>
  <div class="flex flex-col gap-6">
    <BasePageHeader
      title="ICD-10"
      description="Kelola data klasifikasi penyakit dan diagnosis ICD-10."
      :breadcrumbs="['Dashboard', 'Master Data', 'Data Diagnosa', 'ICD-10']"
    >
      <template #actions>
        <BaseButton @click="openAddModal">
          <template #icon><Plus class="size-4" aria-hidden="true" /></template>
          Tambah ICD-10
        </BaseButton>
      </template>
    </BasePageHeader>

    <Icd10CodeFilters
      :filters="filters"
      :loading="loading"
      @filter="handleFilter"
      @refresh="fetchCurrentPage"
    />

    <BaseListState
      v-if="(error && !items.length) || (!loading && items.length === 0)"
      :error="error && !items.length ? error : ''"
      :filtered="hasActiveFilter"
      empty-title="Belum ada data ICD-10"
      add-text="Tambah ICD-10"
      @retry="fetchCurrentPage"
      @reset="handleResetFilters"
      @add="openAddModal"
    />

    <template v-else>
      <Icd10CodeTable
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

    <Icd10CodeFormModal
      :is-open="formModalOpen"
      :code="selectedItem"
      :is-submitting="submitting"
      :errors="formErrors"
      @close="closeFormModal"
      @submit="handleFormSubmit"
    />

    <BaseConfirmDialog
      :open="deleteDialogOpen"
      title="Hapus ICD-10"
      :message="deleteMessage"
      confirm-text="Ya, Hapus"
      :loading="submitting"
      @close="closeDeleteDialog"
      @confirm="handleDeleteConfirm"
    />
  </div>
</template>
