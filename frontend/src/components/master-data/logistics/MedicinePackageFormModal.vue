<script setup>
import { computed, reactive, ref, useId, watch } from 'vue'
import { Trash2 } from 'lucide-vue-next'
import SearchableSelect from '@/components/common/SearchableSelect.vue'
import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseBadge from '@/components/ui/BaseBadge.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseDataTable from '@/components/ui/BaseDataTable.vue'
import BaseField from '@/components/ui/BaseField.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseModal from '@/components/ui/BaseModal.vue'
import BaseTextarea from '@/components/ui/BaseTextarea.vue'
import { useModalFormErrors } from '@/composables/master-data/logistics/useModalFormErrors'
import { medicinesService } from '@/services/master-data/medicines.service'
import {
  calculatePackageTotal,
  createMedicinePackageForm,
  createPackageItemFromMedicine,
  formatRupiah,
  PACKAGE_NAME_MAX_LENGTH,
  recalculatePackageItem,
  resolveMedicinePrice,
  toMedicinePackagePayload,
  validateMedicinePackageForm,
} from './medicine-package.helpers'

const props = defineProps({
  open: {
    type: Boolean,
    required: true,
  },
  /** null = mode tambah, object = mode edit. */
  packageData: {
    type: Object,
    default: null,
  },
  saving: {
    type: Boolean,
    default: false,
  },
  /** Error per field dari server (422), sudah dinormalisasi: { field: 'pesan' }. */
  serverErrors: {
    type: Object,
    default: () => ({}),
  },
  /** Error umum non-field saat submit gagal. */
  generalError: {
    type: String,
    default: '',
  },
})

const emit = defineEmits(['close', 'submit'])

const formId = useId()
const form = reactive(createMedicinePackageForm())
const { clientErrors, errors, clearFieldError, setClientErrors, syncForm } = useModalFormErrors(
  form,
  () => props.serverErrors,
)

const selectedMedicineId = ref('')
const searchResults = ref([])
const isSearching = ref(false)
const hasSearched = ref(false)
const searchErrorMessage = ref('')
let latestSearchRequest = 0

const isEdit = computed(() => Boolean(props.packageData))
const calculatedTotal = computed(() => calculatePackageTotal(form.items))
const searchEmptyText = computed(() =>
  hasSearched.value ? 'Obat tidak ditemukan.' : 'Ketik minimal 2 huruf untuk mencari obat.',
)

const itemColumns = [
  { key: 'medicine', label: 'Nama Obat', class: 'min-w-44 align-top' },
  { key: 'quantity', label: 'Jumlah', align: 'center', class: 'w-28 min-w-24 align-top' },
  { key: 'unit_price', label: 'Harga Satuan', align: 'right', class: 'w-40 min-w-36 align-top' },
  { key: 'subtotal', label: 'Subtotal', align: 'right', class: 'w-36 align-top' },
  { key: 'actions', label: 'Hapus', align: 'center', class: 'w-16 align-top' },
]

function resetSearchState() {
  latestSearchRequest += 1
  selectedMedicineId.value = ''
  searchResults.value = []
  isSearching.value = false
  hasSearched.value = false
  searchErrorMessage.value = ''
}

watch(
  [() => props.open, () => props.packageData],
  ([isOpen, targetPackage]) => {
    resetSearchState()
    syncForm(() => {
      Object.assign(form, createMedicinePackageForm(isOpen ? targetPackage : null))
    })
  },
  { immediate: true },
)

async function handleMedicineSearch(query) {
  const trimmed = String(query ?? '').trim()
  if (trimmed.length < 2) {
    latestSearchRequest += 1
    searchResults.value = []
    isSearching.value = false
    hasSearched.value = false
    searchErrorMessage.value = ''
    return
  }

  const requestId = ++latestSearchRequest
  isSearching.value = true
  hasSearched.value = true
  searchErrorMessage.value = ''

  try {
    const res = await medicinesService.getMedicines({ search: trimmed, per_page: 8 })
    if (requestId !== latestSearchRequest) return
    searchResults.value = Array.isArray(res?.data) ? res.data : []
  } catch {
    if (requestId !== latestSearchRequest) return
    searchErrorMessage.value = 'Gagal mencari obat. Silakan coba lagi.'
    searchResults.value = []
  } finally {
    if (requestId === latestSearchRequest) isSearching.value = false
  }
}

function handleSelectMedicine(medicine) {
  if (!medicine || !medicine.id) return

  if (form.items.some((item) => item.medicine_id === medicine.id)) {
    clientErrors.value = {
      ...clientErrors.value,
      search: `Obat “${medicine.name}” sudah ada dalam daftar.`,
    }
    selectedMedicineId.value = ''
    return
  }

  clearFieldError('search')
  clearFieldError('items')
  form.items.push(createPackageItemFromMedicine(medicine))
  form.price = calculatePackageTotal(form.items)
  resetSearchState()
}

