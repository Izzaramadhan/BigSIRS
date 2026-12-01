<script setup>
import { computed, reactive } from 'vue'
import { ChevronDown, ChevronRight } from 'lucide-vue-next'

const props = defineProps({
  patient: {
    type: Object,
    required: true,
  },
  clinicalForm: {
    type: Object,
    required: true,
  },
})

const sectionsOpen = reactive({
  umum: true,
  vital: true,
  antropometri: true,
})

const parsedBloodPressure = computed(() => {
  const raw = String(props.clinicalForm.vitals?.blood_pressure || '').trim()
  const match = raw.match(/^(\d+)\s*\/\s*(\d+)$/)
  if (match) return { systole: match[1], diastole: match[2] }
  return { systole: raw || '—', diastole: '—' }
})

const physicalSummary = computed(() => {
  const phys = props.clinicalForm.physical || {}
  const parts = [phys.head_neck, phys.thorax, phys.abdomen, phys.extremities].filter(Boolean)
  return parts.length > 0 ? parts.join('; ') : '—'
})

const computedBmi = computed(() => {
  const w = parseFloat(props.clinicalForm.vitals?.weight)
  const hCm = parseFloat(props.clinicalForm.vitals?.height)
  if (!w || !hCm || hCm <= 0) return '—'
  const hM = hCm / 100
  const bmi = w / (hM * hM)
  let category = 'Normal'
  if (bmi < 18.5) category = 'Kurus'
  else if (bmi >= 25 && bmi < 30) category = 'Berlebih'
  else if (bmi >= 30) category = 'Obesitas'
  return `${bmi.toFixed(1)} kg/m² (${category})`
})
</script>

<template>
  <div class="space-y-3 text-sm">
    <section class="overflow-hidden rounded-xl border border-line bg-surface">
      <button
        type="button"
        class="flex w-full cursor-pointer items-center justify-between bg-canvas px-5 py-3 text-left text-xs font-bold tracking-wide text-fg"
        @click="sectionsOpen.umum = !sectionsOpen.umum"
      >
        <span>PEMERIKSAAN UMUM</span>
        <component :is="sectionsOpen.umum ? ChevronDown : ChevronRight" class="size-4" aria-hidden="true" />
      </button>
      <div v-show="sectionsOpen.umum" class="grid grid-cols-1 gap-3 border-t border-line p-5 md:grid-cols-2">
        <div>
          <span class="font-semibold text-fg-muted">Keluhan Utama:</span>
          <span class="ml-2 text-fg">
            {{ clinicalForm.nursing?.chief_complaint || clinicalForm.dokter?.chief_complaint || clinicalForm.soap?.subjective || clinicalForm.bidan?.chief_complaint || '—' }}
          </span>
        </div>
        <div>
          <span class="font-semibold text-fg-muted">Keadaan Umum:</span>
          <span class="ml-2 text-fg">
            {{ clinicalForm.nursing?.general_condition || clinicalForm.physical?.general || '—' }}
          </span>
        </div>
        <div>
          <span class="font-semibold text-fg-muted">Pemeriksaan Fisik:</span>
          <span class="ml-2 text-fg">{{ clinicalForm.nursing?.physical_exam_note || physicalSummary }}</span>
        </div>
        <div>
          <span class="font-semibold text-fg-muted">Advice:</span>
          <span class="ml-2 text-fg">
            {{ clinicalForm.nursing?.advice || clinicalForm.soap?.plan || clinicalForm.resume?.discharge_advice || '—' }}
          </span>
        </div>
        <div>
          <span class="font-semibold text-fg-muted">Merokok:</span>
          <span class="ml-2 text-fg">{{ clinicalForm.nursing?.smoking || '—' }}</span>
        </div>
      </div>
    </section>

    <section class="overflow-hidden rounded-xl border border-line bg-surface">
      <button
        type="button"
        class="flex w-full cursor-pointer items-center justify-between bg-canvas px-5 py-3 text-left text-xs font-bold tracking-wide text-fg"
        @click="sectionsOpen.vital = !sectionsOpen.vital"
      >
        <span>VITAL SIGN</span>
        <component :is="sectionsOpen.vital ? ChevronDown : ChevronRight" class="size-4" aria-hidden="true" />
      </button>
      <div v-show="sectionsOpen.vital" class="grid grid-cols-2 gap-3 border-t border-line p-5 sm:grid-cols-3 lg:grid-cols-6">
        <div>
          <span class="block text-xs font-semibold text-fg-muted">Sistole</span>
          <span class="font-mono text-fg">{{ parsedBloodPressure.systole }} mmHg</span>
        </div>
        <div>
          <span class="block text-xs font-semibold text-fg-muted">Diastole</span>
          <span class="font-mono text-fg">{{ parsedBloodPressure.diastole }} mmHg</span>
        </div>
        <div>
          <span class="block text-xs font-semibold text-fg-muted">Nadi</span>
          <span class="font-mono text-fg">{{ clinicalForm.vitals?.heart_rate || '—' }} x/mnt</span>
        </div>
        <div>
          <span class="block text-xs font-semibold text-fg-muted">SPO2</span>
          <span class="font-mono text-fg">{{ clinicalForm.vitals?.spo2 || '—' }} %</span>
        </div>
        <div>
          <span class="block text-xs font-semibold text-fg-muted">Pernafasan</span>
          <span class="font-mono text-fg">{{ clinicalForm.vitals?.respiratory_rate || '—' }} x/mnt</span>
        </div>
        <div>
          <span class="block text-xs font-semibold text-fg-muted">Suhu &amp; Gol. Darah</span>
          <span class="font-mono text-fg">
            {{ clinicalForm.vitals?.temperature || '—' }} °C &bull;
            {{ clinicalForm.resume?.blood_type || patient.blood_type || '—' }}
          </span>
        </div>
      </div>
    </section>

    <section class="overflow-hidden rounded-xl border border-line bg-surface">
      <button
        type="button"
        class="flex w-full cursor-pointer items-center justify-between bg-canvas px-5 py-3 text-left text-xs font-bold tracking-wide text-fg"
        @click="sectionsOpen.antropometri = !sectionsOpen.antropometri"
      >
        <span>ANTROPOMETRI</span>
        <component :is="sectionsOpen.antropometri ? ChevronDown : ChevronRight" class="size-4" aria-hidden="true" />
      </button>
      <div v-show="sectionsOpen.antropometri" class="grid grid-cols-1 gap-3 border-t border-line p-5 sm:grid-cols-3">
        <div>
          <span class="block text-xs font-semibold text-fg-muted">Berat Badan</span>
          <span class="font-mono text-fg">{{ clinicalForm.vitals?.weight || '—' }} Kg</span>
        </div>
        <div>
          <span class="block text-xs font-semibold text-fg-muted">Tinggi Badan</span>
          <span class="font-mono text-fg">{{ clinicalForm.vitals?.height || '—' }} Cm</span>
        </div>
        <div>
          <span class="block text-xs font-semibold text-fg-muted">BMI / IMT</span>
          <span class="font-mono text-fg">{{ computedBmi }}</span>
        </div>
      </div>
    </section>
  </div>
</template>
