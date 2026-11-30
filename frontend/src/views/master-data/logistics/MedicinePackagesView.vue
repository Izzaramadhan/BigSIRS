<script setup>
import { computed, onMounted, ref } from 'vue'
import { CircleAlert, Plus } from 'lucide-vue-next'
import MedicinePackageFilters from '@/components/master-data/logistics/MedicinePackageFilters.vue'
import MedicinePackageFormModal from '@/components/master-data/logistics/MedicinePackageFormModal.vue'
import MedicinePackageTable from '@/components/master-data/logistics/MedicinePackageTable.vue'
import { getSafeLogisticsErrorMessage } from '@/components/master-data/logistics/logistics.helpers'
import { formatPackageSummary } from '@/components/master-data/logistics/medicine-package.helpers'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseConfirmDialog from '@/components/ui/BaseConfirmDialog.vue'
import BaseEmptyState from '@/components/ui/BaseEmptyState.vue'
import BaseListState from '@/components/ui/BaseListState.vue'
import BasePageHeader from '@/components/ui/BasePageHeader.vue'
import BasePagination from '@/components/ui/BasePagination.vue'
import { useToast } from '@/composables/core/useToast'
import { useMedicinePackages } from '@/composables/master-data/logistics/useMedicinePackages'

const {
  items,
  meta,
  filters,
  sort,
  loading,
  loadError,
  saving,
  fetchItems,
  setPage,
  setSort,
  setFilters,
  resetFilters,
  create,
  update,
  remove,
} = useMedicinePackages()
const toast = useToast()

// ── Form tambah / edit ────────────────────────────────────────────────
const formOpen = ref(false)
const editingPackage = ref(null)
const formErrors = ref({})
const formGeneralError = ref('')

function openForm(pkg = null) {
  editingPackage.value = pkg
  formErrors.value = {}
  formGeneralError.value = ''
  formOpen.value = true
}

function closeForm() {
  if (saving.value) return
  formOpen.value = false
  editingPackage.value = null
  formErrors.value = {}
  formGeneralError.value = ''
}

async function handleSubmit(payload) {
  if (saving.value) return
  formErrors.value = {}
  formGeneralError.value = ''

  const isEdit = Boolean(editingPackage.value)
  const fallback = isEdit ? 'Paket obat gagal diperbarui.' : 'Paket obat gagal ditambahkan.'
  const result = isEdit
    ? await update(editingPackage.value.id, payload)
    : await create(payload)

  if (!result.ok) {
    const safeMessage = getSafeLogisticsErrorMessage(result.error, fallback)
    formErrors.value = result.error.fieldErrors
    if (!result.error.isValidation && Object.keys(result.error.fieldErrors).length === 0) {
      formGeneralError.value = safeMessage
    }
    toast.error(safeMessage)
    return
  }

  closeForm()
  toast.success(isEdit ? 'Paket obat berhasil diperbarui.' : 'Paket obat berhasil ditambahkan.')
}

// ── Hapus ─────────────────────────────────────────────────────────────
const deletingPackage = ref(null)

const deleteMessage = computed(() =>
  deletingPackage.value
    ? `Apakah Anda yakin ingin menghapus paket obat “${formatPackageSummary(deletingPackage.value)}”?`
    : '',
)

function closeDeleteDialog() {
  if (saving.value) return
  deletingPackage.value = null
}

async function handleDelete() {
  if (saving.value || !deletingPackage.value) return
  const result = await remove(deletingPackage.value.id)
  deletingPackage.value = null

  if (result.ok) {
    toast.success('Paket obat berhasil dihapus.')
  } else {
    toast.error(
      getSafeLogisticsErrorMessage(result.error, 'Paket obat gagal dihapus. Silakan coba lagi.'),
    )
  }
}

const safeLoadError = computed(() =>
  loadError.value
    ? getSafeLogisticsErrorMessage({ message: loadError.value }, 'Data paket obat gagal dimuat.')
    : '',
)

onMounted(fetchItems)
</script>

<template>
  <div class="flex min-w-0 flex-col gap-6">
    <BasePageHeader
      title="Master Paket Obat"
      description="Kelola komposisi dan master data paket obat."
      :breadcrumbs="['Dashboard', 'Master Data', 'Logistik', 'Master Paket Obat']"
    >
      <template #actions>
        <BaseButton @click="openForm()">
          <template #icon><Plus class="size-4" aria-hidden="true" /></template>
          Tambah Paket Obat
        </BaseButton>
      </template>
    </BasePageHeader>

    <MedicinePackageFilters
      :search="filters.search"
      :loading="loading"
      @update:search="setFilters({ search: $event })"
      @refresh="fetchItems"
    />

    <BaseEmptyState
      v-if="safeLoadError"
      framed
      :icon="CircleAlert"
      tone="danger"
      title="Data paket obat gagal dimuat"
      :description="safeLoadError"
    >
      <template #action>
        <BaseButton variant="secondary" @click="fetchItems">Coba lagi</BaseButton>
      </template>
    </BaseEmptyState>

    <template v-else>
      <MedicinePackageTable
        :items="items"
        :loading="loading"
        :offset="(meta.page - 1) * meta.perPage"
        :sort="sort"
        @sort="setSort"
        @edit="openForm"
        @delete="deletingPackage = $event"
      >
        <template #empty>
          <BaseListState
            :framed="false"
            :filtered="Boolean(filters.search)"
            empty-search-title="Paket obat tidak ditemukan"
            :empty-search-description="`Tidak ada paket obat yang cocok dengan “${filters.search}”.`"
            reset-text="Reset Filter"
            empty-title="Belum ada data paket obat"
            empty-description="Tambahkan paket obat pertama untuk menyusun daftar komposisi obat."
            add-text="Tambah Paket Obat"
            @reset="resetFilters"
            @add="openForm()"
          />
        </template>
      </MedicinePackageTable>

      <BasePagination
        :page="meta.page"
        :last-page="meta.lastPage"
        :total="meta.total"
        :from="meta.from"
        :to="meta.to"
        :disabled="loading"
        @change="setPage"
      />
    </template>

    <MedicinePackageFormModal
      :open="formOpen"
      :package-data="editingPackage"
      :saving="saving"
      :server-errors="formErrors"
      :general-error="formGeneralError"
      @close="closeForm"
      @submit="handleSubmit"
    />

    <BaseConfirmDialog
      :open="Boolean(deletingPackage)"
      title="Hapus Paket Obat"
      :message="deleteMessage"
      confirm-text="Hapus"
      :loading="saving"
      @close="closeDeleteDialog"
      @confirm="handleDelete"
    />
  </div>
</template>