function handleItemInput(item, index, fieldKey) {
  recalculatePackageItem(item)
  form.price = calculatePackageTotal(form.items)
  clearFieldError(`items.${index}.${fieldKey}`)
  clearFieldError('items')
}

function removeItem(index) {
  form.items.splice(index, 1)
  form.price = calculatePackageTotal(form.items)
  clearFieldError('items')
}

function hasMedicinePrice(option) {
  return resolveMedicinePrice(option, { preferSnapshot: false }).hasValidPrice
}

function getMedicineOptionPrice(option) {
  const resolved = resolveMedicinePrice(option, { preferSnapshot: false })
  return resolved.hasValidPrice ? formatRupiah(resolved.value) : ''
}

const itemErrorId = (index, fieldKey) => `${formId}-item-${index}-${fieldKey}-error`
const itemMissingPriceId = (index) => `${formId}-item-${index}-missing-price`

function unitPriceDescribedBy(row, index) {
  if (errors.value[`items.${index}.unit_price`]) return itemErrorId(index, 'unit_price')
  if (row.unit_price === null || row.unit_price === undefined || row.unit_price === '') {
    return itemMissingPriceId(index)
  }
  return undefined
}

function handleSubmit() {
  if (props.saving) return
  setClientErrors(validateMedicinePackageForm(form))
  if (Object.keys(clientErrors.value).length > 0) return
  emit('submit', toMedicinePackagePayload(form))
}
</script>

