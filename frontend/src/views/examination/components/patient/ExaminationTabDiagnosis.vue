<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { ClipboardList, Save, Search, Settings, Trash2 } from 'lucide-vue-next'
import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseDataTable from '@/components/ui/BaseDataTable.vue'
import BaseEmptyState from '@/components/ui/BaseEmptyState.vue'
import BaseField from '@/components/ui/BaseField.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseTextarea from '@/components/ui/BaseTextarea.vue'
import { fieldControlClass } from '@/components/ui/fieldControlClass'

const props = defineProps({
  initialDiagnosis: {
    type: String,
    default: '',
  },
  diagnosisForm: {
    type: Object,
    required: true,
  },
  diagnoses: {
    type: Array,
    default: () => [],
  },
  icd9List: {
    type: Array,
    default: () => [],
  },
  icd10Catalog: {
    type: Array,
    default: () => [],
  },
  icd9Catalog: {
    type: Array,
    default: () => [],
  },
  saving: {
    type: Boolean,
    default: false,
  },
  disabled: {
    type: Boolean,
    default: false,
  },
})

const emit = defineEmits([
  'update-diagnosis-form',
  'add-diagnosis',
  'update-diagnosis-row',
  'remove-diagnosis',
  'add-icd9',
  'update-icd9-row',
  'remove-icd9',
  'save-diagnosis',
])

const icd10Query = ref('')
const icd9Query = ref('')
const showIcd10Dropdown = ref(false)
const showIcd9Dropdown = ref(false)
const icd10BoxRef = ref(null)
const icd9BoxRef = ref(null)

const ICD10_COLUMNS = [
  { key: 'code', label: 'ICD', class: 'font-mono font-bold' },
  { key: 'name', label: 'Nama' },
  { key: 'notes', label: 'Catatan' },
  { key: 'case_type', label: 'Kasus' },
  { key: 'type', label: 'Jenis' },
  { key: 'category', label: 'Kategori' },
  { key: 'actions', label: 'Aksi', align: 'center', class: 'w-20' },
]

const ICD9_COLUMNS = [
  { key: 'code', label: 'ICD-9', class: 'font-mono font-bold' },
  { key: 'name', label: 'Nama Prosedur / Tindakan' },
  { key: 'note', label: 'Catatan' },
  { key: 'actions', label: 'Aksi', align: 'center', class: 'w-20' },
]

const filteredIcd10 = computed(() => {
  const q = icd10Query.value.trim().toLowerCase()
  if (!q) return props.icd10Catalog
  return props.icd10Catalog.filter(
    (item) => item.code.toLowerCase().includes(q) || item.name.toLowerCase().includes(q),
  )
})

const filteredIcd9 = computed(() => {
  const q = icd9Query.value.trim().toLowerCase()
  if (!q) return props.icd9Catalog
  return props.icd9Catalog.filter(
    (item) => item.code.toLowerCase().includes(q) || item.name.toLowerCase().includes(q),
  )
})

function pickIcd10(item) {
  if (props.disabled || props.saving) return
  emit('add-diagnosis', {
    id: `DX-${Date.now()}-${Math.random().toString(36).slice(2, 6)}`,
    diagnosis_id: item.diagnosis_id ?? item.id_diagnosa ?? item.id ?? null,
    id_diagnosa: item.id_diagnosa ?? item.id ?? null,
    code: item.code,
    name: item.name,
    note: '',
    notes: '',
    case_type: 'Kasus Baru',
    type: props.diagnoses.length === 0 ? 'Utama' : 'Sekunder',
    category: 'Diagnosis Kerja',
  })
  icd10Query.value = ''
  showIcd10Dropdown.value = false
}

function pickIcd9(item) {
  emit('add-icd9', {
    id: `ICD9-${Date.now()}-${Math.random().toString(36).slice(2, 6)}`,
    icd9_id: item.icd9_id ?? item.id ?? null,
    code: item.code,
    name: item.name,
    note: '',
  })
  icd9Query.value = ''
  showIcd9Dropdown.value = false
}

function handleDocumentClick(e) {
  if (icd10BoxRef.value && !icd10BoxRef.value.contains(e.target)) showIcd10Dropdown.value = false
  if (icd9BoxRef.value && !icd9BoxRef.value.contains(e.target)) showIcd9Dropdown.value = false
}

onMounted(() => document.addEventListener('click', handleDocumentClick))
onBeforeUnmount(() => document.removeEventListener('click', handleDocumentClick))
</script>

