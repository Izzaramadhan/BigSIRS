<script setup>
import { UserRound } from 'lucide-vue-next'
import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseBadge from '@/components/ui/BaseBadge.vue'
import {
  formatBirthDateDMY,
  formatDetailedAgeLabel,
} from '@/composables/admission/admission.helpers'
import { formatGender } from '@/utils/patientFormatters'

defineProps({
  patient: {
    type: Object,
    default: () => null,
  },
  lastVisit: {
    type: Object,
    default: () => null,
  },
  unpaidBillingMessage: {
    type: String,
    default: '',
  },
  title: {
    type: String,
    default: 'DATA PASIEN',
  },
})
</script>

<template>
  <section class="overflow-hidden rounded-xl border border-line bg-surface">
    <header class="flex flex-wrap items-center justify-between gap-3 border-b border-line px-5 py-4">
      <div class="flex items-center gap-3">
        <div
          class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-primary-subtle text-primary-strong"
          aria-hidden="true"
        >
          <UserRound class="size-5" />
        </div>
        <div>
          <h2 class="text-base font-bold text-fg">{{ title }}</h2>
          <p class="text-xs text-fg-muted">
            Identitas pasien terdaftar dari basis data rekam medis
          </p>
        </div>
      </div>

      <BaseBadge v-if="patient?.medical_record_number" tone="primary">
        No. RM: {{ patient.medical_record_number }}
      </BaseBadge>
    </header>

    <div class="flex flex-col gap-4 p-5">
      <BaseAlert v-if="unpaidBillingMessage" tone="danger" class="unpaid-warning-banner">
        {{ unpaidBillingMessage }}
      </BaseAlert>

      <div v-if="patient" class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
        <div>
          <div class="text-xs font-medium text-fg-muted">Nama Pasien</div>
          <div class="mt-0.5 text-sm font-semibold text-fg">{{ patient.name || '—' }}</div>
        </div>

        <div>
          <div class="text-xs font-medium text-fg-muted">NIK / No. KTP</div>
          <div class="mt-0.5 font-mono text-sm text-fg">{{ patient.nik || '—' }}</div>
        </div>

        <div>
          <div class="text-xs font-medium text-fg-muted">Tanggal Lahir / Usia</div>
          <div class="mt-0.5 text-sm text-fg">
            {{ formatBirthDateDMY(patient.birth_date) }}
            <span v-if="patient.birth_date" class="text-xs text-fg-muted">
              ({{ formatDetailedAgeLabel(patient.birth_date) }})
            </span>
          </div>
        </div>

        <div>
          <div class="text-xs font-medium text-fg-muted">Jenis Kelamin</div>
          <div class="mt-0.5 text-sm text-fg">{{ formatGender(patient.gender) }}</div>
        </div>

        <div>
          <div class="text-xs font-medium text-fg-muted">No. Telepon / HP</div>
          <div class="mt-0.5 font-mono text-sm text-fg">{{ patient.phone || '—' }}</div>
        </div>

        <div>
          <div class="text-xs font-medium text-fg-muted">Alamat Domisili</div>
          <div class="mt-0.5 text-sm text-fg">{{ patient.address || '—' }}</div>
        </div>
      </div>

      <div
        v-if="lastVisit"
        class="rounded-lg border border-line bg-canvas px-4 py-3 text-xs text-fg-muted"
      >
        <span class="font-semibold text-fg">Kunjungan Terakhir:</span>
        {{ lastVisit.polyclinic || lastVisit.unit || '—' }}
        <span v-if="lastVisit.doctor"> • {{ lastVisit.doctor }}</span>
        <span v-if="lastVisit.case_type"> • {{ lastVisit.case_type }}</span>
        <span v-if="lastVisit.date || lastVisit.admission_date">
          ({{ formatBirthDateDMY(lastVisit.date || lastVisit.admission_date) }})
        </span>
      </div>
    </div>
  </section>
</template>
