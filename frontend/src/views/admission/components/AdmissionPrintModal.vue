<script setup>
import { computed } from 'vue'
import { Printer } from 'lucide-vue-next'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseModal from '@/components/ui/BaseModal.vue'
import {
  formatBirthDateUppercaseIndo,
  formatDetailedAgeLabel,
  formatPrintHeaderTimestamp,
  formatTracerDateTime,
} from '@/composables/admission/admission.helpers'

const props = defineProps({
  isOpen: {
    type: Boolean,
    required: true,
  },
  admission: {
    type: Object,
    default: () => null,
  },
  documentType: {
    type: String,
    default: 'No. Antrean',
  },
})

const emit = defineEmits(['close', 'confirm-print'])

const isTracer = computed(() =>
  String(props.documentType || '').toLowerCase().includes('tracer'),
)

const isLabel = computed(() =>
  String(props.documentType || '').toLowerCase().includes('label'),
)

const isGeneralConsent = computed(() => {
  const dt = String(props.documentType || '').toLowerCase()
  return dt.includes('consent') || dt.includes('persetujuan')
})

const modalTitle = computed(() => `Pratinjau Cetak ${props.documentType || 'Dokumen'}`)

const modalDescription = computed(() => {
  if (!props.admission) return 'Pratinjau dokumen cetak kunjungan.'
  return `${props.admission.patient_name || 'Pasien'} • No. RM ${props.admission.medical_record_number || '—'}`
})

const printHeaderDate = computed(() => formatPrintHeaderTimestamp())

const formattedAdmissionDateTime = computed(() => {
  if (!props.admission) return '—'
  const dateVal = props.admission.admission_date || props.admission.date
  const timeVal = props.admission.admission_time || props.admission.time
  return formatTracerDateTime(dateVal, timeVal)
})

const detailedAge = computed(() => {
  if (!props.admission) return '—'
  const birthDate = props.admission.birth_date || props.admission.rawPatient?.birth_date
  const refDate = props.admission.admission_date || props.admission.date || new Date()
  return formatDetailedAgeLabel(birthDate, refDate)
})

const formattedBirthDateUppercase = computed(() => {
  if (!props.admission) return '—'
  const b = props.admission.birth_date || props.admission.rawPatient?.birth_date
  return formatBirthDateUppercaseIndo(b)
})

function triggerPrint() {
  if (typeof window !== 'undefined' && typeof window.print === 'function') {
    window.print()
  }
  emit('confirm-print', {
    documentType: props.documentType,
    admission: props.admission,
  })
}
</script>

