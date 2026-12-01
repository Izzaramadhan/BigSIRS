<script setup>
import { Calendar, CircleAlert, LoaderCircle, User } from 'lucide-vue-next'
import BaseBadge from '@/components/ui/BaseBadge.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseEmptyState from '@/components/ui/BaseEmptyState.vue'
import { formatDateTimeIndo } from '@/utils/patientFormatters'

defineProps({
  admissions: {
    type: Array,
    default: () => [],
  },
  loading: {
    type: Boolean,
    default: false,
  },
  error: {
    type: String,
    default: '',
  },
})

const emit = defineEmits(['retry'])

function visitTone(serviceStatus) {
  if (serviceStatus === 'Ya') return 'success'
  if (serviceStatus === 'Proses') return 'warning'
  return 'neutral'
}

function visitStatusLabel(visit) {
  if (visit.service_status_label) return visit.service_status_label
  if (visit.service_status === 'Ya') return 'Selesai'
  if (visit.service_status === 'Proses') return 'Proses'
  return 'Menunggu'
}
</script>

<template>
  <div id="tabpanel-riwayat" role="tabpanel" aria-labelledby="tab-riwayat" class="flex flex-col gap-4">
    <div v-if="loading" class="flex items-center justify-center gap-2 py-12 text-sm text-fg-muted">
      <LoaderCircle class="size-5 animate-spin text-primary" aria-hidden="true" />
      <span>Memuat riwayat kunjungan pasien...</span>
    </div>

    <BaseEmptyState
      v-else-if="error"
      framed
      tone="danger"
      :icon="CircleAlert"
      title="Gagal memuat riwayat kunjungan"
      :description="error"
    >
      <template #action>
        <BaseButton variant="secondary" @click="emit('retry')">Coba Lagi</BaseButton>
      </template>
    </BaseEmptyState>

    <BaseEmptyState
      v-else-if="admissions.length === 0"
      framed
      :icon="Calendar"
      title="Belum Ada Riwayat Kunjungan"
      description="Pasien ini belum pernah tercatat melakukan kunjungan atau admisi ke rumah sakit."
    />

    <div v-else class="flex flex-col gap-3">
      <article
        v-for="adm in admissions"
        :key="adm.id"
        class="rounded-xl border border-line bg-surface p-4"
      >
        <div class="flex flex-wrap items-start justify-between gap-3 border-b border-line pb-3">
          <div class="flex flex-col gap-1">
            <div class="flex items-center gap-2 text-sm font-bold text-fg">
              <Calendar class="size-4 text-primary-strong" aria-hidden="true" />
              <span>{{ formatDateTimeIndo(adm.admission_time) }}</span>
            </div>
            <span class="text-xs font-mono text-fg-muted">Admisi #{{ adm.id }}</span>
          </div>

          <div class="flex flex-wrap items-center gap-1.5">
            <BaseBadge :tone="adm.status === '2' ? 'neutral' : 'primary'">
              {{ adm.status_label || (adm.status === '2' ? 'Selesai' : 'Aktif') }}
            </BaseBadge>
            <BaseBadge v-if="adm.entry_mode" tone="neutral">
              {{ adm.entry_mode }}
            </BaseBadge>
            <BaseBadge tone="success">
              {{ adm.guarantor?.name || 'UMUM' }}
            </BaseBadge>
          </div>
        </div>

        <div v-if="adm.reason" class="mt-3 rounded-lg bg-canvas px-3 py-2 text-xs text-fg">
          <span class="font-medium text-fg-muted">Alasan / Keluhan:</span>
          <span class="ml-1">{{ adm.reason }}</span>
        </div>

        <div class="mt-3">
          <p class="mb-2 text-xs font-semibold text-fg-muted">
            Daftar Pelayanan &amp; Poliklinik ({{ adm.visits?.length || 0 }})
          </p>

          <p v-if="!adm.visits || adm.visits.length === 0" class="text-xs text-fg-muted">
            Belum ada pelayanan poliklinik terdaftar pada admisi ini.
          </p>

          <div v-else class="grid grid-cols-1 gap-2 sm:grid-cols-2">
            <div
              v-for="v in adm.visits"
              :key="v.id"
              class="flex flex-col gap-2 rounded-lg border border-line bg-canvas p-3 text-xs"
            >
              <div class="flex items-start justify-between gap-2">
                <span class="font-semibold text-fg">
                  {{ v.polyclinic?.name || 'Poliklinik Rawat Jalan' }}
                </span>
                <BaseBadge :tone="visitTone(v.service_status)">
                  {{ visitStatusLabel(v) }}
                </BaseBadge>
              </div>

              <div class="flex items-center gap-1.5 text-fg-muted">
                <User class="size-3.5 shrink-0" aria-hidden="true" />
                <span>{{ v.doctor?.name || 'Dokter DPJP belum dialokasikan' }}</span>
              </div>

              <div class="flex flex-wrap items-center justify-between gap-2 border-t border-line pt-2">
                <span v-if="v.case_type" class="text-fg-muted">Kasus: {{ v.case_type }}</span>
                <BaseBadge :tone="v.billing_status === 'sudah bayar' ? 'success' : 'warning'">
                  Billing: {{ v.billing_status || 'Belum Lunas' }}
                </BaseBadge>
              </div>
            </div>
          </div>
        </div>
      </article>
    </div>
  </div>
</template>
