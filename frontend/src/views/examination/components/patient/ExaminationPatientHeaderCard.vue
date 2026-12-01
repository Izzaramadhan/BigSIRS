<script setup>
import { computed } from 'vue'
import { UserRound } from 'lucide-vue-next'
import BaseBadge from '@/components/ui/BaseBadge.vue'
import {
  formatGuarantorLabel,
  formatTTL,
} from '@/composables/examination/examination.helpers'

const props = defineProps({
  patient: {
    type: Object,
    required: true,
  },
})

const statusTone = computed(() => {
  if (props.patient.status === 'Selesai') return 'success'
  if (props.patient.status === 'Dibatalkan') return 'danger'
  if (props.patient.status === 'Sedang Diperiksa') return 'primary'
  return 'warning'
})
</script>

<template>
  <section class="overflow-hidden rounded-xl border border-line bg-surface">
    <header class="flex flex-col gap-3 border-b border-line px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
      <div class="flex items-center gap-3">
        <div
          class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-primary-subtle text-primary-strong"
          aria-hidden="true"
        >
          <UserRound class="size-5" />
        </div>
        <div>
          <h2 class="text-base font-bold text-fg">DATA PASIEN</h2>
          <p class="text-xs text-fg-muted">
            {{ patient.polyclinic || '—' }} &bull; {{ patient.doctor || '—' }}
          </p>
        </div>
      </div>

      <div class="flex flex-wrap items-center gap-2">
        <BaseBadge tone="primary" size="md">
          No. Antrean: {{ patient.queue_number || '—' }}
        </BaseBadge>
        <BaseBadge :tone="statusTone" size="md">
          {{ patient.status || 'Menunggu' }}
        </BaseBadge>
      </div>
    </header>

    <div class="grid grid-cols-1 gap-x-8 gap-y-2.5 px-5 py-4 text-sm sm:grid-cols-2 lg:grid-cols-3">
      <div class="flex items-baseline gap-2">
        <span class="w-20 shrink-0 font-semibold text-fg-muted">No. RM</span>
        <span class="rounded bg-canvas px-2 py-0.5 font-mono text-xs font-bold text-fg">
          {{ patient.medical_record_number || '—' }}
        </span>
      </div>

      <div class="flex items-baseline gap-2">
        <span class="w-20 shrink-0 font-semibold text-fg-muted">Nama</span>
        <span class="font-semibold text-fg">
          {{ patient.patient_name || '—' }}
          <span v-if="patient.gender" class="text-xs font-normal text-fg-muted">
            ({{ patient.gender }})
          </span>
        </span>
      </div>

      <div class="flex items-baseline gap-2">
        <span class="w-20 shrink-0 font-semibold text-fg-muted">Jaminan</span>
        <span class="font-semibold text-fg">
          {{ formatGuarantorLabel(patient.guarantor || patient.guarantor_type) }}
        </span>
      </div>

      <div class="flex items-baseline gap-2">
        <span class="w-20 shrink-0 font-semibold text-fg-muted">TTL</span>
        <span class="text-fg">{{ formatTTL(patient.birth_place, patient.birth_date) }}</span>
      </div>

      <div class="flex items-baseline gap-2 sm:col-span-2">
        <span class="w-20 shrink-0 font-semibold text-fg-muted">Alamat</span>
        <span class="text-fg">{{ patient.address || '—' }}</span>
      </div>
    </div>
  </section>
</template>
