<script setup>
import { computed, ref } from 'vue'
import { Save, Minus, Plus } from 'lucide-vue-next'
import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseBadge from '@/components/ui/BaseBadge.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseDataTable from '@/components/ui/BaseDataTable.vue'
import ClinicalSelect from './ClinicalSelect.vue'
import HaisLogDataTable from './HaisLogDataTable.vue'
import {
  CLINICAL_STATUS_OPTIONS,
  HAIS_MODULES_CONFIG,
  INFECTION_SIGN_OPTIONS,
  formatNowDMY,
  getNormalizedHaisSigns,
} from './hais.config'

const props = defineProps({
  hais: {
    type: Object,
    required: true,
  },
  surgeries: {
    type: Object,
    default: () => ({ requests: [] }),
  },
  canSave: {
    type: Boolean,
    default: false,
  },
  persisted: {
    type: Boolean,
    default: false,
  },
  saveError: {
    type: String,
    default: '',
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

const emit = defineEmits(['update-clinical', 'save'])

const statusLabel = computed(() => {
  if (!props.canSave) return 'Draf Sementara'
  return props.persisted ? 'Tersimpan di Server' : 'Draf Sementara'
})

function getModuleSignColumns(mod) {
  return [
    { key: 'no', label: 'No', align: 'center', class: 'w-14' },
    { key: 'label', label: mod.signColumnTitle || 'Tanda Klinis' },
    { key: 'action', label: 'Aksi', class: 'w-48' },
  ]
}

const infectionStatus = ref('Tidak ada')
const selectedInfectionSigns = ref([])
const openSectionId = ref(null)
const moduleErrors = ref({})
const moduleSignDrafts = ref(
  HAIS_MODULES_CONFIG.reduce((acc, mod) => {
    acc[mod.id] = getNormalizedHaisSigns(mod).map(() => '')
    return acc
  }, {}),
)

const latestSurgery = computed(() => {
  const list = Array.isArray(props.surgeries?.requests) ? props.surgeries.requests : []
  return list[list.length - 1] || null
})

function toggleInfectionSign(sign) {
  if (selectedInfectionSigns.value.includes(sign)) {
    selectedInfectionSigns.value = selectedInfectionSigns.value.filter((item) => item !== sign)
  } else {
    selectedInfectionSigns.value = [...selectedInfectionSigns.value, sign]
  }
}

function updateHaisLogs(nextLogs) {
  emit('update-clinical', { section: 'hais', patch: { logs: nextLogs } })
}

function updateModuleLogs(modId, nextList) {
  const currentModules = props.hais?.modules || {}
  emit('update-clinical', {
    section: 'hais',
    patch: { modules: { ...currentModules, [modId]: nextList } },
  })
}

function handleSaveMainInfection() {
  if (!props.canSave || props.disabled || props.saving) return
  const valueText =
    selectedInfectionSigns.value.length > 0
      ? `${infectionStatus.value} (${selectedInfectionSigns.value.join(', ')})`
      : infectionStatus.value

  const entry = {
    id: `HAIS-MAIN-${Date.now()}`,
    date: formatNowDMY(),
    variabel: 'Tanda Infeksi',
    value: valueText,
    finding_status: infectionStatus.value,
    signs: [...selectedInfectionSigns.value],
  }

  const nextLogs = [entry, ...(Array.isArray(props.hais?.logs) ? props.hais.logs : [])]
  updateHaisLogs(nextLogs)
  emit('save')
}

function handleSaveModule(mod) {
  if (!props.canSave || props.disabled || props.saving) return
  const selections = moduleSignDrafts.value[mod.id] || []
  const rows = getNormalizedHaisSigns(mod)
  const chosenEntries = rows
    .map((signRow, idx) => ({ signRow, value: selections[idx] }))
    .filter((entry) => entry.signRow.selectable && entry.value)

  if (chosenEntries.length === 0) {
    moduleErrors.value = {
      ...moduleErrors.value,
      [mod.id]: 'Pilih minimal satu status (Ya / Tidak) pada tabel tanda klinis.',
    }
    return
  }

  moduleErrors.value = { ...moduleErrors.value, [mod.id]: '' }
  const dateStr = formatNowDMY()
  const newRows = chosenEntries.map((item, idx) => ({
    id: `HAIS-${mod.id}-${Date.now()}-${idx}`,
    date: dateStr,
    variabel: item.signRow.variabelLabel || item.signRow.label,
    value: item.value,
  }))

  const existing = Array.isArray(props.hais?.modules?.[mod.id]) ? props.hais.modules[mod.id] : []
  updateModuleLogs(mod.id, [...newRows, ...existing])
  moduleSignDrafts.value[mod.id] = rows.map(() => '')
  emit('save')
}
</script>

<template>
  <div class="space-y-4">
    <section class="rounded-xl border border-line bg-surface">
      <header class="flex flex-wrap items-center justify-between gap-2 border-b border-line bg-canvas px-5 py-3">
        <h3 class="text-sm font-bold tracking-wide text-fg">MONITORING HAIS</h3>
        <BaseBadge :tone="canSave && persisted ? 'success' : 'warning'" role="status">
          {{ statusLabel }}
        </BaseBadge>
      </header>

      <div v-if="!canSave || saveError" class="px-5 pt-4">
        <BaseAlert v-if="!canSave" tone="warning">
          API penyimpanan Monitor HAIs ke server belum tersedia. Catatan hanya bersifat draf sementara dan belum tersimpan permanen jika halaman dimuat ulang.
        </BaseAlert>
        <BaseAlert v-else-if="saveError" tone="danger">{{ saveError }}</BaseAlert>
      </div>

      <div class="grid grid-cols-1 gap-6 p-5 lg:grid-cols-12">
        <div class="space-y-4 lg:col-span-5">
          <div class="grid grid-cols-3 gap-2 text-sm">
            <span class="font-semibold text-fg-muted">Tindakan Operasi</span>
            <span class="col-span-2 text-fg">{{ latestSurgery?.procedure_name || '—' }}</span>
          </div>
          <div class="grid grid-cols-3 gap-2 text-sm">
            <span class="font-semibold text-fg-muted">Tanggal Operasi</span>
            <span class="col-span-2 font-mono text-fg">
              {{ latestSurgery?.schedule || latestSurgery?.planned_date || '—' }}
            </span>
          </div>

          <div class="space-y-2 border-t border-line pt-3">
            <p class="text-sm font-semibold text-fg-muted">Tanda Infeksi</p>
            <div class="flex flex-wrap gap-4 text-sm text-fg">
              <label class="inline-flex cursor-pointer items-center gap-2">
                <input v-model="infectionStatus" type="radio" name="tanda-infeksi-status" value="Tidak ada" />
                <span>Tidak ada</span>
              </label>
              <label class="inline-flex cursor-pointer items-center gap-2">
                <input v-model="infectionStatus" type="radio" name="tanda-infeksi-status" value="Ada" />
                <span>Ada</span>
              </label>
            </div>

            <div class="space-y-1.5 pt-1">
              <label
                v-for="sign in INFECTION_SIGN_OPTIONS"
                :key="sign"
                class="flex cursor-pointer items-center gap-2 text-sm text-fg"
              >
                <input
                  type="checkbox"
                  :value="sign"
                  :checked="selectedInfectionSigns.includes(sign)"
                  @change="toggleInfectionSign(sign)"
                />
                <span>{{ sign }}</span>
              </label>
            </div>
          </div>

          <div class="pt-2">
            <BaseButton
              variant="primary"
              :loading="saving"
              :disabled="!canSave || disabled"
              :title="!canSave ? 'API simpan Monitor HAIs ke server belum tersedia' : 'Simpan Monitor HAIs ke server'"
              @click="handleSaveMainInfection"
            >
              <Save class="size-4" aria-hidden="true" />
              <span>Simpan Monitor HAIs</span>
            </BaseButton>
          </div>
        </div>

        <div class="lg:col-span-7">
          <HaisLogDataTable
            id-prefix="hais"
            :rows="hais.logs || []"
            @remove="(id) => updateHaisLogs((hais.logs || []).filter((r) => r.id !== id))"
          />
        </div>
      </div>
    </section>

    <div
      v-for="mod in HAIS_MODULES_CONFIG"
      :key="mod.id"
      :data-hais-module="mod.id"
      class="overflow-hidden rounded-xl border border-line bg-surface"
    >
      <button
        type="button"
        :aria-expanded="openSectionId === mod.id"
        class="flex w-full cursor-pointer items-center justify-between bg-canvas px-5 py-3 text-left text-xs font-bold tracking-wide text-fg transition-colors hover:bg-primary-subtle/50"
        @click="openSectionId = openSectionId === mod.id ? null : mod.id"
      >
        <span>{{ mod.title }}</span>
        <component :is="openSectionId === mod.id ? Minus : Plus" class="size-4 shrink-0" aria-hidden="true" />
      </button>

      <div v-if="openSectionId === mod.id" class="space-y-5 border-t border-line p-5">
        <HaisLogDataTable
          :id-prefix="`hais-${mod.id}`"
          :rows="hais.modules?.[mod.id] || []"
          @remove="(id) => updateModuleLogs(mod.id, (hais.modules?.[mod.id] || []).filter((r) => r.id !== id))"
        />

        <BaseDataTable
          size="sm"
          row-key="key"
          :hide-header="Boolean(mod.hideSignTableHeader)"
          :columns="getModuleSignColumns(mod)"
          :rows="getNormalizedHaisSigns(mod)"
          :caption="`Tanda klinis ${mod.title}`"
        >
          <template #cell-no="{ row }">
            <span class="font-mono text-xs text-fg-muted">{{ row.no }}</span>
          </template>
          <template #cell-label="{ row }">
            <span :class="row.isHeading ? 'font-bold text-primary-strong' : undefined">
              {{ row.label }}
            </span>
            <span v-if="row.subtitle" class="block text-xs text-fg-muted">
              {{ row.subtitle }}
            </span>
          </template>
          <template #cell-action="{ row, index }">
            <ClinicalSelect
              v-if="row.selectable"
              :id="`hais-${mod.id}-sign-${index}`"
              v-model="moduleSignDrafts[mod.id][index]"
              :options="CLINICAL_STATUS_OPTIONS"
              placeholder="-- Pilih Status --"
            />
            <span v-else-if="row.rightDescription" class="text-xs text-fg-muted">
              {{ row.rightDescription }}
            </span>
          </template>
        </BaseDataTable>

        <BaseAlert v-if="moduleErrors[mod.id]" tone="danger">
          <span>{{ moduleErrors[mod.id] }}</span>
        </BaseAlert>

        <div class="flex justify-end">
          <BaseButton
            variant="primary"
            :loading="saving"
            :disabled="!canSave || disabled"
            :title="!canSave ? 'API simpan Monitor HAIs ke server belum tersedia' : `Simpan ${mod.title}`"
            @click="handleSaveModule(mod)"
          >
            <Save class="size-4" aria-hidden="true" />
            <span>Simpan {{ mod.title }}</span>
          </BaseButton>
        </div>
      </div>
    </div>
  </div>
</template>
