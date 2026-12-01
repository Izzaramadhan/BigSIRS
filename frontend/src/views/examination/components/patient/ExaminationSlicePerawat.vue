<script setup>
import { ref } from 'vue'
import { Save, Upload, X } from 'lucide-vue-next'
import BaseBadge from '@/components/ui/BaseBadge.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseField from '@/components/ui/BaseField.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseTextarea from '@/components/ui/BaseTextarea.vue'
import ClinicalSelect from './ClinicalSelect.vue'

const props = defineProps({
  patient: {
    type: Object,
    required: true,
  },
  vitals: {
    type: Object,
    required: true,
  },
  nursing: {
    type: Object,
    required: true,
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

function handleSave() {
  if (props.disabled || props.saving) return
  emit('save')
}

const fileInputRef = ref(null)

const BLOOD_TYPES = ['A', 'B', 'AB', 'O', '- (Belum Tahu)']
const SMOKING_OPTIONS = ['Tidak', 'Ya', 'Mantan Perokok']
const GENERAL_CONDITION_OPTIONS = ['Compos mentis', 'Apatis', 'Somnolen', 'Sopor', 'Koma']

function updateField(section, key, value) {
  const patch = { [key]: value }
  if (section === 'vitals' && (key === 'systole' || key === 'diastole')) {
    const sys = String(key === 'systole' ? value : props.vitals.systole || '').trim()
    const dia = String(key === 'diastole' ? value : props.vitals.diastole || '').trim()
    patch.blood_pressure = sys && dia ? `${sys}/${dia}` : sys || dia || ''
  }
  emit('update-clinical', { section, patch })
}

function handleFileChange(event) {
  const file = event.target?.files?.[0]
  updateField('nursing', 'external_file_name', file ? file.name : '')
}

function clearFile() {
  updateField('nursing', 'external_file_name', '')
  if (fileInputRef.value) fileInputRef.value.value = ''
}
</script>

<template>
  <form class="space-y-5" @submit.prevent="handleSave">
    <section class="overflow-hidden rounded-xl border border-line bg-surface">
      <header class="flex flex-wrap items-center justify-between gap-2 border-b border-line bg-canvas px-5 py-3">
        <h3 class="text-sm font-bold tracking-wide text-fg">TEKANAN DARAH &amp; VITAL SIGN</h3>
        <BaseBadge tone="primary">Asesmen Awal Perawat</BaseBadge>
      </header>

      <div class="space-y-4 p-5">
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:max-w-md">
          <BaseField id="nurse-sistole" v-slot="field" label="Sistole (mmHg)">
            <BaseInput
              v-bind="field"
              :model-value="vitals.systole"
              placeholder="Sistole"
              @update:model-value="updateField('vitals', 'systole', $event)"
            />
          </BaseField>
          <BaseField id="nurse-diastole" v-slot="field" label="Diastole (mmHg)">
            <BaseInput
              v-bind="field"
              :model-value="vitals.diastole"
              placeholder="Diastole"
              @update:model-value="updateField('vitals', 'diastole', $event)"
            />
          </BaseField>
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
          <BaseField id="nurse-nadi" v-slot="field" label="Nadi (x/mnt)">
            <BaseInput
              v-bind="field"
              :model-value="vitals.heart_rate"
              @update:model-value="updateField('vitals', 'heart_rate', $event)"
            />
          </BaseField>
          <BaseField id="nurse-suhu" v-slot="field" label="Suhu (°C)">
            <BaseInput
              v-bind="field"
              :model-value="vitals.temperature"
              @update:model-value="updateField('vitals', 'temperature', $event)"
            />
          </BaseField>
          <BaseField id="nurse-spo2" v-slot="field" label="SPO2 (%)">
            <BaseInput
              v-bind="field"
              :model-value="vitals.spo2"
              @update:model-value="updateField('vitals', 'spo2', $event)"
            />
          </BaseField>
          <BaseField id="nurse-pernafasan" v-slot="field" label="Pernafasan (x/mnt)">
            <BaseInput
              v-bind="field"
              :model-value="vitals.respiratory_rate"
              @update:model-value="updateField('vitals', 'respiratory_rate', $event)"
            />
          </BaseField>
          <div class="flex flex-col gap-1.5">
            <label for="nurse-blood-type" class="text-sm font-medium text-fg">Golongan Darah</label>
            <ClinicalSelect
              id="nurse-blood-type"
              :model-value="patient.blood_type"
              :options="BLOOD_TYPES"
              @update:model-value="updateField('summary', 'blood_type', $event)"
            />
          </div>
        </div>
      </div>
    </section>

    <section class="overflow-hidden rounded-xl border border-line bg-surface">
      <header class="border-b border-line bg-canvas px-5 py-3">
        <h3 class="text-sm font-bold tracking-wide text-fg">ANTROPOMETRI</h3>
      </header>

      <div class="grid grid-cols-1 gap-4 p-5 sm:grid-cols-3">
        <BaseField id="nurse-bb" v-slot="field" label="Berat Badan (Kg)">
          <BaseInput
            v-bind="field"
            :model-value="vitals.weight"
            @update:model-value="updateField('vitals', 'weight', $event)"
          />
        </BaseField>
        <BaseField id="nurse-tb" v-slot="field" label="Tinggi Badan (Cm)">
          <BaseInput
            v-bind="field"
            :model-value="vitals.height"
            @update:model-value="updateField('vitals', 'height', $event)"
          />
        </BaseField>
        <BaseField id="nurse-waist" v-slot="field" label="Lingkar Pinggang (Cm)">
          <BaseInput
            v-bind="field"
            :model-value="vitals.waist_circumference"
            @update:model-value="updateField('vitals', 'waist_circumference', $event)"
          />
        </BaseField>
      </div>
    </section>

    <section class="overflow-hidden rounded-xl border border-line bg-surface">
      <header class="border-b border-line bg-canvas px-5 py-3">
        <h3 class="text-sm font-bold tracking-wide text-fg">PEMERIKSAAN AWAL</h3>
      </header>

      <div class="grid grid-cols-1 gap-4 p-5 md:grid-cols-2">
        <BaseField id="nurse-complaint" v-slot="field" label="Keluhan Utama">
          <BaseTextarea
            v-bind="field"
            :rows="2"
            :model-value="nursing.chief_complaint"
            placeholder="Tuliskan keluhan utama saat datang..."
            @update:model-value="updateField('nursing', 'chief_complaint', $event)"
          />
        </BaseField>

        <div class="flex flex-col gap-1.5">
          <label for="nurse-smoking" class="text-sm font-medium text-fg">Status Merokok</label>
          <ClinicalSelect
            id="nurse-smoking"
            :model-value="nursing.smoking"
            :options="SMOKING_OPTIONS"
            @update:model-value="updateField('nursing', 'smoking', $event)"
          />
        </div>

        <div class="flex flex-col gap-1.5">
          <label for="nurse-general" class="text-sm font-medium text-fg">Keadaan Umum</label>
          <ClinicalSelect
            id="nurse-general"
            :model-value="nursing.general_condition"
            :options="GENERAL_CONDITION_OPTIONS"
            @update:model-value="updateField('nursing', 'general_condition', $event)"
          />
        </div>

        <BaseField id="nurse-physical-exam" v-slot="field" label="Pemeriksaan Fisik">
          <BaseTextarea
            v-bind="field"
            :rows="2"
            :model-value="nursing.physical_exam_note"
            @update:model-value="updateField('nursing', 'physical_exam_note', $event)"
          />
        </BaseField>

        <div class="md:col-span-2">
          <BaseField id="nurse-advice" v-slot="field" label="Advice / Edukasi Awal">
            <BaseTextarea
              v-bind="field"
              :rows="2"
              :model-value="nursing.advice"
              @update:model-value="updateField('nursing', 'advice', $event)"
            />
          </BaseField>
        </div>
      </div>
    </section>

    <section class="overflow-hidden rounded-xl border border-line bg-surface">
      <header class="border-b border-line bg-canvas px-5 py-3">
        <h3 class="text-sm font-bold tracking-wide text-fg">PEMERIKSAAN EKSTERNAL</h3>
      </header>

      <div class="flex flex-wrap items-center gap-3 p-5">
        <input
          id="nurse-external-file"
          ref="fileInputRef"
          type="file"
          class="sr-only"
          @change="handleFileChange"
        />
        <label
          for="nurse-external-file"
          class="inline-flex h-10 cursor-pointer items-center gap-2 rounded-lg border border-line-strong bg-surface px-4 text-sm font-medium text-fg transition-colors hover:border-primary hover:text-primary"
        >
          <Upload class="size-4" aria-hidden="true" />
          <span>Pilih File</span>
        </label>
        <span class="text-sm text-fg-muted">
          {{ nursing.external_file_name || 'Tidak ada file yang dipilih' }}
        </span>
        <BaseButton
          v-if="nursing.external_file_name"
          variant="ghost-danger"
          size="sm"
          aria-label="Hapus file eksternal"
          @click="clearFile"
        >
          <X class="size-4" aria-hidden="true" />
        </BaseButton>
      </div>
    </section>

    <div class="flex justify-center">
      <BaseButton type="button" variant="primary" :loading="saving" :disabled="disabled" @click="handleSave">
        <Save class="size-4" aria-hidden="true" />
        <span>Simpan Asesmen Perawat</span>
      </BaseButton>
    </div>
  </form>
</template>
