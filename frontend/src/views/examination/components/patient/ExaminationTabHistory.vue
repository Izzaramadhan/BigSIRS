<script setup>
import { computed, ref } from 'vue'
import { FileClock } from 'lucide-vue-next'
import BaseBadge from '@/components/ui/BaseBadge.vue'
import BaseEmptyState from '@/components/ui/BaseEmptyState.vue'

const props = defineProps({
  visitHistory: {
    type: Array,
    default: () => [],
  },
})

const selectedHistoryId = ref(null)

const selectedVisit = computed(() => {
  if (!selectedHistoryId.value) return null
  return props.visitHistory.find((item) => item.id === selectedHistoryId.value) || null
})

function selectVisit(id) {
  selectedHistoryId.value = selectedHistoryId.value === id ? null : id
}

function formatUnits(item) {
  if (Array.isArray(item.units) && item.units.length > 0) return item.units
  return [item.polyclinic || 'Poli Umum']
}
</script>

<template>
  <div class="grid grid-cols-1 overflow-hidden rounded-xl border border-line bg-surface lg:grid-cols-12">
    <div
      aria-label="Daftar Riwayat Kunjungan Pasien"
      class="flex max-h-[540px] flex-col gap-1.5 overflow-y-auto border-b border-line p-3 lg:col-span-4 lg:border-r lg:border-b-0"
    >
      <BaseEmptyState
        v-if="visitHistory.length === 0"
        :framed="false"
        :icon="FileClock"
        title="Belum ada riwayat kunjungan."
        description="Riwayat kunjungan sebelumnya akan tampil di daftar ini."
      />

      <button
        v-for="item in visitHistory"
        v-else
        :key="item.id"
        type="button"
        class="flex w-full cursor-pointer flex-col gap-1 rounded-lg border px-3 py-2.5 text-left transition-colors"
        :class="
          selectedHistoryId === item.id
            ? 'border-primary/40 bg-primary-subtle'
            : 'border-transparent bg-transparent hover:border-line hover:bg-canvas'
        "
        @click="selectVisit(item.id)"
      >
        <span class="font-mono text-xs font-bold text-primary-strong">
          {{ item.visit_datetime || item.date || '—' }}
        </span>
        <span class="text-xs font-medium text-fg-muted">
          {{ formatUnits(item).map((u) => `(${u})`).join(' ') }}
        </span>
      </button>
    </div>

    <div class="p-5 lg:col-span-8">
      <div v-if="selectedVisit" class="space-y-4">
        <div class="flex flex-wrap items-start justify-between gap-3 border-b border-line pb-3">
          <div>
            <p class="font-mono text-xs text-fg-muted">
              {{ selectedVisit.visit_datetime || selectedVisit.date || '—' }}
            </p>
            <h3 class="mt-0.5 text-base font-bold text-fg">
              {{ formatUnits(selectedVisit).join(' / ') }}
            </h3>
          </div>
          <BaseBadge tone="primary">{{ selectedVisit.doctor || '—' }}</BaseBadge>
        </div>

        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
          <div class="rounded-lg border border-line bg-canvas p-3.5">
            <p class="text-xs font-bold uppercase tracking-wide text-fg-muted">S &bull; Subjektif</p>
            <p class="mt-1.5 text-sm text-fg">{{ selectedVisit.subjective || '—' }}</p>
          </div>
          <div class="rounded-lg border border-line bg-canvas p-3.5">
            <p class="text-xs font-bold uppercase tracking-wide text-fg-muted">
              O &bull; Objektif &amp; Tanda Vital
            </p>
            <p class="mt-1.5 text-sm text-fg">{{ selectedVisit.objective || '—' }}</p>
          </div>
          <div class="rounded-lg border border-line bg-canvas p-3.5">
            <p class="text-xs font-bold uppercase tracking-wide text-fg-muted">
              A &bull; Asesmen &amp; Diagnosis
            </p>
            <p class="mt-1.5 text-sm text-fg">
              <strong v-if="selectedVisit.diagnosis" class="block">
                {{ selectedVisit.diagnosis }}
              </strong>
              <span>{{ selectedVisit.assessment || '—' }}</span>
            </p>
          </div>
          <div class="rounded-lg border border-line bg-canvas p-3.5">
            <p class="text-xs font-bold uppercase tracking-wide text-fg-muted">
              P &bull; Tindakan &amp; Terapi
            </p>
            <div class="mt-1.5 space-y-1 text-sm text-fg">
              <p v-if="selectedVisit.procedures?.length">
                Tindakan:
                {{
                  selectedVisit.procedures
                    .map((p) => (typeof p === 'object' ? p.name || p.tindakan || '-' : p))
                    .join(', ')
                }}
              </p>
              <p v-if="selectedVisit.prescriptions?.length">
                Resep:
                {{
                  selectedVisit.prescriptions
                    .map((p) => (typeof p === 'object' ? p.name || p.medicine_name || '-' : p))
                    .join(', ')
                }}
              </p>
              <p>{{ selectedVisit.notes || '—' }}</p>
            </div>
          </div>
        </div>
      </div>

      <BaseEmptyState
        v-else
        :framed="false"
        :icon="FileClock"
        title="Pilih salah satu riwayat kunjungan"
        description="Klik salah satu waktu kunjungan di sisi kiri untuk menampilkan ringkasan catatan medisnya."
      />
    </div>
  </div>
</template>
