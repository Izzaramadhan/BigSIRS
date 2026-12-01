<script setup>
import { computed } from 'vue'
import { Save, X } from 'lucide-vue-next'
import BaseBadge from '@/components/ui/BaseBadge.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseField from '@/components/ui/BaseField.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseTextarea from '@/components/ui/BaseTextarea.vue'
import { fieldControlClass } from '@/components/ui/fieldControlClass'

const props = defineProps({
  dokter: {
    type: Object,
    required: true,
  },
  vitals: {
    type: Object,
    required: true,
  },
  soap: {
    type: Object,
    required: true,
  },
  doctors: {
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

const emit = defineEmits(['update-clinical', 'save'])

function handleSave() {
  if (props.disabled || props.saving) return
  emit('save')
}

const doctorOptions = computed(() => {
  const list = new Set(props.doctors)
  if (props.dokter.dpjp) list.add(props.dokter.dpjp)
  return Array.from(list)
})

const computedBmi = computed(() => {
  const w = parseFloat(props.vitals.weight)
  const hCm = parseFloat(props.vitals.height)
  if (!w || !hCm || hCm <= 0) return ''
  const hM = hCm / 100
  return (w / (hM * hM)).toFixed(1)
})

function updateField(section, key, value) {
  const patch = { [key]: value }
  if (section === 'vitals' && (key === 'systole' || key === 'diastole')) {
    const sys = String(key === 'systole' ? value : props.vitals.systole || '').trim()
    const dia = String(key === 'diastole' ? value : props.vitals.diastole || '').trim()
    patch.blood_pressure = sys && dia ? `${sys}/${dia}` : sys || dia || ''
  }
  emit('update-clinical', { section, patch })
}
</script>

<template>
  <form class="space-y-5" @submit.prevent="handleSave">
    <section class="overflow-hidden rounded-xl border border-line bg-surface">
      <header class="flex flex-wrap items-center justify-between gap-2 border-b border-line bg-canvas px-5 py-3">
        <h3 class="text-sm font-bold tracking-wide text-fg">PEMERIKSAAN</h3>
        <BaseBadge tone="primary">Asesmen Awal Dokter</BaseBadge>
      </header>

      <div class="grid grid-cols-1 gap-6 p-5 lg:grid-cols-2">
        <div class="space-y-3">
          <BaseField id="dokter-date" v-slot="field" label="Tanggal">
            <BaseInput
              v-bind="field"
              type="date"
              :model-value="dokter.date"
              @update:model-value="updateField('dokter', 'date', $event)"
            />
          </BaseField>

          <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <BaseField id="dokter-sistole" v-slot="field" label="Sistole (mm Hg)">
              <BaseInput
                v-bind="field"
                :model-value="vitals.systole"
                placeholder="Sistole"
                @update:model-value="updateField('vitals', 'systole', $event)"
              />
            </BaseField>
            <BaseField id="dokter-diastole" v-slot="field" label="Diastole (mm Hg)">
              <BaseInput
                v-bind="field"
                :model-value="vitals.diastole"
                placeholder="Diastole"
                @update:model-value="updateField('vitals', 'diastole', $event)"
              />
            </BaseField>
            <BaseField id="dokter-nadi" v-slot="field" label="Nadi (x/mnt)">
              <BaseInput
                v-bind="field"
                :model-value="vitals.heart_rate"
                placeholder="Nadi"
                @update:model-value="updateField('vitals', 'heart_rate', $event)"
              />
            </BaseField>
            <BaseField id="dokter-pernafasan" v-slot="field" label="Pernafasan (x/mnt)">
              <BaseInput
                v-bind="field"
                :model-value="vitals.respiratory_rate"
                placeholder="Pernafasan"
                @update:model-value="updateField('vitals', 'respiratory_rate', $event)"
              />
            </BaseField>
            <BaseField id="dokter-spo2" v-slot="field" label="SPO2 (%)">
              <BaseInput
                v-bind="field"
                :model-value="vitals.spo2"
                placeholder="SPO2"
                @update:model-value="updateField('vitals', 'spo2', $event)"
              />
            </BaseField>
            <BaseField id="dokter-suhu" v-slot="field" label="Suhu (°C)">
              <BaseInput
                v-bind="field"
                :model-value="vitals.temperature"
                placeholder="Suhu"
                @update:model-value="updateField('vitals', 'temperature', $event)"
              />
            </BaseField>
            <BaseField id="dokter-bb" v-slot="field" label="Berat Badan (Kg)">
              <BaseInput
                v-bind="field"
                :model-value="vitals.weight"
                placeholder="Berat Badan"
                @update:model-value="updateField('vitals', 'weight', $event)"
              />
            </BaseField>
            <BaseField id="dokter-tb" v-slot="field" label="Tinggi Badan (Cm)">
              <BaseInput
                v-bind="field"
                :model-value="vitals.height"
                placeholder="Tinggi Badan"
                @update:model-value="updateField('vitals', 'height', $event)"
              />
            </BaseField>
          </div>

          <BaseField id="dokter-bmi" v-slot="field" label="BMI / IMT">
            <BaseInput v-bind="field" :model-value="computedBmi" readonly placeholder="Otomatis dari BB/TB" />
          </BaseField>
        </div>

        <div class="space-y-3">
          <BaseField id="dokter-time" v-slot="field" label="Jam">
            <BaseInput
              v-bind="field"
              type="time"
              :model-value="dokter.time"
              @update:model-value="updateField('dokter', 'time', $event)"
            />
          </BaseField>

          <BaseField id="dokter-keluhan" v-slot="field" label="Keluhan">
            <BaseTextarea
              v-bind="field"
              :rows="2"
              :model-value="dokter.chief_complaint"
              placeholder="Keluhan pasien"
              @update:model-value="updateField('dokter', 'chief_complaint', $event)"
            />
          </BaseField>

          <BaseField id="dokter-subjektif" v-slot="field" label="Subjektif">
            <BaseTextarea
              v-bind="field"
              :rows="2"
              :model-value="soap.subjective"
              placeholder="Pemeriksaan subjektif"
              @update:model-value="updateField('soap', 'subjective', $event)"
            />
          </BaseField>

          <BaseField id="dokter-objektif" v-slot="field" label="Objektif">
            <BaseTextarea
              v-bind="field"
              :rows="2"
              :model-value="soap.objective"
              placeholder="Pemeriksaan objektif"
              @update:model-value="updateField('soap', 'objective', $event)"
            />
          </BaseField>

          <BaseField id="dokter-assesmen" v-slot="field" label="Assesmen">
            <BaseTextarea
              v-bind="field"
              :rows="2"
              :model-value="soap.assessment"
              placeholder="Assesmen"
              @update:model-value="updateField('soap', 'assessment', $event)"
            />
          </BaseField>

          <BaseField id="dokter-planning" v-slot="field" label="Planning">
            <BaseTextarea
              v-bind="field"
              :rows="2"
              :model-value="soap.plan"
              placeholder="Planning"
              @update:model-value="updateField('soap', 'plan', $event)"
            />
          </BaseField>

          <BaseField id="dokter-instruksi-ppa" v-slot="field" label="Instruksi PPA">
            <BaseTextarea
              v-bind="field"
              :rows="2"
              :model-value="dokter.ppa_instruction"
              placeholder="Instruksi PPA"
              @update:model-value="updateField('dokter', 'ppa_instruction', $event)"
            />
          </BaseField>
        </div>
      </div>
    </section>

    <section class="overflow-hidden rounded-xl border border-line bg-surface">
      <header class="border-b border-line bg-canvas px-5 py-3">
        <h3 class="text-sm font-bold tracking-wide text-fg">DOKTER PENANGGUNG JAWAB</h3>
      </header>

      <div class="flex flex-wrap items-end gap-3 p-5">
        <div class="min-w-64 flex-1">
          <label for="dokter-dpjp" class="mb-1.5 block text-sm font-medium text-fg">DPJP</label>
          <select
            id="dokter-dpjp"
            :value="dokter.dpjp"
            :class="fieldControlClass()"
            @change="updateField('dokter', 'dpjp', $event.target.value)"
          >
            <option value="">== Pilih Dokter ==</option>
            <option v-for="doc in doctorOptions" :key="doc" :value="doc">{{ doc }}</option>
          </select>
        </div>

        <BaseButton
          v-if="dokter.dpjp"
          variant="secondary"
          aria-label="Kosongkan DPJP"
          @click="updateField('dokter', 'dpjp', '')"
        >
          <X class="size-4" aria-hidden="true" />
          <span>Kosongkan</span>
        </BaseButton>
      </div>
    </section>

    <div class="flex justify-center">
      <BaseButton type="button" variant="primary" :loading="saving" :disabled="disabled" @click="handleSave">
        <Save class="size-4" aria-hidden="true" />
        <span>Simpan Asesmen Dokter</span>
      </BaseButton>
    </div>
  </form>
</template>
