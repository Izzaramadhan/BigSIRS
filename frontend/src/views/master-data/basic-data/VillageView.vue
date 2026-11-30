<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { Plus } from 'lucide-vue-next'
import VillageFormModal from '@/components/master-data/villages/VillageFormModal.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseConfirmDialog from '@/components/ui/BaseConfirmDialog.vue'
import BaseDataTable from '@/components/ui/BaseDataTable.vue'
import BaseListState from '@/components/ui/BaseListState.vue'
import BasePageHeader from '@/components/ui/BasePageHeader.vue'
import BasePagination from '@/components/ui/BasePagination.vue'
import BaseRowActions from '@/components/ui/BaseRowActions.vue'
import BaseSearchToolbar from '@/components/ui/BaseSearchToolbar.vue'
import { useDebouncedRef } from '@/composables/core/useDebouncedRef'
import { useToast } from '@/composables/core/useToast'
import { useVillages } from '@/composables/master-data/basic-data/useVillages'

const { villages, meta, loading, error, fetchVillages, deleteVillage } = useVillages()
const toast = useToast()

const searchQuery = ref('')
const perPage = ref(10)
const currentPage = ref(1)
const debouncedSearch = useDebouncedRef(searchQuery, 300)

const columns = [
  { key: 'no', label: 'No', align: 'center', class: 'w-16' },
  { key: 'code', label: 'Kode', class: 'w-28' },
  { key: 'name', label: 'Kelurahan', class: 'min-w-48' },
  { key: 'district_name', label: 'Kecamatan', class: 'min-w-40' },
  { key: 'regency_name', label: 'Kabupaten/Kota', class: 'min-w-40' },
  { key: 'actions', label: 'Aksi', align: 'center', class: 'w-28' },
]

const total = computed(() => Number(meta.value?.total ?? 0))
const lastPage = computed(() => Number(meta.value?.last_page || 1))
const from = computed(() =>
  total.value === 0 ? 0 : Number(meta.value?.from ?? ((currentPage.value - 1) * perPage.value + 1)),
)
const to = computed(() =>
  total.value === 0 ? 0 : Number(meta.value?.to ?? Math.min(currentPage.value * perPage.value, total.value)),
)

const isFormModalOpen = ref(false)
const selectedVillage = ref(null)
const isDeleteModalOpen = ref(false)
const villageToDelete = ref(null)

const deleteMessage = computed(() =>
  villageToDelete.value
    ? `Apakah Anda yakin ingin menghapus kelurahan “${villageToDelete.value.name}”?`
    : '',
)

const loadData = async () => {
  try {
    await fetchVillages({
      page: currentPage.value,
      per_page: perPage.value,
      search: searchQuery.value,
    })
  } catch (err) {
    console.error('Failed to load villages:', err)
  }
}

const handleSearch = () => {
  currentPage.value = 1
  loadData()
}

const handleRefresh = () => {
  loadData()
}

const handlePageChange = (page) => {
  if (page < 1 || page > lastPage.value) return
  currentPage.value = page
  loadData()
}

const openAddModal = () => {
  selectedVillage.value = null
  isFormModalOpen.value = true
}

const openEditModal = (village) => {
  selectedVillage.value = { ...village }
  isFormModalOpen.value = true
}

const onFormSuccess = () => {
  const isEditing = Boolean(selectedVillage.value)
  isFormModalOpen.value = false
  loadData()
  toast.success(
    isEditing ? 'Data kelurahan berhasil diperbarui.' : 'Data kelurahan berhasil ditambahkan.',
  )
}

const confirmDelete = (village) => {
  villageToDelete.value = village
  isDeleteModalOpen.value = true
}

const closeDeleteDialog = () => {
  if (loading.value) return
  isDeleteModalOpen.value = false
  villageToDelete.value = null
}

const handleDelete = async () => {
  if (loading.value || !villageToDelete.value) return

  try {
    await deleteVillage(villageToDelete.value.id)
    isDeleteModalOpen.value = false
    villageToDelete.value = null
    loadData()
    toast.success('Data kelurahan berhasil dihapus.')
  } catch (err) {
    toast.error(err.response?.data?.message || 'Data kelurahan gagal dihapus.', 'Gagal Menghapus')
    isDeleteModalOpen.value = false
    villageToDelete.value = null
  }
}

watch(debouncedSearch, handleSearch)
onMounted(loadData)

const getRowNumber = (index) => (currentPage.value - 1) * perPage.value + index + 1
</script>

<template>
  <div class="flex flex-col gap-6">
    <BasePageHeader
      :breadcrumbs="['Dashboard', 'Data Dasar', 'Kelurahan']"
      title="Kelurahan"
      description="Kelola data dasar kelurahan berdasarkan kecamatan."
    >
      <template #actions>
        <BaseButton @click="openAddModal">
          <template #icon><Plus class="size-4" aria-hidden="true" /></template>
          Tambah Kelurahan
        </BaseButton>
      </template>
    </BasePageHeader>

    <BaseSearchToolbar
      v-model="searchQuery"
      label="Cari kode atau nama kelurahan"
      placeholder="Cari kode atau nama kelurahan..."
      :loading="loading"
      @refresh="handleRefresh"
    />

    <BaseDataTable
      :columns="columns"
      :rows="error ? [] : villages"
      :loading="loading"
      caption="Daftar kelurahan"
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
      <template #cell-district_name="{ value }">
        <span class="text-fg-muted">{{ value }}</span>
      </template>
      <template #cell-regency_name="{ value }">
        <span class="text-fg-muted">{{ value }}</span>
      </template>
      <template #cell-actions="{ row }">
        <BaseRowActions
          :item-label="row.name"
          @edit="openEditModal(row)"
          @delete="confirmDelete(row)"
        />
      </template>

      <template #empty>
        <BaseListState
          :framed="false"
          :error="error || ''"
          error-title="Gagal memuat data kelurahan"
          :filtered="Boolean(searchQuery)"
          empty-search-title="Kelurahan tidak ditemukan"
          :empty-search-description="`Tidak ada kelurahan yang cocok dengan pencarian “${searchQuery}”.`"
          empty-title="Belum ada data kelurahan"
          empty-description="Tambahkan data kelurahan pertama untuk mulai mengelola data wilayah."
          retry-text="Muat Ulang"
          add-text="Tambah Kelurahan"
          @retry="loadData"
          @reset="searchQuery = ''"
          @add="openAddModal"
        />
      </template>
    </BaseDataTable>

    <BasePagination
      v-if="meta && !error"
      :page="currentPage"
      :last-page="lastPage"
      :total="total"
      :from="from"
      :to="to"
      :disabled="loading"
      @change="handlePageChange"
    />

    <VillageFormModal
      :is-open="isFormModalOpen"
      :village="selectedVillage"
      @close="isFormModalOpen = false"
      @success="onFormSuccess"
    />

    <BaseConfirmDialog
      :open="isDeleteModalOpen"
      title="Hapus Kelurahan?"
      :message="deleteMessage"
      confirm-text="Ya, Hapus"
      :loading="loading"
      @close="closeDeleteDialog"
      @confirm="handleDelete"
    />
  </div>
</template>
