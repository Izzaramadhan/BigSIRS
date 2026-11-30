<script setup>
import { computed, onMounted, ref } from 'vue'
import { CircleAlert, Plus } from 'lucide-vue-next'
import MedicineFilters from '@/components/master-data/logistics/MedicineFilters.vue'
import MedicineFormModal from '@/components/master-data/logistics/MedicineFormModal.vue'
import MedicineTable from '@/components/master-data/logistics/MedicineTable.vue'
import {
  formatMedicineSummary,
  getSafeMedicineErrorMessage,
} from '@/components/master-data/logistics/medicine.helpers'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseConfirmDialog from '@/components/ui/BaseConfirmDialog.vue'
import BaseEmptyState from '@/components/ui/BaseEmptyState.vue'
import BaseListState from '@/components/ui/BaseListState.vue'
import BasePageHeader from '@/components/ui/BasePageHeader.vue'
import BasePagination from '@/components/ui/BasePagination.vue'
import { useToast } from '@/composables/core/useToast'
import { useMedicines } from '@/composables/master-data/logistics/useMedicines'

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
} = useMedicines()
const toast = useToast()

// ── Form tambah / edit ────────────────────────────────────────────────
const formOpen = ref(false)
const editingMedicine = ref(null)
const formErrors = ref({})
const formGeneralError = ref('')

function openForm(medicine = null) {
  editingMedicine.value = medicine
  formErrors.value = {}
  formGeneralError.value = ''
  formOpen.value = true
}

function closeForm() {
  if (saving.value) return
  formOpen.value = false
  editingMedicine.value = null
  formErrors.value = {}
  formGeneralError.value = ''
}

async function handleSubmit(payload) {
  if (saving.value) return
  formErrors.value = {}
  formGeneralError.value = ''

  const isEdit = Boolean(editingMedicine.value)
  const fallback = isEdit ? 'Data obat gagal diperbarui.' : 'Data obat gagal ditambahkan.'
  const result = isEdit
    ? await update(editingMedicine.value.id, payload)
    : await create(payload)

  if (!result.ok) {
    const safeMessage = getSafeMedicineErrorMessage(result.error, fallback)
    formErrors.value = result.error.fieldErrors
    if (!result.error.isValidation && Object.keys(result.error.fieldErrors).length === 0) {
      formGeneralError.value = safeMessage
    }
    toast.error(safeMessage)
    return
  }

  closeForm()
  toast.success(isEdit ? 'Data obat berhasil diperbarui.' : 'Data obat berhasil ditambahkan.')
}

// ── Hapus ─────────────────────────────────────────────────────────────
const deletingMedicine = ref(null)

const deleteMessage = computed(() =>
  deletingMedicine.value
    ? `Apakah Anda yakin ingin menghapus obat “${formatMedicineSummary(deletingMedicine.value)}”?`
    : '',
)

function closeDeleteDialog() {
  if (saving.value) return
  deletingMedicine.value = null
}

async function handleDelete() {
  if (saving.value || !deletingMedicine.value) return
  const result = await remove(deletingMedicine.value.id)
  deletingMedicine.value = null

  if (result.ok) {
    toast.success('Data obat berhasil dihapus.')
  } else {
    toast.error(getSafeMedicineErrorMessage(result.error, 'Data obat gagal dihapus.'))
  }
}

const hasActiveFilter = computed(() =>
  Boolean(filters.search || filters.category_id || filters.classification_id),
)

const safeLoadError = computed(() =>
  loadError.value
    ? getSafeMedicineErrorMessage({ message: loadError.value }, 'Data obat gagal dimuat.')
    : '',
)

onMounted(fetchItems)
</script>

<template>
  <div class="flex min-w-0 flex-col gap-6">
    <BasePageHeader
      title="Obat"
      description="Kelola master data obat."
      :breadcrumbs="['Dashboard', 'Master Data', 'Logistik', 'Obat']"
    >
      <template #actions>
        <BaseButton @click="openForm()">
          <template #icon><Plus class="size-4" aria-hidden="true" /></template>
          Tambah Obat
        </BaseButton>
      </template>
    </BasePageHeader>

    <MedicineFilters
      :search="filters.search"
      :category-id="filters.category_id"
      :classification-id="filters.classification_id"
      :loading="loading"
      @update:search="setFilters({ search: $event })"
      @update:category-id="setFilters({ category_id: $event })"
      @update:classification-id="setFilters({ classification_id: $event })"
      @refresh="fetchItems"
    />

    <BaseEmptyState
      v-if="safeLoadError"
      framed
      :icon="CircleAlert"
      tone="danger"
      title="Data obat gagal dimuat"
      :description="safeLoadError"
    >
      <template #action>
        <BaseButton variant="secondary" @click="fetchItems">Coba lagi</BaseButton>
      </template>
    </BaseEmptyState>

    <template v-else>
      <MedicineTable
        :items="items"
        :loading="loading"
        :offset="(meta.page - 1) * meta.perPage"
        :sort="sort"
        @sort="setSort"
        @edit="openForm"
        @delete="deletingMedicine = $event"
      >
        <template #empty>
          <BaseListState
            :framed="false"
            :filtered="hasActiveFilter"
            empty-search-title="Obat tidak ditemukan"
            :empty-search-description="
              filters.search
                ? `Tidak ada obat yang cocok dengan “${filters.search}”.`
                : 'Tidak ada obat yang cocok dengan filter yang dipilih.'
            "
            reset-text="Reset Filter"
            empty-title="Belum ada data obat"
            empty-description="Tambahkan data obat pertama untuk mulai mengelola katalog obat."
            add-text="Tambah Obat"
            @reset="resetFilters"
            @add="openForm()"
          />
        </template>
      </MedicineTable>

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

    <MedicineFormModal
      :open="formOpen"
      :medicine="editingMedicine"
      :saving="saving"
      :server-errors="formErrors"
      :general-error="formGeneralError"
      @close="closeForm"
      @submit="handleSubmit"
    />

    <BaseConfirmDialog
      :open="Boolean(deletingMedicine)"
      title="Hapus Obat"
      :message="deleteMessage"
      confirm-text="Hapus"
      :loading="saving"
      @close="closeDeleteDialog"
      @confirm="handleDelete"
    />
  </div>
</template>
