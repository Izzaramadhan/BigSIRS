<script setup>
import { onMounted } from 'vue';
import { Plus } from 'lucide-vue-next';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseConfirmDialog from '@/components/ui/BaseConfirmDialog.vue';
import BaseListState from '@/components/ui/BaseListState.vue';
import BasePageHeader from '@/components/ui/BasePageHeader.vue';
import BasePagination from '@/components/ui/BasePagination.vue';
import MedicationSignaFilters from '@/components/master-data/logistics/MedicationSignaFilters.vue';
import MedicationSignaFormModal from '@/components/master-data/logistics/MedicationSignaFormModal.vue';
import MedicationSignaTable from '@/components/master-data/logistics/MedicationSignaTable.vue';
import { useMasterDataModalCrud } from '@/composables/master-data/shared/useMasterDataModalCrud';
import { useMedicationSignas } from '@/composables/master-data/logistics/useMedicationSignas';

const {
  items,
  pagination,
  filters,
  sort,
  loading,
  submitting,
  error,
  fetchMedicationSignas,
  createMedicationSigna,
  updateMedicationSigna,
  deleteMedicationSigna,
  setPage,
  setSort,
} = useMedicationSignas();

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
  fetchList: fetchMedicationSignas,
  createItem: createMedicationSigna,
  updateItem: updateMedicationSigna,
  deleteItem: deleteMedicationSigna,
  messages: {
    createSuccess: 'Signa obat berhasil ditambahkan.',
    updateSuccess: 'Signa obat berhasil diperbarui.',
    deleteSuccess: 'Signa obat berhasil dihapus.',
    deleteError: 'Signa obat gagal dihapus. Silakan coba lagi.',
    deleteSubject: 'signa obat',
  },
});

onMounted(() => {
  fetchMedicationSignas();
});
</script>

<template>
  <div class="flex flex-col gap-6">
    <BasePageHeader
      title="Signa Obat"
      description="Kelola master data signa obat."
      :breadcrumbs="['Dashboard', 'Master Data', 'Logistik', 'Signa Obat']"
    >
      <template #actions>
        <BaseButton @click="openAddModal">
          <template #icon><Plus class="size-4" aria-hidden="true" /></template>
          Tambah Signa Obat
        </BaseButton>
      </template>
    </BasePageHeader>

    <MedicationSignaFilters
      :filters="filters"
      :loading="loading"
      @filter="handleFilter"
      @refresh="fetchMedicationSignas"
    />

    <BaseListState
      v-if="(error && !items.length) || (!loading && items.length === 0)"
      :error="error && !items.length ? error : ''"
      :filtered="hasActiveFilter"
      empty-title="Belum ada data signa obat"
      add-text="Tambah Signa Obat"
      @retry="fetchMedicationSignas"
      @reset="handleResetFilters"
      @add="openAddModal"
    />

    <template v-else>
      <MedicationSignaTable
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

    <MedicationSignaFormModal
      :is-open="formModalOpen"
      :signa="selectedItem"
      :is-submitting="submitting"
      :errors="formErrors"
      @close="formModalOpen = false"
      @submit="handleFormSubmit"
    />

    <BaseConfirmDialog
      :open="deleteDialogOpen"
      title="Hapus Signa Obat"
      :message="deleteMessage"
      confirm-text="Ya, Hapus"
      :loading="submitting"
      @close="closeDeleteDialog"
      @confirm="handleDeleteConfirm"
    />
  </div>
</template>