<template>
  <form class="space-y-5" @submit.prevent="!disabled && !saving && emit('save-diagnosis')">
    <section class="overflow-hidden rounded-xl border border-line bg-surface">
      <header class="border-b border-line bg-canvas px-5 py-3">
        <h3 class="text-sm font-bold tracking-wide text-fg">DIAGNOSIS</h3>
      </header>

      <div class="space-y-4 p-5">
        <BaseAlert v-if="initialDiagnosis && initialDiagnosis !== '—'" tone="info">
          <span><strong>Diagnosis Awal:</strong> {{ initialDiagnosis }}</span>
        </BaseAlert>

        <div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
          <BaseField id="dx-working-diagnosis" v-slot="field" label="Diagnosis Kerja">
            <BaseTextarea
              v-bind="field"
              :rows="2"
              :model-value="diagnosisForm.working_diagnosis"
              placeholder="Diagnosis kerja"
              @update:model-value="emit('update-diagnosis-form', { key: 'working_diagnosis', value: $event })"
            />
          </BaseField>

          <BaseField id="dx-final-diagnosis" v-slot="field" label="Diagnosis Akhir">
            <BaseTextarea
              v-bind="field"
              :rows="2"
              :model-value="diagnosisForm.final_diagnosis"
              placeholder="Diagnosis akhir (teks bebas)"
              @update:model-value="emit('update-diagnosis-form', { key: 'final_diagnosis', value: $event })"
            />
          </BaseField>

          <BaseField id="dx-procedure-narrative" v-slot="field" label="Narasi Tindakan">
            <BaseTextarea
              v-bind="field"
              :rows="2"
              :model-value="diagnosisForm.procedure_narrative"
              placeholder="Narasi tindakan"
              @update:model-value="emit('update-diagnosis-form', { key: 'procedure_narrative', value: $event })"
            />
          </BaseField>
        </div>
      </div>
    </section>

    <section class="rounded-xl border border-line bg-surface">
      <header class="flex items-center gap-2 border-b border-line bg-canvas px-5 py-3">
        <Settings class="size-4 text-primary" aria-hidden="true" />
        <h3 class="text-sm font-bold tracking-wide text-fg">FORM ICD-10</h3>
      </header>

      <div class="space-y-4 p-5">
        <div ref="icd10BoxRef" class="relative max-w-md">
          <div class="flex gap-2">
            <BaseInput
              id="cari-icd10"
              v-model="icd10Query"
              placeholder="Cari kode atau nama ICD-10..."
              aria-label="Cari ICD-10"
              @focus="showIcd10Dropdown = true"
              @input="showIcd10Dropdown = true"
              @keydown.enter.prevent="filteredIcd10.length > 0 && showIcd10Dropdown ? pickIcd10(filteredIcd10[0]) : (showIcd10Dropdown = true)"
            />
            <BaseButton
              variant="secondary"
              aria-label="Cari ICD-10"
              @click="showIcd10Dropdown = !showIcd10Dropdown"
            >
              <Search class="size-4" aria-hidden="true" />
            </BaseButton>
          </div>

          <div
            v-if="showIcd10Dropdown"
            class="absolute left-0 z-40 mt-1 max-h-60 w-full overflow-y-auto rounded-lg border border-line bg-surface p-1 shadow-lg"
          >
            <p v-if="filteredIcd10.length === 0" class="px-3 py-2 text-xs text-fg-muted">
              Kode ICD-10 tidak ditemukan.
            </p>
            <button
              v-for="item in filteredIcd10"
              v-else
              :key="item.code"
              type="button"
              class="flex w-full items-center gap-2 rounded-md px-3 py-2 text-left text-xs hover:bg-canvas"
              @click="pickIcd10(item)"
            >
              <span class="rounded bg-primary-subtle px-1.5 py-0.5 font-mono font-bold text-primary-strong">
                {{ item.code }}
              </span>
              <span class="text-fg">{{ item.name }}</span>
            </button>
          </div>
        </div>

        <BaseDataTable
          size="sm"
          :columns="ICD10_COLUMNS"
          :rows="diagnoses"
          caption="Daftar diagnosis ICD-10"
        >
          <template #empty>
            <p class="px-4 py-6 text-center text-sm text-fg-muted">Belum ada diagnosis ICD-10 dipilih.</p>
          </template>
          <template #cell-notes="{ row }">
            <BaseInput
              :model-value="row.notes ?? row.note ?? ''"
              placeholder="Catatan diagnosis..."
              @update:model-value="emit('update-diagnosis-row', { id: row.id, patch: { note: $event, notes: $event } })"
            />
          </template>
          <template #cell-case_type="{ row }">
            <select :value="row.case_type || 'Kasus Baru'" :class="fieldControlClass()" @change="emit('update-diagnosis-row', { id: row.id, patch: { case_type: $event.target.value } })">
              <option value="Kasus Baru">Kasus Baru</option>
              <option value="Kasus Lama">Kasus Lama</option>
            </select>
          </template>
          <template #cell-type="{ row }">
            <select :value="row.type || 'Utama'" :class="fieldControlClass()" @change="emit('update-diagnosis-row', { id: row.id, patch: { type: $event.target.value } })">
              <option value="Utama">Utama</option>
              <option value="Sekunder">Sekunder</option>
            </select>
          </template>
          <template #cell-category="{ row }">
            <select :value="row.category || 'Diagnosis Kerja'" :class="fieldControlClass()" @change="emit('update-diagnosis-row', { id: row.id, patch: { category: $event.target.value } })">
              <option value="Diagnosis Kerja">Diagnosis Kerja</option>
              <option value="Diagnosis Akhir">Diagnosis Akhir</option>
            </select>
          </template>
          <template #cell-actions="{ row }">
            <BaseButton size="icon" variant="ghost-danger" aria-label="Hapus diagnosis" :disabled="disabled || saving" @click="emit('remove-diagnosis', row.id)">
              <Trash2 class="size-4" aria-hidden="true" />
            </BaseButton>
          </template>
        </BaseDataTable>
      </div>
    </section>

    <section class="rounded-xl border border-line bg-surface">
      <header class="flex items-center gap-2 border-b border-line bg-canvas px-5 py-3">
        <Settings class="size-4 text-primary" aria-hidden="true" />
        <h3 class="text-sm font-bold tracking-wide text-fg">FORM ICD-9</h3>
      </header>

      <div class="space-y-4 p-5">
        <div ref="icd9BoxRef" class="relative max-w-md">
          <div class="flex gap-2">
            <BaseInput
              id="cari-icd9"
              v-model="icd9Query"
              placeholder="Cari kode atau prosedur ICD-9..."
              aria-label="Cari ICD-9"
              @focus="showIcd9Dropdown = true"
              @input="showIcd9Dropdown = true"
              @keydown.enter.prevent="filteredIcd9.length > 0 && showIcd9Dropdown ? pickIcd9(filteredIcd9[0]) : (showIcd9Dropdown = true)"
            />
            <BaseButton variant="secondary" aria-label="Cari ICD-9" @click="showIcd9Dropdown = !showIcd9Dropdown">
              <Search class="size-4" aria-hidden="true" />
            </BaseButton>
          </div>

          <div
            v-if="showIcd9Dropdown"
            class="absolute left-0 z-40 mt-1 max-h-60 w-full overflow-y-auto rounded-lg border border-line bg-surface p-1 shadow-lg"
          >
            <p v-if="filteredIcd9.length === 0" class="px-3 py-2 text-xs text-fg-muted">Kode ICD-9 tidak ditemukan.</p>
            <button
              v-for="item in filteredIcd9"
              v-else
              :key="item.code"
              type="button"
              class="flex w-full items-center gap-2 rounded-md px-3 py-2 text-left text-xs hover:bg-canvas"
              @click="pickIcd9(item)"
            >
              <span class="rounded bg-primary-subtle px-1.5 py-0.5 font-mono font-bold text-primary-strong">
                {{ item.code }}
              </span>
              <span class="text-fg">{{ item.name }}</span>
            </button>
          </div>
        </div>

        <BaseDataTable
          size="sm"
          :columns="ICD9_COLUMNS"
          :rows="icd9List"
          caption="Daftar prosedur ICD-9"
        >
          <template #empty>
            <BaseEmptyState
              :framed="false"
              :icon="ClipboardList"
              title="Belum ada prosedur ICD-9"
              description="Cari dan pilih kode prosedur ICD-9 pada kolom di atas jika diperlukan."
            />
          </template>
          <template #cell-note="{ row }">
            <BaseInput
              :model-value="row.note || ''"
              placeholder="Catatan prosedur..."
              @update:model-value="emit('update-icd9-row', { id: row.id, patch: { note: $event } })"
            />
          </template>
          <template #cell-actions="{ row }">
            <BaseButton size="icon" variant="ghost-danger" aria-label="Hapus ICD-9" @click="emit('remove-icd9', row.id)">
              <Trash2 class="size-4" aria-hidden="true" />
            </BaseButton>
          </template>
        </BaseDataTable>
      </div>
    </section>

    <div class="flex justify-center">
      <BaseButton type="button" variant="primary" :loading="saving" :disabled="disabled" @click="emit('save-diagnosis')">
        <Save class="size-4" aria-hidden="true" />
        <span>Simpan Diagnosis</span>
      </BaseButton>
    </div>
  </form>
</template>
