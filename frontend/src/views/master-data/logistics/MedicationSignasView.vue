<script setup>
import { computed, onMounted, ref } from 'vue'
import { CircleAlert, Plus } from 'lucide-vue-next'
import MedicationSignaFilters from '@/components/master-data/logistics/MedicationSignaFilters.vue'
import MedicationSignaFormModal from '@/components/master-data/logistics/MedicationSignaFormModal.vue'
import MedicationSignaTable from '@/components/master-data/logistics/MedicationSignaTable.vue'
import { getSafeLogisticsErrorMessage } from '@/components/master-data/logistics/logistics.helpers'
import { formatSignaSummary } from '@/components/master-data/logistics/medication-signa.helpers'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseConfirmDialog from '@/components/ui/BaseConfirmDialog.vue'
import BaseEmptyState from '@/components/ui/BaseEmptyState.vue'
import BaseListState from '@/components/ui/BaseListState.vue'
import BasePageHeader from '@/components/ui/BasePageHeader.vue'
import BasePagination from '@/components/ui/BasePagination.vue'
import { useToast } from '@/composables/core/useToast'
import { useMedicationSignas } from '@/composables/master-data/logistics/useMedicationSignas'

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
} = useMedicationSignas()
const toast = useToast()

// ── Form tambah / edit ────────────────────────────────────────────────
const formOpen = ref(false)
const editingSigna = ref(null)
const formErrors = ref({})
const formGeneralError = ref('')

function openForm(signa = null) {
  editingSigna.value = signa
  formErrors.value = {}
  formGeneralError.value = ''
  formOpen.value = true
}

function closeForm() {
  if (saving.value) return
  formOpen.value = false
  editingSigna.value = null
  formErrors.value = {}
  formGeneralError.value = ''
}

async function handleSubmit(payload) {
  if (saving.value) return
  formErrors.value = {}
  formGeneralError.value = ''

  const isEdit = Boolean(editingSigna.value)
  const fallback = isEdit ? 'Signa obat gagal diperbarui.' : 'Signa obat gagal ditambahkan.'
  const result = isEdit
    ? await update(editingSigna.value.id, payload)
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
  toast.success(isEdit ? 'Signa obat berhasil diperbarui.' : 'Signa obat berhasil ditambahkan.')
}

// ── Hapus ─────────────────────────────────────────────────────────────
const deletingSigna = ref(null)

const deleteMessage = computed(() =>
  deletingSigna.value
    ? `Apakah Anda yakin ingin menghapus signa obat “${formatSignaSummary(deletingSigna.value)}”?`
    : '',
)

function closeDeleteDialog() {
  if (saving.value) return
  deletingSigna.value = null
}

async function handleDelete() {
  if (saving.value || !deletingSigna.value) return
  const result = await remove(deletingSigna.value.id)
  deletingSigna.value = null

  if (result.ok) {
    toast.success('Signa obat berhasil dihapus.')
  } else {
    toast.error(
      getSafeLogisticsErrorMessage(result.error, 'Signa obat gagal dihapus. Silakan coba lagi.'),
    )
  }
}

const safeLoadError = computed(() =>
  loadError.value
    ? getSafeLogisticsErrorMessage({ message: loadError.value }, 'Data signa obat gagal dimuat.')
    : '',
)

onMounted(fetchItems)
</script>

<template>
  <div class="flex min-w-0 flex-col gap-6">
    <BasePageHeader
      title="Signa Obat"
      description="Kelola master data signa obat."
      :breadcrumbs="['Dashboard', 'Master Data', 'Logistik', 'Signa Obat']"
    >
      <template #actions>
        <BaseButton @click="openForm()">
          <template #icon><Plus class="size-4" aria-hidden="true" /></template>
          Tambah Signa Obat
        </BaseButton>
      </template>
    </BasePageHeader>

    <MedicationSignaFilters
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
      title="Data signa obat gagal dimuat"
      :description="safeLoadError"
    >
      <template #action>
        <BaseButton variant="secondary" @click="fetchItems">Coba lagi</BaseButton>
      </template>
    </BaseEmptyState>

    <template v-else>
      <MedicationSignaTable
        :items="items"
        :loading="loading"
        :offset="(meta.page - 1) * meta.perPage"
        :sort="sort"
        @sort="setSort"
        @edit="openForm"
        @delete="deletingSigna = $event"
      >
        <template #empty>
          <BaseListState
            :framed="false"
            :filtered="Boolean(filters.search)"
            empty-search-title="Signa obat tidak ditemukan"
            :empty-search-description="`Tidak ada signa obat yang cocok dengan “${filters.search}”.`"
            reset-text="Reset Filter"
            empty-title="Belum ada data signa obat"
            empty-description="Tambahkan aturan pakai (signa) pertama untuk penulisan resep."
            add-text="Tambah Signa Obat"
            @reset="resetFilters"
            @add="openForm()"
          />
        </template>
      </MedicationSignaTable>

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

    <MedicationSignaFormModal
      :open="formOpen"
      :signa="editingSigna"
      :saving="saving"
      :server-errors="formErrors"
      :general-error="formGeneralError"
      @close="closeForm"
      @submit="handleSubmit"
    />

    <BaseConfirmDialog
      :open="Boolean(deletingSigna)"
      title="Hapus Signa Obat"
      :message="deleteMessage"
      confirm-text="Hapus"
      :loading="saving"
      @close="closeDeleteDialog"
      @confirm="handleDelete"
    />
  </div>
</template>
