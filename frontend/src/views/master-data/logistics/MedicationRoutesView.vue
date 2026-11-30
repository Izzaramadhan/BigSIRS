<script setup>
import { onMounted } from 'vue';
import { Plus } from 'lucide-vue-next';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseConfirmDialog from '@/components/ui/BaseConfirmDialog.vue';
import BaseListState from '@/components/ui/BaseListState.vue';
import BasePageHeader from '@/components/ui/BasePageHeader.vue';
import BasePagination from '@/components/ui/BasePagination.vue';
import MedicationRouteFilters from '@/components/master-data/logistics/MedicationRouteFilters.vue';
import MedicationRouteFormModal from '@/components/master-data/logistics/MedicationRouteFormModal.vue';
import MedicationRouteTable from '@/components/master-data/logistics/MedicationRouteTable.vue';
import { useMasterDataModalCrud } from '@/composables/master-data/shared/useMasterDataModalCrud';
import { useMedicineRoutes } from '@/composables/master-data/logistics/useMedicineRoutes';

const {
  items,
  pagination,
  filters,
  sort,
  loading,
  submitting,
  error,
  fetchMedicineRoutes,
  createMedicineRoute,
  updateMedicineRoute,
  deleteMedicineRoute,
  setPage,
  setSort,
} = useMedicineRoutes();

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
  fetchList: fetchMedicineRoutes,
  createItem: createMedicineRoute,
  updateItem: updateMedicineRoute,
  deleteItem: deleteMedicineRoute,
  messages: {
    createSuccess: 'Jalur masuk obat berhasil ditambahkan.',
    updateSuccess: 'Jalur masuk obat berhasil diperbarui.',
    deleteSuccess: 'Jalur masuk obat berhasil dihapus.',
    deleteError: 'Jalur masuk obat gagal dihapus. Silakan coba lagi.',
    deleteSubject: 'jalur masuk obat',
  },
});

onMounted(() => {
  fetchMedicineRoutes();
});
</script>

<template>
  <div class="flex flex-col gap-6">
    <BasePageHeader
      title="Jalur Masuk Obat"
      description="Kelola master data jalur masuk obat."
      :breadcrumbs="['Dashboard', 'Master Data', 'Logistik', 'Jalur Masuk Obat']"
    >
      <template #actions>
        <BaseButton @click="openAddModal">
          <template #icon><Plus class="size-4" aria-hidden="true" /></template>
          Tambah Jalur Masuk Obat
        </BaseButton>
      </template>
    </BasePageHeader>

    <MedicationRouteFilters
      :filters="filters"
      :loading="loading"
      @filter="handleFilter"
      @refresh="fetchMedicineRoutes"
    />

    <BaseListState
      v-if="(error && !items.length) || (!loading && items.length === 0)"
      :error="error && !items.length ? error : ''"
      :filtered="hasActiveFilter"
      empty-title="Belum ada data jalur masuk obat"
      add-text="Tambah Jalur Masuk Obat"
      @retry="fetchMedicineRoutes"
      @reset="handleResetFilters"
      @add="openAddModal"
    />

    <template v-else>
      <MedicationRouteTable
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

    <MedicationRouteFormModal
      :is-open="formModalOpen"
      :route="selectedItem"
      :is-submitting="submitting"
      :errors="formErrors"
      @close="formModalOpen = false"
      @submit="handleFormSubmit"
    />

    <BaseConfirmDialog
      :open="deleteDialogOpen"
      title="Hapus Jalur Masuk Obat"
      :message="deleteMessage"
      confirm-text="Ya, Hapus"
      :loading="submitting"
      @close="closeDeleteDialog"
      @confirm="handleDeleteConfirm"
    />
  </div>
</template>
