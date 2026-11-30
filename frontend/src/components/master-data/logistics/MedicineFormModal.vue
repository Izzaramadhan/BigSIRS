<script setup>
import { computed, reactive, ref, useId, watch } from 'vue'
import SearchableSelect from '@/components/common/SearchableSelect.vue'
import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseField from '@/components/ui/BaseField.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseModal from '@/components/ui/BaseModal.vue'
import BaseTextarea from '@/components/ui/BaseTextarea.vue'
import { fieldControlClass } from '@/components/ui/fieldControlClass'
import { useToast } from '@/composables/core/useToast'
import lookupService from '@/services/core/lookup.service'
import genericMedicinesService from '@/services/master-data/genericMedicines.service'
import { normalizeApiError } from '@/utils/http-error'
import AddGenericDialog from './AddGenericDialog.vue'
import {
  createMedicineForm,
  getSafeMedicineErrorMessage,
  MEDICINE_CODE_MAX_LENGTH,
  MEDICINE_DESCRIPTION_MAX_LENGTH,
  MEDICINE_FUNCTION_MAX_LENGTH,
  MEDICINE_KFA_CODE_MAX_LENGTH,
  MEDICINE_NAME_MAX_LENGTH,
  mergeGenericOptions,
  toMedicinePayload,
  validateMedicineForm,
} from './medicine.helpers'

