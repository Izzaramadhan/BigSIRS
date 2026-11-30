<script setup>
import { computed, onMounted, ref } from 'vue'
import { CircleAlert, Plus } from 'lucide-vue-next'
import MedicineUnitFilters from '@/components/master-data/logistics/MedicineUnitFilters.vue'
import MedicineUnitFormModal from '@/components/master-data/logistics/MedicineUnitFormModal.vue'
import MedicineUnitTable from '@/components/master-data/logistics/MedicineUnitTable.vue'
import { getSafeLogisticsErrorMessage } from '@/components/master-data/logistics/logistics.helpers'
import { formatUnitSummary } from '@/components/master-data/logistics/medicine-unit.helpers'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseConfirmDialog from '@/components/ui/BaseConfirmDialog.vue'
import BaseEmptyState from '@/components/ui/BaseEmptyState.vue'
import BaseListState from '@/components/ui/BaseListState.vue'
import BasePageHeader from '@/components/ui/BasePageHeader.vue'
import BasePagination from '@/components/ui/BasePagination.vue'
import { useToast } from '@/composables/core/useToast'
import { useMedicineUnits } from '@/composables/master-data/logistics/useMedicineUnits'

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
} = useMedicineUnits()
const toast = useToast()

// ── Form tambah / edit ────────────────────────────────────────────────
const formOpen = ref(false)
const editingUnit = ref(null)
const formErrors = ref({})
const formGeneralError = ref('')

function openForm(unit = null) {
  editingUnit.value = unit
  formErrors.value = {}
  formGeneralError.value = ''
  formOpen.value = true
}

function closeForm() {
  if (saving.value) return
  formOpen.value = false
  editingUnit.value = null
  formErrors.value = {}
  formGeneralError.value = ''
}

async function handleSubmit(payload) {
  if (saving.value) return
  formErrors.value = {}
  formGeneralError.value = ''

  const isEdit = Boolean(editingUnit.value)
  const fallback = isEdit ? 'Satuan obat gagal diperbarui.' : 'Satuan obat gagal ditambahkan.'
  const result = isEdit ? await update(editingUnit.value.id, payload) : await create(payload)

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
  toast.success(isEdit ? 'Satuan obat berhasil diperbarui.' : 'Satuan obat berhasil ditambahkan.')
}

// ── Hapus ─────────────────────────────────────────────────────────────
const deletingUnit = ref(null)

const deleteMessage = computed(() =>
  deletingUnit.value
    ? `Apakah Anda yakin ingin menghapus satuan obat “${formatUnitSummary(deletingUnit.value)}”?`
    : '',
)

function closeDeleteDialog() {
  if (saving.value) return
  deletingUnit.value = null
}

async function handleDelete() {
  if (saving.value || !deletingUnit.value) return
  const result = await remove(deletingUnit.value.id)
  deletingUnit.value = null

  if (result.ok) {
    toast.success('Satuan obat berhasil dihapus.')
  } else {
    toast.error(
      getSafeLogisticsErrorMessage(result.error, 'Satuan obat gagal dihapus. Silakan coba lagi.'),
    )
  }
}

const safeLoadError = computed(() =>
  loadError.value
    ? getSafeLogisticsErrorMessage({ message: loadError.value }, 'Data satuan obat gagal dimuat.')
    : '',
)

onMounted(fetchItems)
</script>

<template>
  <div class="flex min-w-0 flex-col gap-6">
    <BasePageHeader
      title="Satuan Obat"
      description="Kelola master data satuan obat."
      :breadcrumbs="['Dashboard', 'Master Data', 'Logistik', 'Satuan Obat']"
    >
      <template #actions>
        <BaseButton @click="openForm()">
          <template #icon><Plus class="size-4" aria-hidden="true" /></template>
          Tambah Satuan Obat
        </BaseButton>
      </template>
    </BasePageHeader>

    <MedicineUnitFilters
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
      title="Data satuan obat gagal dimuat"
      :description="safeLoadError"
    >
      <template #action>
        <BaseButton variant="secondary" @click="fetchItems">Coba lagi</BaseButton>
      </template>
    </BaseEmptyState>

    <template v-else>
      <MedicineUnitTable
        :items="items"
        :loading="loading"
        :offset="(meta.page - 1) * meta.perPage"
        :sort="sort"
        @sort="setSort"
        @edit="openForm"
        @delete="deletingUnit = $event"
      >
        <template #empty>
          <BaseListState
            :framed="false"
            :filtered="Boolean(filters.search)"
            empty-search-title="Satuan obat tidak ditemukan"
            :empty-search-description="`Tidak ada satuan obat yang cocok dengan “${filters.search}”.`"
            reset-text="Reset Filter"
            empty-title="Belum ada data satuan obat"
            empty-description="Tambahkan satuan obat pertama untuk melengkapi referensi sediaan obat."
            add-text="Tambah Satuan Obat"
            @reset="resetFilters"
            @add="openForm()"
          />
        </template>
      </MedicineUnitTable>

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

    <MedicineUnitFormModal
      :open="formOpen"
      :unit="editingUnit"
      :saving="saving"
      :server-errors="formErrors"
      :general-error="formGeneralError"
      @close="closeForm"
      @submit="handleSubmit"
    />

    <BaseConfirmDialog
      :open="Boolean(deletingUnit)"
      title="Hapus Satuan Obat"
      :message="deleteMessage"
      confirm-text="Hapus"
      :loading="saving"
      @close="closeDeleteDialog"
      @confirm="handleDelete"
    />
  </div>
</template>