<template>
  <BaseModal
    :open="isOpen"
    :title="modalTitle"
    :description="modalDescription"
    :size="isGeneralConsent ? 'lg' : 'md'"
    printable
    @close="emit('close')"
  >
    <div class="rounded-lg border border-line bg-canvas p-4 print:border-0 print:bg-white print:p-0">
      <div class="rounded-md border border-line-strong bg-surface p-5 print:border-0 print:p-2">
        <div
          class="mb-4 flex items-center justify-between border-b border-line pb-2 text-xs text-fg-muted print:text-black"
        >
          <span>{{ printHeaderDate }}</span>
          <span class="font-medium">{{ documentType }}</span>
        </div>

        <!-- 1. Tracer Rekam Medis -->
        <div
          v-if="isTracer"
          class="mx-auto w-full max-w-md border-2 border-black bg-white text-black"
        >
          <div class="border-b-2 border-black px-4 py-2.5 text-center">
            <h3 class="text-base font-bold tracking-wide text-black">TRACER REKAM MEDIS</h3>
          </div>
          <div class="flex flex-col gap-1 px-5 py-4 text-center text-sm text-black">
            <div class="font-mono text-base font-bold">
              No. RM: {{ admission?.medical_record_number || '—' }}
            </div>
            <div>{{ formattedAdmissionDateTime }}</div>
            <div class="mt-1 text-base font-bold uppercase">
              {{ admission?.patient_name || '—' }}
            </div>
            <div>({{ detailedAge }})</div>
            <div class="mt-1 font-semibold">
              {{ admission?.polyclinic || '—' }}
            </div>
            <div v-if="admission?.doctor && admission.doctor !== '—'" class="text-xs">
              {{ admission.doctor }}
            </div>
          </div>
        </div>

        <!-- 2. Label Sticker Pasien -->
        <div
          v-else-if="isLabel"
          class="mx-auto flex w-full max-w-md flex-col gap-1.5 rounded-xl border-2 border-black bg-white px-6 py-4 text-sm text-black"
        >
          <div class="flex items-baseline font-semibold">
            <span class="w-24 shrink-0">No. RM</span>
            <span class="w-4 text-center">:</span>
            <span class="font-mono font-bold">{{ admission?.medical_record_number || '—' }}</span>
          </div>
          <div class="flex items-baseline font-semibold">
            <span class="w-24 shrink-0">Nama</span>
            <span class="w-4 text-center">:</span>
            <span class="font-bold uppercase">{{ admission?.patient_name || '—' }}</span>
          </div>
          <div class="flex items-baseline font-semibold">
            <span class="w-24 shrink-0">Tgl Lahir</span>
            <span class="w-4 text-center">:</span>
            <span>{{ formattedBirthDateUppercase }} ({{ detailedAge }})</span>
          </div>
          <div class="flex items-baseline font-semibold">
            <span class="w-24 shrink-0">Jenis Kel.</span>
            <span class="w-4 text-center">:</span>
            <span>{{ admission?.gender || '—' }}</span>
          </div>
          <div class="flex items-baseline font-semibold">
            <span class="w-24 shrink-0">Alamat</span>
            <span class="w-4 text-center">:</span>
            <span>{{ admission?.address || admission?.rawPatient?.address || '—' }}</span>
          </div>
        </div>

        <!-- 3. General Consent -->
        <div v-else-if="isGeneralConsent" class="flex flex-col gap-4 bg-white text-fg print:text-black">
          <div class="border-b-2 border-fg pb-3 text-center print:border-black">
            <div class="text-base font-bold text-fg print:text-black">RUMAH SAKIT SISFOMEDIKA</div>
            <div class="text-xs text-fg-muted">
              Sistem Informasi Manajemen Rumah Sakit • Pelayanan Terpadu
            </div>
          </div>

          <div class="text-center">
            <h3 class="text-sm font-bold text-fg uppercase print:text-black">
              PERSETUJUAN UMUM (GENERAL CONSENT)
            </h3>
            <p class="text-xs text-fg-muted">Informasi Hak &amp; Kewajiban Pasien Rawat Jalan</p>
          </div>

          <div class="flex flex-col gap-1.5 rounded-md border border-line bg-canvas p-3 text-xs">
            <div class="flex">
              <span class="w-40 shrink-0 text-fg-muted">No. Rekam Medis</span>
              <span class="w-4">:</span>
              <span class="font-mono font-semibold text-fg">
                {{ admission?.medical_record_number || '—' }}
              </span>
            </div>
            <div class="flex">
              <span class="w-40 shrink-0 text-fg-muted">Nama Pasien</span>
              <span class="w-4">:</span>
              <span class="font-semibold text-fg uppercase">
                {{ admission?.patient_name || '—' }}
              </span>
            </div>
            <div class="flex">
              <span class="w-40 shrink-0 text-fg-muted">Tanggal Lahir / Usia</span>
              <span class="w-4">:</span>
              <span class="text-fg">{{ formattedBirthDateUppercase }} ({{ detailedAge }})</span>
            </div>
            <div class="flex">
              <span class="w-40 shrink-0 text-fg-muted">Penjamin / Asuransi</span>
              <span class="w-4">:</span>
              <span class="text-fg">{{ admission?.guarantor_type || 'UMUM' }}</span>
            </div>
          </div>

          <div class="text-xs leading-relaxed text-fg">
            <p class="font-semibold">Dengan menandatangani dokumen ini, pasien/wali menyatakan:</p>
            <ol class="mt-1 list-decimal space-y-1 pl-5">
              <li>Menyetujui dilakukannya pemeriksaan, tindakan medis dasar, dan pelayanan penunjang sesuai standar rumah sakit.</li>
              <li>Memahami ketentuan pelepasan informasi medis kepada pihak penjamin atau otoritas kesehatan sesuai regulasi.</li>
              <li>Bertanggung jawab atas seluruh kewajiban administrasi sesuai status kepesertaan penjamin yang terdaftar.</li>
            </ol>
          </div>

          <div
            class="flex items-center justify-between rounded-md border border-success/30 bg-success-subtle px-3 py-2 text-xs text-success-strong"
          >
            <span class="rounded bg-success px-2.5 py-0.5 font-bold text-white">SIAP CETAK</span>
            <span>{{ printHeaderDate }}</span>
          </div>

          <div class="mt-4 grid grid-cols-2 gap-6 text-center text-xs text-fg">
            <div>
              <p>Pasien / Penanggung Jawab</p>
              <div class="h-14" />
              <div class="mx-auto w-44 border-t border-dotted border-line-strong pt-1 font-semibold">
                {{ admission?.patient_name || '( .............................. )' }}
              </div>
            </div>
            <div>
              <p>Petugas Pendaftaran / Admisi</p>
              <div class="h-14" />
              <div class="mx-auto w-44 border-t border-dotted border-line-strong pt-1 font-semibold">
                Petugas Admisi
              </div>
            </div>
          </div>
        </div>

        <!-- 4. Tiket No. Antrean -->
        <div v-else class="flex flex-col items-center gap-1.5 py-3 text-center">
          <div class="text-sm font-bold text-fg print:text-black">RUMAH SAKIT SISFOMEDIKA</div>
          <div class="text-xs text-fg-muted">Nomor Antrean Admisi Rawat Jalan</div>
          <div class="my-2 font-mono text-4xl font-extrabold text-primary-strong tabular-nums">
            {{ admission?.queue_number && admission.queue_number !== '—' ? admission.queue_number : 'A-001' }}
          </div>
          <div class="text-base font-bold text-fg">
            {{ admission?.polyclinic && admission.polyclinic !== '—' ? admission.polyclinic : 'Loket Pendaftaran' }}
          </div>
          <div class="text-sm text-fg-muted">
            {{ admission?.doctor && admission.doctor !== '—' ? admission.doctor : admission?.patient_name || '' }}
          </div>
          <div
            class="mt-3 flex w-full max-w-xs justify-between border-t border-dashed border-line-strong pt-3 font-mono text-xs text-fg-muted"
          >
            <span>RM: {{ admission?.medical_record_number || '—' }}</span>
            <span>{{ formattedAdmissionDateTime }}</span>
          </div>
          <p class="mt-2 text-xs italic text-fg-muted">
            Silakan menunggu panggilan di ruang tunggu poliklinik.
          </p>
        </div>
      </div>
    </div>

    <template #footer>
      <BaseButton variant="secondary" @click="emit('close')">Tutup</BaseButton>
      <BaseButton variant="primary" @click="triggerPrint">
        <template #icon><Printer class="size-4" aria-hidden="true" /></template>
        Cetak Sekarang
      </BaseButton>
    </template>
  </BaseModal>
</template>