const props = defineProps({
  open: {
    type: Boolean,
    required: true,
  },
  /** null = mode tambah, object = mode edit. */
  medicine: {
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

const toast = useToast()
const formId = useId()
const form = reactive(createMedicineForm())
const clientErrors = ref({})
const serverFieldErrors = ref({})

const units = ref([])
const categories = ref([])
const classifications = ref([])
const routes = ref([])
const generics = ref([])

const loadingLookups = ref(false)
const loadingGenerics = ref(false)
const lookupError = ref('')
const genericError = ref('')

let latestLookupRequest = 0
let latestGenericSearchRequest = 0

const isEdit = computed(() => Boolean(props.medicine))

const errors = computed(() => ({
  ...serverFieldErrors.value,
  ...clientErrors.value,
}))

const selectFields = computed(() => [
  {
    key: 'medicine_unit_id',
    label: 'Satuan',
    placeholder: '-- Pilih Satuan Obat --',
    options: units.value,
  },
  {
    key: 'medicine_category_id',
    label: 'Kategori',
    placeholder: '-- Pilih Kategori Obat --',
    options: categories.value,
  },
  {
    key: 'medicine_classification_id',
    label: 'Golongan',
    placeholder: '-- Pilih Golongan Obat --',
    options: classifications.value,
  },
  {
    key: 'medicine_route_id',
    label: 'Jalur Masuk Obat',
    placeholder: '-- Pilih Jalur Masuk Obat --',
    options: routes.value,
  },
])

const addGenericDialog = reactive({
  open: false,
  initialName: '',
  saving: false,
  errorMessage: '',
})

function clearFieldError(field) {
  if (clientErrors.value[field]) {
    const next = { ...clientErrors.value }
    delete next[field]
    clientErrors.value = next
  }
  if (serverFieldErrors.value[field]) {
    const nextServer = { ...serverFieldErrors.value }
    delete nextServer[field]
    serverFieldErrors.value = nextServer
  }
}

async function fetchLookups(targetMedicine = props.medicine) {
  const requestId = ++latestLookupRequest
  loadingLookups.value = true
  lookupError.value = ''
  genericError.value = ''

  const genericParams = { search: '' }
  if (targetMedicine?.generic_medicine_id) {
    genericParams.ids = targetMedicine.generic_medicine_id
  }

  try {
    const [unitList, categoryList, classificationList, routeList, genericList] = await Promise.all([
      lookupService.getMedicineUnits(),
      lookupService.getMedicineCategories(),
      lookupService.getMedicineClassifications(),
      lookupService.getMedicineRoutes(),
      lookupService.getGenericMedicines(genericParams),
    ])

    if (requestId !== latestLookupRequest) return

    units.value = Array.isArray(unitList) ? unitList : []
    categories.value = Array.isArray(categoryList) ? categoryList : []
    classifications.value = Array.isArray(classificationList) ? classificationList : []
    routes.value = Array.isArray(routeList) ? routeList : []
    generics.value = mergeGenericOptions(
      genericList,
      targetMedicine?.generic,
      targetMedicine?.generic_medicine_id,
    )
  } catch (err) {
    if (requestId !== latestLookupRequest) return
    const normalized = normalizeApiError(err, 'Gagal memuat referensi obat.')
    lookupError.value = getSafeMedicineErrorMessage(normalized, 'Gagal memuat referensi obat.')
  } finally {
    if (requestId === latestLookupRequest) loadingLookups.value = false
  }
}

async function handleSearchGeneric(query) {
  const requestId = ++latestGenericSearchRequest
  loadingGenerics.value = true
  genericError.value = ''

  try {
    const list = await lookupService.getGenericMedicines({ search: query })
    if (requestId !== latestGenericSearchRequest) return

    const currentGeneric =
      generics.value.find((item) => String(item.id) === String(form.generic_medicine_id)) ||
      props.medicine?.generic ||
      null

    generics.value = mergeGenericOptions(list, currentGeneric, form.generic_medicine_id)
  } catch (err) {
    if (requestId !== latestGenericSearchRequest) return
    const normalized = normalizeApiError(err, 'Gagal memuat data generik.')
    genericError.value = getSafeMedicineErrorMessage(normalized, 'Gagal memuat data generik.')
  } finally {
    if (requestId === latestGenericSearchRequest) loadingGenerics.value = false
  }
}

function handleCreateGeneric(name) {
  addGenericDialog.initialName = name
  addGenericDialog.errorMessage = ''
  addGenericDialog.open = true
}

function handleCloseAddGeneric() {
  if (addGenericDialog.saving) return
  addGenericDialog.open = false
  addGenericDialog.errorMessage = ''
}

async function handleSubmitAddGeneric(name) {
  if (addGenericDialog.saving) return
  addGenericDialog.saving = true
  addGenericDialog.errorMessage = ''

  try {
    const res = await genericMedicinesService.createGenericMedicine({ name })
    const newGeneric = res?.data ?? res
    if (newGeneric?.id) {
      generics.value = mergeGenericOptions(generics.value, newGeneric, newGeneric.id)
      form.generic_medicine_id = String(newGeneric.id)
      clearFieldError('generic_medicine_id')
      addGenericDialog.open = false
      toast.success('Data generik berhasil ditambahkan.')
    }
  } catch (err) {
    const normalized = normalizeApiError(err, 'Gagal menambahkan data generik.')
    addGenericDialog.errorMessage =
      normalized.fieldErrors?.name ||
      getSafeMedicineErrorMessage(normalized, 'Gagal menambahkan data generik.')
  } finally {
    addGenericDialog.saving = false
  }
}

watch(
  [() => props.open, () => props.medicine],
  ([isOpen, targetMedicine]) => {
    clientErrors.value = {}
    serverFieldErrors.value = isOpen && props.serverErrors ? { ...props.serverErrors } : {}
    addGenericDialog.open = false
    addGenericDialog.errorMessage = ''

    if (!isOpen) {
      Object.assign(form, createMedicineForm(null))
      return
    }

    Object.assign(form, createMedicineForm(targetMedicine))
    generics.value = mergeGenericOptions(
      generics.value,
      targetMedicine?.generic,
      targetMedicine?.generic_medicine_id,
    )
    fetchLookups(targetMedicine)
  },
  { immediate: true },
)

watch(
  () => props.serverErrors,
  (nextErrors) => {
    serverFieldErrors.value = nextErrors ? { ...nextErrors } : {}
  },
  { immediate: true, deep: true },
)

for (const field of Object.keys(form)) {
  watch(
    () => form[field],
    () => clearFieldError(field),
  )
}

function handleSubmit() {
  if (props.saving) return
  clientErrors.value = validateMedicineForm(form)
  if (Object.keys(clientErrors.value).length > 0) return
  emit('submit', toMedicinePayload(form))
}
</script>

<template>
  <BaseModal
    :open="open"
    :title="isEdit ? 'Edit Obat' : 'Tambah Obat'"
    size="lg"
    :persistent="saving"
    @close="emit('close')"
  >
    <form :id="formId" class="flex flex-col gap-5" novalidate @submit.prevent="handleSubmit">
      <BaseAlert v-if="generalError" tone="danger">
        {{ generalError }}
      </BaseAlert>

      <BaseAlert v-if="lookupError" tone="warning">
        {{ lookupError }}
        <template #action>
          <BaseButton variant="ghost" size="sm" @click="fetchLookups(medicine)">
            Coba lagi
          </BaseButton>
        </template>
      </BaseAlert>

      <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <BaseField v-slot="field" label="Kode" :error="errors.code">
          <BaseInput
            v-bind="field"
            v-model="form.code"
            placeholder="Masukkan kode obat"
            :maxlength="MEDICINE_CODE_MAX_LENGTH"
            :disabled="saving"
          />
        </BaseField>

        <BaseField v-slot="field" label="Nama" required :error="errors.name">
          <BaseInput
            v-bind="field"
            v-model="form.name"
            placeholder="Masukkan nama obat"
            :maxlength="MEDICINE_NAME_MAX_LENGTH"
            :disabled="saving"
          />
        </BaseField>

        <BaseField v-slot="field" label="Kode KFA" :error="errors.kfa_code">
          <BaseInput
            v-bind="field"
            v-model="form.kfa_code"
            placeholder="Masukkan kode KFA"
            :maxlength="MEDICINE_KFA_CODE_MAX_LENGTH"
            :disabled="saving"
          />
        </BaseField>

        <BaseField v-slot="field" label="Fungsi Obat" :error="errors.function">
          <BaseInput
            v-bind="field"
            v-model="form.function"
            placeholder="Masukkan fungsi obat"
            :maxlength="MEDICINE_FUNCTION_MAX_LENGTH"
            :disabled="saving"
          />
        </BaseField>

        <BaseField
          v-for="selectField in selectFields"
          :key="selectField.key"
          v-slot="field"
          :label="selectField.label"
          :error="errors[selectField.key]"
        >
          <select
            :id="field.id"
            v-model="form[selectField.key]"
            :aria-invalid="field.invalid || undefined"
            :aria-describedby="field['aria-describedby']"
            :disabled="saving || loadingLookups"
            :class="fieldControlClass({ invalid: field.invalid })"
          >
            <option value="">{{ selectField.placeholder }}</option>
            <option
              v-for="option in selectField.options"
              :key="option.id"
              :value="String(option.id)"
            >
              {{ option.name }}
            </option>
          </select>
        </BaseField>

        <div class="sm:col-span-2">
          <BaseField v-slot="field" label="Generik" :error="errors.generic_medicine_id">
            <SearchableSelect
              :id="field.id"
              v-model="form.generic_medicine_id"
              :options="generics"
              placeholder="Cari atau tambahkan generik"
              search-placeholder="Cari generik..."
              empty-text="Data generik tidak ditemukan"
              :loading="loadingGenerics || loadingLookups"
              :error="genericError"
              :is-invalid="field.invalid"
              :aria-labelledby="field['aria-labelledby']"
              :aria-describedby="field['aria-describedby']"
              :disabled="saving"
              server-search
              clearable
              creatable
              @search="handleSearchGeneric"
              @create="handleCreateGeneric"
            />
          </BaseField>
        </div>

        <div class="sm:col-span-2">
          <BaseField v-slot="field" label="Deskripsi" :error="errors.description">
            <BaseTextarea
              v-bind="field"
              v-model="form.description"
              placeholder="Masukkan deskripsi obat"
              :rows="3"
              :maxlength="MEDICINE_DESCRIPTION_MAX_LENGTH"
              :disabled="saving"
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

  <AddGenericDialog
    :open="addGenericDialog.open"
    :initial-name="addGenericDialog.initialName"
    :saving="addGenericDialog.saving"
    :error-message="addGenericDialog.errorMessage"
    @close="handleCloseAddGeneric"
    @submit="handleSubmitAddGeneric"
  />
</template>
