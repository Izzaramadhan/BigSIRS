<script setup>
import { computed, onMounted, ref } from 'vue'
import { CircleAlert, Plus } from 'lucide-vue-next'
import MedicineCategoryFilters from '@/components/master-data/logistics/MedicineCategoryFilters.vue'
import MedicineCategoryFormModal from '@/components/master-data/logistics/MedicineCategoryFormModal.vue'
import MedicineCategoryTable from '@/components/master-data/logistics/MedicineCategoryTable.vue'
import { getSafeLogisticsErrorMessage } from '@/components/master-data/logistics/logistics.helpers'
import { formatCategorySummary } from '@/components/master-data/logistics/medicine-category.helpers'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseConfirmDialog from '@/components/ui/BaseConfirmDialog.vue'
import BaseEmptyState from '@/components/ui/BaseEmptyState.vue'
import BaseListState from '@/components/ui/BaseListState.vue'
import BasePageHeader from '@/components/ui/BasePageHeader.vue'
import BasePagination from '@/components/ui/BasePagination.vue'
import { useToast } from '@/composables/core/useToast'
import { useMedicineCategories } from '@/composables/master-data/logistics/useMedicineCategories'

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
} = useMedicineCategories()
const toast = useToast()

// ── Form tambah / edit ────────────────────────────────────────────────
const formOpen = ref(false)
const editingCategory = ref(null)
const formErrors = ref({})
const formGeneralError = ref('')

function openForm(category = null) {
  editingCategory.value = category
  formErrors.value = {}
  formGeneralError.value = ''
  formOpen.value = true
}

function closeForm() {
  if (saving.value) return
  formOpen.value = false
  editingCategory.value = null
  formErrors.value = {}
  formGeneralError.value = ''
}

async function handleSubmit(payload) {
  if (saving.value) return
  formErrors.value = {}
  formGeneralError.value = ''

  const isEdit = Boolean(editingCategory.value)
  const fallback = isEdit
    ? 'Kategori obat gagal diperbarui.'
    : 'Kategori obat gagal ditambahkan.'
  const result = isEdit
    ? await update(editingCategory.value.id, payload)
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
    isEdit ? 'Kategori obat berhasil diperbarui.' : 'Kategori obat berhasil ditambahkan.',
  )
}

// ── Hapus ─────────────────────────────────────────────────────────────
const deletingCategory = ref(null)

const deleteMessage = computed(() =>
  deletingCategory.value
    ? `Apakah Anda yakin ingin menghapus kategori obat “${formatCategorySummary(deletingCategory.value)}”?`
    : '',
)

function closeDeleteDialog() {
  if (saving.value) return
  deletingCategory.value = null
}

async function handleDelete() {
  if (saving.value || !deletingCategory.value) return
  const result = await remove(deletingCategory.value.id)
  deletingCategory.value = null

  if (result.ok) {
    toast.success('Kategori obat berhasil dihapus.')
  } else {
    toast.error(
      getSafeLogisticsErrorMessage(result.error, 'Kategori obat gagal dihapus. Silakan coba lagi.'),
    )
  }
}

const safeLoadError = computed(() =>
  loadError.value
    ? getSafeLogisticsErrorMessage({ message: loadError.value }, 'Data kategori obat gagal dimuat.')
    : '',
)

onMounted(fetchItems)
</script>

<template>
  <div class="flex min-w-0 flex-col gap-6">
    <BasePageHeader
      title="Kategori Obat"
      description="Kelola master data kategori obat."
      :breadcrumbs="['Dashboard', 'Master Data', 'Logistik', 'Kategori Obat']"
    >
      <template #actions>
        <BaseButton @click="openForm()">
          <template #icon><Plus class="size-4" aria-hidden="true" /></template>
          Tambah Kategori Obat
        </BaseButton>
      </template>
    </BasePageHeader>

    <MedicineCategoryFilters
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
      title="Data kategori obat gagal dimuat"
      :description="safeLoadError"
    >
      <template #action>
        <BaseButton variant="secondary" @click="fetchItems">Coba lagi</BaseButton>
      </template>
    </BaseEmptyState>

    <template v-else>
      <MedicineCategoryTable
        :items="items"
        :loading="loading"
        :offset="(meta.page - 1) * meta.perPage"
        :sort="sort"
        @sort="setSort"
        @edit="openForm"
        @delete="deletingCategory = $event"
      >
        <template #empty>
          <BaseListState
            :framed="false"
            :filtered="Boolean(filters.search)"
            empty-search-title="Kategori obat tidak ditemukan"
            :empty-search-description="`Tidak ada kategori obat yang cocok dengan “${filters.search}”.`"
            reset-text="Reset Filter"
            empty-title="Belum ada data kategori obat"
            empty-description="Tambahkan kategori obat pertama untuk mengelompokkan data obat."
            add-text="Tambah Kategori Obat"
            @reset="resetFilters"
            @add="openForm()"
          />
        </template>
      </MedicineCategoryTable>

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

    <MedicineCategoryFormModal
      :open="formOpen"
      :category="editingCategory"
      :saving="saving"
      :server-errors="formErrors"
      :general-error="formGeneralError"
      @close="closeForm"
      @submit="handleSubmit"
    />

    <BaseConfirmDialog
      :open="Boolean(deletingCategory)"
      title="Hapus Kategori Obat"
      :message="deleteMessage"
      confirm-text="Hapus"
      :loading="saving"
      @close="closeDeleteDialog"
      @confirm="handleDelete"
    />
  </div>
</template>