<template>
  <BaseModal
    :open="open"
    :title="isEdit ? 'Edit Paket Obat' : 'Tambah Paket Obat'"
    size="lg"
    :persistent="saving"
    @close="emit('close')"
  >
    <form :id="formId" class="flex flex-col gap-5" novalidate @submit.prevent="handleSubmit">
      <BaseAlert v-if="generalError" tone="danger">
        {{ generalError }}
      </BaseAlert>

      <BaseField v-slot="field" label="Nama Paket" required :error="errors.name">
        <BaseInput
          v-bind="field"
          v-model="form.name"
          placeholder="Masukkan nama paket obat"
          :maxlength="PACKAGE_NAME_MAX_LENGTH"
          :disabled="saving"
        />
      </BaseField>

      <BaseField
        v-slot="field"
        label="Pencarian Obat"
        :error="errors.search || searchErrorMessage"
        hint="Buka pencarian lalu ketik minimal 2 huruf dan pilih obat lewat klik atau keyboard (panah + Enter)."
      >
        <SearchableSelect
          :id="field.id"
          v-model="selectedMedicineId"
          :options="searchResults"
          placeholder="Cari dan tambahkan obat ke paket…"
          search-placeholder="Ketik minimal 2 huruf nama atau kode obat…"
          :empty-text="searchEmptyText"
          :loading="isSearching"
          :error="searchErrorMessage"
          :is-invalid="field.invalid"
          :aria-labelledby="field['aria-labelledby']"
          :aria-describedby="field['aria-describedby']"
          :disabled="saving"
          server-search
          @search="handleMedicineSearch"
          @select="handleSelectMedicine"
        >
          <template #option="{ option }">
            <div class="flex items-center justify-between gap-3">
              <div class="min-w-0">
                <div class="truncate font-medium text-fg">{{ option.name }}</div>
                <div class="flex flex-wrap items-center gap-1.5 text-xs text-fg-muted">
                  <span v-if="option.code" class="font-mono">{{ option.code }}</span>
                  <span v-if="option.unit?.name">• {{ option.unit.name }}</span>
                  <span v-if="option.category?.name">• {{ option.category.name }}</span>
                </div>
              </div>
              <div class="shrink-0 text-xs font-medium">
                <span v-if="hasMedicinePrice(option)" class="text-primary tabular-nums">
                  {{ getMedicineOptionPrice(option) }}
                </span>
                <BaseBadge v-else tone="warning">Harga belum tersedia</BaseBadge>
              </div>
            </div>
          </template>
        </SearchableSelect>
      </BaseField>

      <div class="flex flex-col gap-2">
        <div class="flex items-center justify-between gap-2">
          <span class="text-sm font-medium text-fg">
            Daftar Obat Terpilih <span class="text-danger" aria-hidden="true">*</span>
          </span>
          <BaseBadge tone="neutral">{{ form.items.length }} obat</BaseBadge>
        </div>

        <p v-if="errors.items" class="text-xs text-danger-strong">{{ errors.items }}</p>

        <BaseDataTable
          :columns="itemColumns"
          :rows="form.items"
          row-key="medicine_id"
          caption="Daftar obat terpilih pada paket"
        >
          <template #cell-medicine="{ row }">
            <div class="font-medium text-fg">{{ row.medicine_name }}</div>
            <div v-if="row.medicine_unit" class="text-xs text-fg-muted">
              Satuan: {{ row.medicine_unit }}
            </div>
          </template>

          <template #cell-quantity="{ row, index }">
            <BaseInput
              v-model.number="row.quantity"
              type="number"
              min="1"
              step="1"
              :aria-label="`Jumlah ${row.medicine_name}`"
              :aria-describedby="
                errors[`items.${index}.quantity`] ? itemErrorId(index, 'quantity') : undefined
              "
              :invalid="Boolean(errors[`items.${index}.quantity`])"
              :disabled="saving"
              class="text-center tabular-nums"
              @input="handleItemInput(row, index, 'quantity')"
            />
            <p
              v-if="errors[`items.${index}.quantity`]"
              :id="itemErrorId(index, 'quantity')"
              class="mt-1 text-left text-xs text-danger-strong"
            >
              {{ errors[`items.${index}.quantity`] }}
            </p>
          </template>

          <template #cell-unit_price="{ row, index }">
            <BaseInput
              v-model.number="row.unit_price"
              type="number"
              min="0"
              step="any"
              placeholder="0"
              :aria-label="`Harga satuan ${row.medicine_name}`"
              :aria-describedby="unitPriceDescribedBy(row, index)"
              :invalid="
                Boolean(errors[`items.${index}.unit_price`]) ||
                row.unit_price === null ||
                row.unit_price === ''
              "
              :disabled="saving"
              class="text-right tabular-nums"
              @input="handleItemInput(row, index, 'unit_price')"
            />
            <div
              v-if="row.unit_price !== null && row.unit_price !== undefined && row.unit_price !== ''"
              class="mt-1 text-xs text-fg-muted tabular-nums"
            >
              {{ formatRupiah(row.unit_price) }}
            </div>
            <div v-else :id="itemMissingPriceId(index)" class="mt-1">
              <BaseBadge tone="warning">Harga belum tersedia</BaseBadge>
            </div>
            <p
              v-if="errors[`items.${index}.unit_price`]"
              :id="itemErrorId(index, 'unit_price')"
              class="mt-1 text-xs text-danger-strong"
            >
              {{ errors[`items.${index}.unit_price`] }}
            </p>
          </template>

          <template #cell-subtotal="{ row }">
            <div class="font-medium text-fg tabular-nums">{{ formatRupiah(row.subtotal) }}</div>
            <div
              v-if="row.quantity > 1 && row.unit_price"
              class="mt-0.5 text-xs font-normal text-fg-muted tabular-nums"
            >
              {{ row.quantity }} × {{ formatRupiah(row.unit_price) }}
            </div>
          </template>

          <template #cell-actions="{ row, index }">
            <BaseButton
              variant="ghost"
              size="icon"
              :aria-label="`Hapus ${row.medicine_name}`"
              title="Hapus obat dari paket"
              :disabled="saving"
              @click="removeItem(index)"
            >
              <template #icon>
                <Trash2 class="size-4 text-danger-strong" aria-hidden="true" />
              </template>
            </BaseButton>
          </template>

          <template #empty>
            <p class="px-4 py-6 text-center text-sm text-fg-muted">
              Belum ada obat yang dipilih. Gunakan pencarian obat di atas untuk menambahkan item.
            </p>
          </template>
        </BaseDataTable>
      </div>

      <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <BaseField v-slot="field" label="Deskripsi" :error="errors.description">
          <BaseTextarea
            v-bind="field"
            v-model="form.description"
            placeholder="Masukkan deskripsi paket obat"
            :rows="4"
            :disabled="saving"
          />
        </BaseField>

        <div class="flex flex-col gap-4 rounded-xl border border-line bg-canvas p-4">
          <BaseField
            v-slot="field"
            label="Harga Paket"
            required
            :error="errors.price"
            :hint="`Total komposisi obat: ${formatRupiah(calculatedTotal)}`"
          >
            <BaseInput
              v-bind="field"
              v-model.number="form.price"
              type="number"
              min="0"
              step="any"
              placeholder="0"
              :disabled="saving"
              class="text-right font-medium tabular-nums"
            />
          </BaseField>

          <BaseField
            v-slot="field"
            label="Jumlah"
            :error="errors.quantity"
            hint="Kapasitas / kuantitas default paket obat."
          >
            <BaseInput
              v-bind="field"
              v-model.number="form.quantity"
              type="number"
              min="0"
              step="1"
              placeholder="0"
              :disabled="saving"
              class="text-right tabular-nums"
            />
          </BaseField>
        </div>
      </div>
    </form>

    <template #footer>
      <BaseButton variant="secondary" :disabled="saving" @click="emit('close')">Batal</BaseButton>
      <BaseButton type="submit" :form="formId" :loading="saving">
        {{ isEdit ? 'Simpan Perubahan' : 'Simpan' }}
      </BaseButton>
    </template>
  </BaseModal>
</template>
