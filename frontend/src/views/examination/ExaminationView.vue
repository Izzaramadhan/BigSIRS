<script setup>
import { onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { X } from 'lucide-vue-next'
import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BasePageHeader from '@/components/ui/BasePageHeader.vue'
import { useToast } from '@/composables/core/useToast'
import { useExaminations } from '@/composables/examination/useExaminations'
import ExaminationDailyListCard from './components/ExaminationDailyListCard.vue'

const router = useRouter()
const toast = useToast()

const {
  items,
  meta,
  filters,
  sort,
  loading,
  loadError,
  updatingId,
  polyclinicOptions,
  loadPolyclinicOptions,
  fetchExaminations,
  setPage,
  setPerPage,
  setSort,
  applyFilters,
  resetFilters,
  startExamination,
} = useExaminations()

const activeAnnouncement = ref('')

onMounted(() => {
  loadPolyclinicOptions()
  fetchExaminations()
})

function handleUpdateFilter({ key, value }) {
  filters[key] = value
  if (key === 'polyclinic') {
    applyFilters({ polyclinic: value })
  }
}

function handleApplyFilters() {
  applyFilters({
    search: filters.search,
    customStartDate: filters.customStartDate,
    customEndDate: filters.customEndDate,
    polyclinic: filters.polyclinic,
  })
}

async function handleStartRme(row) {
  if (!row) return
  if (row.status === 'Menunggu') {
    const res = await startExamination(row.id)
    if (!res.ok) {
      if (!res.inFlight) toast.error(res.error || 'Gagal memulai pemeriksaan pasien.')
      return
    }
  }
  router.push(`/pemeriksaan/${row.visit_id || row.id}`)
}

function handleCallPatient(row) {
  if (!row) return
  activeAnnouncement.value = `Memanggil antrian ${row.queue_number} — ${row.patient_name} (${row.polyclinic}).`
  toast.success(`Pasien ${row.patient_name} (${row.queue_number}) dipanggil ke ${row.polyclinic}.`)
}
</script>

<template>
  <div class="space-y-6">
    <BasePageHeader
      title="Pemeriksaan Rawat Jalan"
      description="Antrian pasien rawat jalan dan akses cepat ke Rekam Medis Elektronik (RME)."
      :breadcrumbs="['Pelayanan Klinis', 'Pemeriksaan']"
    />

    <BaseAlert v-if="activeAnnouncement" tone="info">
      <span>{{ activeAnnouncement }}</span>
      <template #action>
        <BaseButton
          variant="ghost"
          size="sm"
          aria-label="Tutup pengumuman panggil pasien"
          @click="activeAnnouncement = ''"
        >
          <X class="size-4" aria-hidden="true" />
        </BaseButton>
      </template>
    </BaseAlert>

    <ExaminationDailyListCard
      :items="items"
      :meta="meta"
      :filters="filters"
      :sort-column="sort.column"
      :sort-direction="sort.direction"
      :polyclinic-options="polyclinicOptions"
      :loading="loading"
      :error="loadError"
      :updating-id="updatingId"
      @update-filter="handleUpdateFilter"
      @apply-filters="handleApplyFilters"
      @reset-filters="resetFilters"
      @page-change="setPage"
      @per-page-change="setPerPage"
      @sort="setSort"
      @start-rme="handleStartRme"
      @call-patient="handleCallPatient"
      @retry="fetchExaminations"
    />
  </div>
</template>
