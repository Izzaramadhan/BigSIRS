<script setup>
import { onMounted } from 'vue'
import { Plus } from 'lucide-vue-next'
import RegencyFormModal from '@/components/master-data/regencies/RegencyFormModal.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseConfirmDialog from '@/components/ui/BaseConfirmDialog.vue'
import BaseDataTable from '@/components/ui/BaseDataTable.vue'
import BaseListState from '@/components/ui/BaseListState.vue'
import BasePageHeader from '@/components/ui/BasePageHeader.vue'
import BasePagination from '@/components/ui/BasePagination.vue'
import BaseRowActions from '@/components/ui/BaseRowActions.vue'
import BaseSearchToolbar from '@/components/ui/BaseSearchToolbar.vue'
import { useLocationViewCrud } from '@/composables/master-data/shared/useLocationViewCrud'
import { useRegencies } from '@/composables/master-data/basic-data/useRegencies'

const {
  regencies,
  meta,
  loading,
  error,
  fetchRegencies,
  deleteRegency,
} = useRegencies()

const columns = [
  { key: 'no', label: 'No', align: 'center', class: 'w-16' },
  { key: 'code', label: 'Kode', class: 'w-28' },
  { key: 'name', label: 'Kabupaten/Kota', class: 'min-w-48' },
  { key: 'province_name', label: 'Provinsi', class: 'min-w-40' },
  { key: 'actions', label: 'Aksi', align: 'center', class: 'w-28' },
]

const {
  searchQuery,
  pageInfo,
  isFormModalOpen,
  selectedItem,
  isDeleteModalOpen,
  deleteMessage,
  loadData,
  handleRefresh,
  handleResetFilters,
  handlePageChange,
  openAddModal,
  openEditModal,
  onFormSuccess,
  confirmDelete,
  closeDeleteDialog,
  handleDelete,
  getRowNumber,
} = useLocationViewCrud({
  items: regencies,
  meta,
  loading,
  fetchList: fetchRegencies,
  deleteItem: deleteRegency,
  messages: {
    createSuccess: 'Data kabupaten berhasil ditambahkan.',
    updateSuccess: 'Data kabupaten berhasil diperbarui.',
    deleteSuccess: 'Data kabupaten berhasil dihapus.',
    deleteError: 'Data kabupaten gagal dihapus.',
    deleteSubject: 'kabupaten/kota',
  },
})

onMounted(() => {
  loadData()
})
</script>

<template>
  <div class="flex flex-col gap-6">
    <BasePageHeader
      :breadcrumbs="['Dashboard', 'Data Dasar', 'Kabupaten/Kota']"
      title="Kabupaten/Kota"
      description="Kelola data dasar kabupaten atau kota."
    >
      <template #actions>
        <BaseButton @click="openAddModal">
          <template #icon><Plus class="size-4" aria-hidden="true" /></template>
          Tambah Kabupaten
        </BaseButton>
      </template>
    </BasePageHeader>

    <BaseSearchToolbar
      v-model="searchQuery"
      label="Cari kode atau nama kabupaten"
      placeholder="Cari kode atau nama kabupaten..."
      :loading="loading"
      @refresh="handleRefresh"
    />

    <BaseListState
      v-if="(error && !regencies.length) || (!loading && regencies.length === 0)"
      :error="error && !regencies.length ? error : ''"
      error-title="Gagal memuat data kabupaten"
      :filtered="Boolean(searchQuery)"
      empty-search-title="Kabupaten/Kota tidak ditemukan"
      :empty-search-description="`Tidak ada kabupaten/kota yang cocok dengan pencarian “${searchQuery}”.`"
      empty-title="Belum ada data kabupaten/kota"
      add-text="Tambah Kabupaten"
      @retry="loadData"
      @reset="handleResetFilters"
      @add="openAddModal"
    />

    <template v-else>
      <BaseDataTable
        :columns="columns"
        :rows="regencies"
        :loading="loading"
        caption="Daftar kabupaten atau kota"
      >
        <template #cell-no="{ index }">
          <span class="text-fg-muted">{{ getRowNumber(index) }}</span>
        </template>
        <template #cell-code="{ value }">
          <span class="text-fg">{{ value || '-' }}</span>
        </template>
        <template #cell-name="{ value }">
          <span class="font-medium text-fg">{{ value }}</span>
        </template>
        <template #cell-province_name="{ value }">
          <span class="text-fg-muted">{{ value || '-' }}</span>
        </template>
        <template #cell-actions="{ row }">
          <BaseRowActions
            :item-label="row.name"
            @edit="openEditModal(row)"
            @delete="confirmDelete(row)"
          />
        </template>
      </BaseDataTable>

      <BasePagination
        v-if="meta"
        :page="pageInfo.page"
        :last-page="pageInfo.lastPage"
        :total="pageInfo.total"
        :from="pageInfo.from"
        :to="pageInfo.to"
        :disabled="loading"
        @change="handlePageChange"
      />
    </template>

    <RegencyFormModal
      :is-open="isFormModalOpen"
      :regency="selectedItem"
      @close="isFormModalOpen = false"
      @success="onFormSuccess"
    />

    <BaseConfirmDialog
      :open="isDeleteModalOpen"
      title="Hapus Kabupaten/Kota?"
      :message="deleteMessage"
      confirm-text="Ya, Hapus"
      :loading="loading"
      @close="closeDeleteDialog"
      @confirm="handleDelete"
    />
  </div>
</template>
