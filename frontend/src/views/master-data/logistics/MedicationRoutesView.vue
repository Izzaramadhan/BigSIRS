<script setup>
import { computed, onMounted, ref } from 'vue'
import { CircleAlert, Plus } from 'lucide-vue-next'
import MedicationRouteFilters from '@/components/master-data/logistics/MedicationRouteFilters.vue'
import MedicationRouteFormModal from '@/components/master-data/logistics/MedicationRouteFormModal.vue'
import MedicationRouteTable from '@/components/master-data/logistics/MedicationRouteTable.vue'
import { getSafeLogisticsErrorMessage } from '@/components/master-data/logistics/logistics.helpers'
import { formatRouteSummary } from '@/components/master-data/logistics/medication-route.helpers'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseConfirmDialog from '@/components/ui/BaseConfirmDialog.vue'
import BaseEmptyState from '@/components/ui/BaseEmptyState.vue'
import BaseListState from '@/components/ui/BaseListState.vue'
import BasePageHeader from '@/components/ui/BasePageHeader.vue'
import BasePagination from '@/components/ui/BasePagination.vue'
import { useToast } from '@/composables/core/useToast'
import { useMedicineRoutes } from '@/composables/master-data/logistics/useMedicineRoutes'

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
} = useMedicineRoutes()
const toast = useToast()

// ── Form tambah / edit ────────────────────────────────────────────────
const formOpen = ref(false)
const editingRoute = ref(null)
const formErrors = ref({})
const formGeneralError = ref('')

function openForm(route = null) {
  editingRoute.value = route
  formErrors.value = {}
  formGeneralError.value = ''
  formOpen.value = true
}

function closeForm() {
  if (saving.value) return
  formOpen.value = false
  editingRoute.value = null
  formErrors.value = {}
  formGeneralError.value = ''
}

async function handleSubmit(payload) {
  if (saving.value) return
  formErrors.value = {}
  formGeneralError.value = ''

  const isEdit = Boolean(editingRoute.value)
  const fallback = isEdit
    ? 'Jalur masuk obat gagal diperbarui.'
    : 'Jalur masuk obat gagal ditambahkan.'
  const result = isEdit
    ? await update(editingRoute.value.id, payload)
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
  toast.success(
    isEdit ? 'Jalur masuk obat berhasil diperbarui.' : 'Jalur masuk obat berhasil ditambahkan.',
  )
}

// ── Hapus ─────────────────────────────────────────────────────────────
const deletingRoute = ref(null)

const deleteMessage = computed(() =>
  deletingRoute.value
    ? `Apakah Anda yakin ingin menghapus jalur masuk obat “${formatRouteSummary(deletingRoute.value)}”?`
    : '',
)

function closeDeleteDialog() {
  if (saving.value) return
  deletingRoute.value = null
}

async function handleDelete() {
  if (saving.value || !deletingRoute.value) return
  const result = await remove(deletingRoute.value.id)
  deletingRoute.value = null

  if (result.ok) {
    toast.success('Jalur masuk obat berhasil dihapus.')
  } else {
    toast.error(
      getSafeLogisticsErrorMessage(
        result.error,
        'Jalur masuk obat gagal dihapus. Silakan coba lagi.',
      ),
    )
  }
}

const safeLoadError = computed(() =>
  loadError.value
    ? getSafeLogisticsErrorMessage(
        { message: loadError.value },
        'Data jalur masuk obat gagal dimuat.',
      )
    : '',
)

onMounted(fetchItems)
</script>

<template>
  <div class="flex min-w-0 flex-col gap-6">
    <BasePageHeader
      title="Jalur Masuk Obat"
      description="Kelola master data jalur masuk obat."
      :breadcrumbs="['Dashboard', 'Master Data', 'Logistik', 'Jalur Masuk Obat']"
    >
      <template #actions>
        <BaseButton @click="openForm()">
          <template #icon><Plus class="size-4" aria-hidden="true" /></template>
          Tambah Jalur Masuk Obat
        </BaseButton>
      </template>
    </BasePageHeader>

    <MedicationRouteFilters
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
      title="Data jalur masuk obat gagal dimuat"
      :description="safeLoadError"
    >
      <template #action>
        <BaseButton variant="secondary" @click="fetchItems">Coba lagi</BaseButton>
      </template>
    </BaseEmptyState>

    <template v-else>
      <MedicationRouteTable
        :items="items"
        :loading="loading"
        :offset="(meta.page - 1) * meta.perPage"
        :sort="sort"
        @sort="setSort"
        @edit="openForm"
        @delete="deletingRoute = $event"
      >
        <template #empty>
          <BaseListState
            :framed="false"
            :filtered="Boolean(filters.search)"
            empty-search-title="Jalur masuk obat tidak ditemukan"
            :empty-search-description="`Tidak ada jalur masuk obat yang cocok dengan “${filters.search}”.`"
            reset-text="Reset Filter"
            empty-title="Belum ada data jalur masuk obat"
            empty-description="Tambahkan jalur masuk obat untuk mendata rute pemberian terapi."
            add-text="Tambah Jalur Masuk Obat"
            @reset="resetFilters"
            @add="openForm()"
          />
        </template>
      </MedicationRouteTable>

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

    <MedicationRouteFormModal
      :open="formOpen"
      :route="editingRoute"
      :saving="saving"
      :server-errors="formErrors"
      :general-error="formGeneralError"
      @close="closeForm"
      @submit="handleSubmit"
    />

    <BaseConfirmDialog
      :open="Boolean(deletingRoute)"
      title="Hapus Jalur Masuk Obat"
      :message="deleteMessage"
      confirm-text="Hapus"
      :loading="saving"
      @close="closeDeleteDialog"
      @confirm="handleDelete"
    />
  </div>
</template>
