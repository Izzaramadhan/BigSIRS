<script setup>
import { onMounted } from 'vue'
import { Plus } from 'lucide-vue-next'
import DistrictFormModal from '@/components/master-data/districts/DistrictFormModal.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseConfirmDialog from '@/components/ui/BaseConfirmDialog.vue'
import BaseDataTable from '@/components/ui/BaseDataTable.vue'
import BaseListState from '@/components/ui/BaseListState.vue'
import BasePageHeader from '@/components/ui/BasePageHeader.vue'
import BasePagination from '@/components/ui/BasePagination.vue'
import BaseRowActions from '@/components/ui/BaseRowActions.vue'
import BaseSearchToolbar from '@/components/ui/BaseSearchToolbar.vue'
import { useLocationViewCrud } from '@/composables/master-data/shared/useLocationViewCrud'
import { useDistricts } from '@/composables/master-data/basic-data/useDistricts'

const {
  districts,
  meta,
  loading,
  error,
  fetchDistricts,
  deleteDistrict,
} = useDistricts()

const columns = [
  { key: 'no', label: 'No', align: 'center', class: 'w-16' },
  { key: 'code', label: 'Kode', class: 'w-28' },
  { key: 'name', label: 'Kecamatan', class: 'min-w-48' },
  { key: 'regency_name', label: 'Kabupaten/Kota', class: 'min-w-40' },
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
  items: districts,
  meta,
  loading,
  fetchList: fetchDistricts,
  deleteItem: deleteDistrict,
  messages: {
    createSuccess: 'Data kecamatan berhasil ditambahkan.',
    updateSuccess: 'Data kecamatan berhasil diperbarui.',
    deleteSuccess: 'Data kecamatan berhasil dihapus.',
    deleteError: 'Data kecamatan gagal dihapus.',
    deleteSubject: 'kecamatan',
  },
})

onMounted(() => {
  loadData()
})
</script>

<template>
  <div class="flex flex-col gap-6">
    <BasePageHeader
      :breadcrumbs="['Dashboard', 'Data Dasar', 'Kecamatan']"
      title="Kecamatan"
      description="Kelola data dasar kecamatan berdasarkan kabupaten atau kota."
    >
      <template #actions>
        <BaseButton @click="openAddModal">
          <template #icon><Plus class="size-4" aria-hidden="true" /></template>
          Tambah Kecamatan
        </BaseButton>
      </template>
    </BasePageHeader>

    <BaseSearchToolbar
      v-model="searchQuery"
      label="Cari kode atau nama kecamatan"
      placeholder="Cari kode atau nama kecamatan..."
      :loading="loading"
      @refresh="handleRefresh"
    />

    <BaseListState
      v-if="(error && !districts.length) || (!loading && districts.length === 0)"
      :error="error && !districts.length ? error : ''"
      error-title="Gagal memuat data kecamatan"
      :filtered="Boolean(searchQuery)"
      empty-search-title="Kecamatan tidak ditemukan"
      :empty-search-description="`Tidak ada kecamatan yang cocok dengan pencarian “${searchQuery}”.`"
      empty-title="Belum ada data kecamatan"
      add-text="Tambah Kecamatan"
      @retry="loadData"
      @reset="handleResetFilters"
      @add="openAddModal"
    />

    <template v-else>
      <BaseDataTable
        :columns="columns"
        :rows="districts"
        :loading="loading"
        caption="Daftar kecamatan"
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
        <template #cell-regency_name="{ value }">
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

    <DistrictFormModal
      :is-open="isFormModalOpen"
      :district="selectedItem"
      @close="isFormModalOpen = false"
      @success="onFormSuccess"
    />

    <BaseConfirmDialog
      :open="isDeleteModalOpen"
      title="Hapus Kecamatan?"
      :message="deleteMessage"
      confirm-text="Ya, Hapus"
      :loading="loading"
      @close="closeDeleteDialog"
      @confirm="handleDelete"
    />
  </div>
</template>
