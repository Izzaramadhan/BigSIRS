<script setup>
import { onMounted } from 'vue';
import { Plus } from 'lucide-vue-next';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseConfirmDialog from '@/components/ui/BaseConfirmDialog.vue';
import BaseListState from '@/components/ui/BaseListState.vue';
import BasePageHeader from '@/components/ui/BasePageHeader.vue';
import BasePagination from '@/components/ui/BasePagination.vue';
import FollowUpHandlingFilters from '@/components/master-data/follow-up-handlings/FollowUpHandlingFilters.vue';
import FollowUpHandlingFormModal from '@/components/master-data/follow-up-handlings/FollowUpHandlingFormModal.vue';
import FollowUpHandlingTable from '@/components/master-data/follow-up-handlings/FollowUpHandlingTable.vue';
import { useMasterDataModalCrud } from '@/composables/master-data/shared/useMasterDataModalCrud';
import { useFollowUpHandlings } from '@/composables/master-data/useFollowUpHandlings';

const {
  items,
  pagination,
  filters,
  loading,
  submitting,
  error,
  fetchHandlings,
  createHandling,
  updateHandling,
  deleteHandling,
  setPage,
} = useFollowUpHandlings();

const fetchCurrentPage = () => fetchHandlings(pagination.current_page);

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
  createItem: createHandling,
  updateItem: updateHandling,
  deleteItem: deleteHandling,
  messages: {
    createSuccess: 'Penanganan lanjutan berhasil ditambahkan.',
    updateSuccess: 'Penanganan lanjutan berhasil diperbarui.',
    deleteSuccess: 'Penanganan lanjutan berhasil dihapus.',
    deleteError: 'Penanganan lanjutan gagal dihapus. Silakan coba lagi.',
    deleteSubject: 'penanganan lanjutan',
  },
});

onMounted(() => {
  fetchHandlings();
});
</script>

<template>
  <div class="flex flex-col gap-6">
    <BasePageHeader
      title="Penanganan Lanjutan"
      description="Kelola data referensi penanganan lanjutan pasien."
      :breadcrumbs="['Dashboard', 'Master Data', 'Penanganan Lanjutan']"
    >
      <template #actions>
        <BaseButton @click="openAddModal">
          <template #icon><Plus class="size-4" aria-hidden="true" /></template>
          Tambah Penanganan Lanjutan
        </BaseButton>
      </template>
    </BasePageHeader>

    <FollowUpHandlingFilters
      :filters="filters"
      :loading="loading"
      @filter="handleFilter"
      @refresh="fetchCurrentPage"
    />

    <BaseListState
      v-if="(error && !items.length) || (!loading && items.length === 0)"
      :error="error && !items.length ? error : ''"
      :filtered="hasActiveFilter"
      empty-title="Belum ada data penanganan lanjutan"
      add-text="Tambah Penanganan Lanjutan"
      @retry="fetchCurrentPage"
      @reset="handleResetFilters"
      @add="openAddModal"
    />

    <template v-else>
      <FollowUpHandlingTable
        :items="items"
        :pagination="pagination"
        :loading="loading"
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

    <FollowUpHandlingFormModal
      :is-open="formModalOpen"
      :item="selectedItem"
      :is-submitting="submitting"
      :errors="formErrors"
      @close="closeFormModal"
      @submit="handleFormSubmit"
    />

    <BaseConfirmDialog
      :open="deleteDialogOpen"
      title="Hapus Penanganan Lanjutan"
      :message="deleteMessage"
      confirm-text="Ya, Hapus"
      :loading="submitting"
      @close="closeDeleteDialog"
      @confirm="handleDeleteConfirm"
    />
  </div>
</template>
