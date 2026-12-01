<script setup>
import { computed, reactive, ref } from 'vue'
import { CheckSquare, ChevronDown, ChevronRight, FileText, Printer, X } from 'lucide-vue-next'
import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseEmptyState from '@/components/ui/BaseEmptyState.vue'
import { fieldControlClass } from '@/components/ui/fieldControlClass'
import { RESUME_DISPOSITION_OPTIONS } from '@/composables/examination/examination.helpers'
import ExaminationResumeClinicalAccordions from './ExaminationResumeClinicalAccordions.vue'

const props = defineProps({
  patient: {
    type: Object,
    required: true,
  },
  allergyNote: {
    type: String,
    default: '',
  },
  clinicalForm: {
    type: Object,
    required: true,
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
  procedures: {
    type: Array,
    default: () => [],
  },
  orders: {
    type: Object,
    required: true,
  },
  doctors: {
    type: Array,
    default: () => [],
  },
  paramedics: {
    type: Array,
    default: () => [],
  },
  saving: {
    type: Boolean,
    default: false,
  },
})

const emit = defineEmits(['update-resume', 'print-resume', 'complete-examination'])

const sectionsOpen = reactive({
  diagnosis: true,
  tindakan: true,
  order: true,
  alergi: true,
})

const doctorError = ref('')

const doctorOptions = computed(() => {
  const list = new Set(props.doctors)
  if (props.patient.doctor && props.patient.doctor !== '-' && props.patient.doctor !== '—') {
    list.add(props.patient.doctor)
  }
  if (props.clinicalForm.resume?.doctor) {
    list.add(props.clinicalForm.resume.doctor)
  }
  return Array.from(list)
})

function updateResume(key, value) {
  if (key === 'doctor') doctorError.value = ''
  emit('update-resume', { key, value })
}

function handleCompleteClick() {
  if (!props.clinicalForm.resume?.doctor) {
    doctorError.value = 'Dokter pemeriksa wajib dipilih.'
    return
  }
  doctorError.value = ''
  emit('complete-examination')
}
</script>

<template>
  <div class="space-y-4 text-sm">
    <div class="flex justify-center">
      <BaseButton variant="secondary" @click="emit('print-resume')">
        <Printer class="size-4" aria-hidden="true" />
        <span>Cetak Resume</span>
      </BaseButton>
    </div>

    <ExaminationResumeClinicalAccordions :patient="patient" :clinical-form="clinicalForm" />

    <section class="overflow-hidden rounded-xl border border-line bg-surface">
      <button
        type="button"
        class="flex w-full cursor-pointer items-center justify-between bg-canvas px-5 py-3 text-left text-xs font-bold tracking-wide text-fg"
        @click="sectionsOpen.diagnosis = !sectionsOpen.diagnosis"
      >
        <span>DIAGNOSIS &amp; PROSEDUR</span>
        <component :is="sectionsOpen.diagnosis ? ChevronDown : ChevronRight" class="size-4" aria-hidden="true" />
      </button>
      <div v-show="sectionsOpen.diagnosis" class="space-y-3 border-t border-line p-5">
        <div class="grid grid-cols-1 gap-3 md:grid-cols-2">
          <div><span class="font-semibold text-fg-muted">Diagnosis Kerja:</span> {{ diagnosisForm.working_diagnosis || '—' }}</div>
          <div><span class="font-semibold text-fg-muted">Diagnosis Akhir:</span> {{ diagnosisForm.final_diagnosis || '—' }}</div>
        </div>

        <BaseEmptyState v-if="diagnoses.length === 0 && icd9List.length === 0" :framed="false" :icon="FileText" title="Belum ada ICD-10 / ICD-9" description="Diagnosis dan kode prosedur akan tampil di sini." />
        <div v-else class="grid grid-cols-1 gap-4 md:grid-cols-2">
          <div class="overflow-x-auto rounded-lg border border-line">
            <table class="w-full border-collapse text-xs">
              <thead class="bg-canvas text-fg-muted">
                <tr>
                  <th class="border-b border-line px-3 py-2 text-left">ICD-10</th>
                  <th class="border-b border-line px-3 py-2 text-left">Nama</th>
                  <th class="border-b border-line px-3 py-2 text-left">Catatan</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-line">
                <tr v-if="diagnoses.length === 0"><td colspan="3" class="px-3 py-3 text-center text-fg-muted">Belum ada ICD-10</td></tr>
                <tr v-for="dx in diagnoses" v-else :key="dx.id">
                  <td class="px-3 py-2 font-mono font-bold">{{ dx.code }}</td>
                  <td class="px-3 py-2">{{ dx.name }}</td>
                  <td class="px-3 py-2 text-fg-muted">{{ dx.notes || dx.note || '—' }}</td>
                </tr>
              </tbody>
            </table>
          </div>
          <div class="overflow-x-auto rounded-lg border border-line">
            <table class="w-full border-collapse text-xs">
              <thead class="bg-canvas text-fg-muted">
                <tr>
                  <th class="border-b border-line px-3 py-2 text-left">ICD-9</th>
                  <th class="border-b border-line px-3 py-2 text-left">Prosedur</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-line">
                <tr v-if="icd9List.length === 0"><td colspan="2" class="px-3 py-3 text-center text-fg-muted">Belum ada ICD-9</td></tr>
                <tr v-for="proc in icd9List" v-else :key="proc.id">
                  <td class="px-3 py-2 font-mono font-bold">{{ proc.code }}</td>
                  <td class="px-3 py-2">{{ proc.name }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </section>

    <section class="overflow-hidden rounded-xl border border-line bg-surface">
      <button
        type="button"
        class="flex w-full cursor-pointer items-center justify-between bg-canvas px-5 py-3 text-left text-xs font-bold tracking-wide text-fg"
        @click="sectionsOpen.tindakan = !sectionsOpen.tindakan"
      >
        <span>TINDAKAN &amp; ORDER KLINIS</span>
        <component :is="sectionsOpen.tindakan ? ChevronDown : ChevronRight" class="size-4" aria-hidden="true" />
      </button>
      <div v-show="sectionsOpen.tindakan" class="grid grid-cols-1 gap-4 border-t border-line p-5 md:grid-cols-2">
        <div>
          <h4 class="mb-2 text-xs font-bold uppercase text-fg-muted">Tindakan Medis</h4>
          <p v-if="procedures.length === 0" class="text-xs text-fg-muted">Belum ada tindakan.</p>
          <ul v-else class="list-disc space-y-1 pl-4 text-xs text-fg">
            <li v-for="p in procedures" :key="p.id">{{ p.name }}</li>
          </ul>
        </div>
        <div>
          <h4 class="mb-2 text-xs font-bold uppercase text-fg-muted">Resep, Lab &amp; Radiologi</h4>
          <ul class="space-y-1 text-xs text-fg">
            <li v-for="rx in orders.pharmacy || []" :key="`rx-${rx.id}`">
              Obat: {{ rx.name || rx.medicine_name }} ({{ rx.qty || rx.quantity }} {{ rx.unit }})
            </li>
            <li v-for="lab in orders.lab || []" :key="`lab-${lab.id}`">
              Lab: {{ lab.item || lab.name }}
            </li>
            <li v-for="rad in orders.radiology || []" :key="`rad-${rad.id}`">
              Radiologi: {{ rad.item || rad.name }}
            </li>
            <li
              v-if="
                (orders.pharmacy || []).length === 0 &&
                (orders.lab || []).length === 0 &&
                (orders.radiology || []).length === 0
              "
              class="text-fg-muted"
            >
              Belum ada order klinis.
            </li>
          </ul>
        </div>
      </div>
    </section>

    <BaseAlert :tone="allergyNote ? 'danger' : 'info'">
      <strong>Alergi:</strong> {{ allergyNote || 'Tidak ada catatan alergi tersimpan.' }}
    </BaseAlert>

    <section class="overflow-hidden rounded-xl border border-line bg-surface p-5">
      <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
        <div>
          <label for="res-disposition" class="mb-1.5 block text-xs font-semibold text-fg">Penanganan Lanjutan</label>
          <select
            id="res-disposition"
            :value="clinicalForm.resume.disposition"
            :class="fieldControlClass()"
            @change="updateResume('disposition', $event.target.value)"
          >
            <option value="">--- Silahkan Pilih ---</option>
            <option v-for="opt in RESUME_DISPOSITION_OPTIONS" :key="opt.value" :value="opt.value">
              {{ opt.label }}
            </option>
          </select>
        </div>

        <div>
          <label for="res-doctor" class="mb-1.5 block text-xs font-semibold text-fg">
            Dokter <span class="text-danger">*</span>
          </label>
          <div class="flex gap-1.5">
            <select
              id="res-doctor"
              :value="clinicalForm.resume.doctor"
              :class="fieldControlClass({ invalid: Boolean(doctorError) })"
              @change="updateResume('doctor', $event.target.value)"
            >
              <option value="">--- Silahkan Pilih ---</option>
              <option v-for="doc in doctorOptions" :key="doc" :value="doc">{{ doc }}</option>
            </select>
            <BaseButton
              v-if="clinicalForm.resume.doctor"
              size="icon"
              variant="secondary"
              aria-label="Kosongkan Dokter"
              @click="updateResume('doctor', '')"
            >
              <X class="size-4" aria-hidden="true" />
            </BaseButton>
          </div>
          <p v-if="doctorError" class="mt-1 text-xs text-danger">{{ doctorError }}</p>
        </div>

        <div>
          <label for="res-paramedic" class="mb-1.5 block text-xs font-semibold text-fg">Paramedis</label>
          <select
            id="res-paramedic"
            :value="clinicalForm.resume.paramedic"
            :class="fieldControlClass()"
            @change="updateResume('paramedic', $event.target.value)"
          >
            <option value="">--- Silahkan Pilih ---</option>
            <option v-for="pm in paramedics" :key="pm" :value="pm">{{ pm }}</option>
          </select>
        </div>
      </div>

      <div class="mt-5 flex justify-center">
        <BaseButton variant="primary" :loading="saving" @click="handleCompleteClick">
          <CheckSquare class="size-4" aria-hidden="true" />
          <span>Selesai Pemeriksaan</span>
        </BaseButton>
      </div>
    </section>
  </div>
</template>
