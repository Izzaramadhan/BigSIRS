<script setup>
import { computed, reactive, ref, useId, watch } from 'vue'
import { Trash2 } from 'lucide-vue-next'
import SearchableSelect from '@/components/common/SearchableSelect.vue'
import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseBadge from '@/components/ui/BaseBadge.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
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
const { clientErrors, errors, clearErrors, clearFieldError, setClientErrors } = useModalFormErrors(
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
    clearErrors()
    resetSearchState()
    if (!isOpen) {
      Object.assign(form, createMedicinePackageForm(null))
      return
    }
    Object.assign(form, createMedicinePackageForm(targetPackage))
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
    const list = res?.data ?? []
    searchResults.value = Array.isArray(list) ? list : (list.data ?? [])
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

        <div class="overflow-hidden rounded-xl border border-line bg-surface">
          <div class="overflow-x-auto">
            <table class="w-full border-collapse text-sm">
              <thead class="bg-canvas">
                <tr>
                  <th class="border-b border-line px-4 py-2.5 text-left text-xs font-semibold tracking-wide text-fg-muted uppercase">
                    Nama Obat
                  </th>
                  <th class="w-28 border-b border-line px-4 py-2.5 text-center text-xs font-semibold tracking-wide text-fg-muted uppercase">
                    Jumlah
                  </th>
                  <th class="w-40 border-b border-line px-4 py-2.5 text-right text-xs font-semibold tracking-wide text-fg-muted uppercase">
                    Harga Satuan
                  </th>
                  <th class="w-36 border-b border-line px-4 py-2.5 text-right text-xs font-semibold tracking-wide text-fg-muted uppercase">
                    Subtotal
                  </th>
                  <th class="w-16 border-b border-line px-4 py-2.5 text-center text-xs font-semibold tracking-wide text-fg-muted uppercase">
                    Hapus
                  </th>
                </tr>
              </thead>
              <tbody class="divide-y divide-line">
                <tr v-if="form.items.length === 0">
                  <td colspan="5" class="px-4 py-6 text-center text-sm text-fg-muted">
                    Belum ada obat yang dipilih. Gunakan pencarian obat di atas untuk menambahkan item.
                  </td>
                </tr>
                <tr v-for="(item, index) in form.items" :key="item.medicine_id">
                  <td class="min-w-44 px-4 py-3 align-top">
                    <div class="font-medium text-fg">{{ item.medicine_name }}</div>
                    <div v-if="item.medicine_unit" class="text-xs text-fg-muted">
                      Satuan: {{ item.medicine_unit }}
                    </div>
                  </td>

                  <td class="min-w-24 px-4 py-3 align-top">
                    <BaseInput
                      v-model.number="item.quantity"
                      type="number"
                      min="1"
                      step="1"
                      :aria-label="`Jumlah ${item.medicine_name}`"
                      :invalid="Boolean(errors[`items.${index}.quantity`])"
                      :disabled="saving"
                      class="text-center tabular-nums"
                      @input="handleItemInput(item, index, 'quantity')"
                    />
                    <p
                      v-if="errors[`items.${index}.quantity`]"
                      class="mt-1 text-xs text-danger-strong"
                    >
                      {{ errors[`items.${index}.quantity`] }}
                    </p>
                  </td>

                  <td class="min-w-36 px-4 py-3 text-right align-top">
                    <BaseInput
                      v-model.number="item.unit_price"
                      type="number"
                      min="0"
                      step="any"
                      placeholder="0"
                      :aria-label="`Harga satuan ${item.medicine_name}`"
                      :invalid="
                        Boolean(errors[`items.${index}.unit_price`]) ||
                        item.unit_price === null ||
                        item.unit_price === ''
                      "
                      :disabled="saving"
                      class="text-right tabular-nums"
                      @input="handleItemInput(item, index, 'unit_price')"
                    />
                    <div
                      v-if="item.unit_price !== null && item.unit_price !== undefined && item.unit_price !== ''"
                      class="mt-1 text-xs text-fg-muted tabular-nums"
                    >
                      {{ formatRupiah(item.unit_price) }}
                    </div>
                    <div v-else class="mt-1">
                      <BaseBadge tone="warning">Harga belum tersedia</BaseBadge>
                    </div>
                    <p
                      v-if="errors[`items.${index}.unit_price`]"
                      class="mt-1 text-xs text-danger-strong"
                    >
                      {{ errors[`items.${index}.unit_price`] }}
                    </p>
                  </td>

                  <td class="px-4 py-3 text-right align-top font-medium text-fg tabular-nums">
                    <div>{{ formatRupiah(item.subtotal) }}</div>
                    <div
                      v-if="item.quantity > 1 && item.unit_price"
                      class="mt-0.5 text-xs font-normal text-fg-muted"
                    >
                      {{ item.quantity }} × {{ formatRupiah(item.unit_price) }}
                    </div>
                  </td>

                  <td class="px-4 py-3 text-center align-top">
                    <BaseButton
                      variant="ghost"
                      size="icon"
                      :aria-label="`Hapus ${item.medicine_name}`"
                      title="Hapus obat dari paket"
                      :disabled="saving"
                      @click="removeItem(index)"
                    >
                      <template #icon>
                        <Trash2 class="size-4 text-danger-strong" aria-hidden="true" />
                      </template>
                    </BaseButton>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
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
