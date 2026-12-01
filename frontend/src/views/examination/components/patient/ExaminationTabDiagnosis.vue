<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { ClipboardList, Save, Search, Settings, Trash2 } from 'lucide-vue-next'
import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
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
  <form class="space-y-5" @submit.prevent="emit('save-diagnosis')">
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

        <div class="overflow-x-auto rounded-lg border border-line">
          <table class="w-full border-collapse text-sm">
            <thead class="bg-canvas text-xs uppercase text-fg-muted">
              <tr>
                <th class="border-b border-line px-3 py-2.5 text-left">ICD</th>
                <th class="border-b border-line px-3 py-2.5 text-left">Nama</th>
                <th class="border-b border-line px-3 py-2.5 text-left">Catatan</th>
                <th class="border-b border-line px-3 py-2.5 text-left">Kasus</th>
                <th class="border-b border-line px-3 py-2.5 text-left">Jenis</th>
                <th class="border-b border-line px-3 py-2.5 text-left">Kategori</th>
                <th class="border-b border-line px-3 py-2.5 text-center">Aksi</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-line">
              <tr v-if="diagnoses.length === 0">
                <td colspan="7" class="px-4 py-6 text-center text-sm text-fg-muted">Belum ada diagnosis ICD-10 dipilih.</td>
              </tr>
              <tr v-for="dx in diagnoses" v-else :key="dx.id">
                <td class="px-3 py-2 font-mono font-bold text-fg">{{ dx.code }}</td>
                <td class="px-3 py-2 text-fg">{{ dx.name }}</td>
                <td class="px-3 py-2">
                  <BaseInput
                    :model-value="dx.notes ?? dx.note ?? ''"
                    placeholder="Catatan diagnosis..."
                    @update:model-value="emit('update-diagnosis-row', { id: dx.id, patch: { note: $event, notes: $event } })"
                  />
                </td>
                <td class="px-3 py-2">
                  <select :value="dx.case_type || 'Kasus Baru'" :class="fieldControlClass()" @change="emit('update-diagnosis-row', { id: dx.id, patch: { case_type: $event.target.value } })">
                    <option value="Kasus Baru">Kasus Baru</option>
                    <option value="Kasus Lama">Kasus Lama</option>
                  </select>
                </td>
                <td class="px-3 py-2">
                  <select :value="dx.type || 'Utama'" :class="fieldControlClass()" @change="emit('update-diagnosis-row', { id: dx.id, patch: { type: $event.target.value } })">
                    <option value="Utama">Utama</option>
                    <option value="Sekunder">Sekunder</option>
                  </select>
                </td>
                <td class="px-3 py-2">
                  <select :value="dx.category || 'Diagnosis Kerja'" :class="fieldControlClass()" @change="emit('update-diagnosis-row', { id: dx.id, patch: { category: $event.target.value } })">
                    <option value="Diagnosis Kerja">Diagnosis Kerja</option>
                    <option value="Diagnosis Akhir">Diagnosis Akhir</option>
                  </select>
                </td>
                <td class="px-3 py-2 text-center">
                  <BaseButton size="icon" variant="ghost-danger" aria-label="Hapus diagnosis" @click="emit('remove-diagnosis', dx.id)">
                    <Trash2 class="size-4" aria-hidden="true" />
                  </BaseButton>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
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

        <BaseEmptyState
          v-if="icd9List.length === 0"
          :framed="false"
          :icon="ClipboardList"
          title="Belum ada prosedur ICD-9"
          description="Cari dan pilih kode prosedur ICD-9 pada kolom di atas jika diperlukan."
        />

        <div v-else class="overflow-x-auto rounded-lg border border-line">
          <table class="w-full border-collapse text-sm">
            <thead class="bg-canvas text-xs uppercase text-fg-muted">
              <tr>
                <th class="border-b border-line px-3 py-2.5 text-left">ICD-9</th>
                <th class="border-b border-line px-3 py-2.5 text-left">Nama Prosedur / Tindakan</th>
                <th class="border-b border-line px-3 py-2.5 text-left">Catatan</th>
                <th class="border-b border-line px-3 py-2.5 text-center">Aksi</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-line">
              <tr v-for="proc in icd9List" :key="proc.id">
                <td class="px-3 py-2 font-mono font-bold text-fg">{{ proc.code }}</td>
                <td class="px-3 py-2 text-fg">{{ proc.name }}</td>
                <td class="px-3 py-2">
                  <BaseInput
                    :model-value="proc.note || ''"
                    placeholder="Catatan prosedur..."
                    @update:model-value="emit('update-icd9-row', { id: proc.id, patch: { note: $event } })"
                  />
                </td>
                <td class="px-3 py-2 text-center">
                  <BaseButton size="icon" variant="ghost-danger" aria-label="Hapus ICD-9" @click="emit('remove-icd9', proc.id)">
                    <Trash2 class="size-4" aria-hidden="true" />
                  </BaseButton>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </section>

    <div class="flex justify-center">
      <BaseButton type="button" variant="primary" :loading="saving" @click="emit('save-diagnosis')">
        <Save class="size-4" aria-hidden="true" />
        <span>Simpan Diagnosis</span>
      </BaseButton>
    </div>
  </form>
</template>
