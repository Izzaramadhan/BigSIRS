<script setup>
import { computed } from 'vue'
import { List, Plus, SearchX, Volume2 } from 'lucide-vue-next'
import BaseBadge from '@/components/ui/BaseBadge.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseDataTable from '@/components/ui/BaseDataTable.vue'
import BaseListState from '@/components/ui/BaseListState.vue'
import BasePagination from '@/components/ui/BasePagination.vue'
import { fieldControlClass } from '@/components/ui/fieldControlClass'
import {
  EXAMINATION_PER_PAGE_OPTIONS,
  formatAdmissionDateShort,
  formatBirthDateDMY,
  formatGuarantorLabel,
} from '@/composables/examination/examination.helpers'
import ExaminationFiltersCard from './ExaminationFiltersCard.vue'

const props = defineProps({
  items: {
    type: Array,
    required: true,
  },
  meta: {
    type: Object,
    required: true,
  },
  filters: {
    type: Object,
    required: true,
  },
  sortColumn: {
    type: String,
    default: '',
  },
  sortDirection: {
    type: String,
    default: 'asc',
  },
  polyclinicOptions: {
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
  updatingId: {
    type: [Number, String],
    default: null,
  },
})

const emit = defineEmits([
  'update-filter',
  'apply-filters',
  'reset-filters',
  'page-change',
  'per-page-change',
  'sort',
  'start-rme',
  'call-patient',
  'retry',
])

const TABLE_COLUMNS = [
  { key: 'no', label: 'No.', align: 'center', class: 'w-14' },
  { key: 'antrian', label: 'No. Antrian', sortable: true, class: 'whitespace-nowrap' },
  { key: 'waktu', label: 'Waktu', sortable: true, class: 'whitespace-nowrap' },
  { key: 'nama', label: 'Pasien', sortable: true, class: 'min-w-64' },
  { key: 'klinik', label: 'Klinik', sortable: true, class: 'whitespace-nowrap' },
  { key: 'dokter', label: 'Dokter Pemeriksa', sortable: true, class: 'whitespace-nowrap' },
  { key: 'actions', label: 'Aksi', align: 'center', class: 'w-28' },
]

const hasActiveFilter = computed(
  () =>
    Boolean(String(props.filters.search || '').trim()) ||
    (props.filters.polyclinic && props.filters.polyclinic !== 'Semua Poliklinik'),
)

function statusTone(status) {
  if (status === 'Selesai') return 'success'
  if (status === 'Sedang Diperiksa') return 'primary'
  if (status === 'Dibatalkan') return 'danger'
  return 'warning'
}

function formatGenderText(gender) {
  if (gender === 'L') return 'Laki-Laki'
  if (gender === 'P') return 'Perempuan'
  return gender || '—'
}
</script>

<template>
  <section class="overflow-hidden rounded-xl border border-line bg-surface">
    <header class="flex flex-col gap-3 border-b border-line px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
      <div class="flex items-center gap-3">
        <div
          class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-primary-subtle text-primary-strong"
          aria-hidden="true"
        >
          <List class="size-5" />
        </div>
        <div>
          <div class="flex flex-wrap items-center gap-2">
            <h2 class="text-base font-bold text-fg">DAFTAR ANTRIAN PEMERIKSAAN</h2>
            <BaseBadge tone="primary">{{ meta.total }} Data</BaseBadge>
          </div>
          <p class="text-xs text-fg-muted">
            Pilih pasien untuk memanggil antrian atau membuka workspace Rekam Medis Elektronik
          </p>
        </div>
      </div>

      <label for="exam-records-perpage" class="flex items-center gap-2 text-sm text-fg-muted">
        <select
          id="exam-records-perpage"
          :value="meta.perPage"
          aria-label="Jumlah data pemeriksaan per halaman"
          :disabled="loading"
          :class="[fieldControlClass(), 'w-auto']"
          @change="emit('per-page-change', Number($event.target.value))"
        >
          <option v-for="opt in EXAMINATION_PER_PAGE_OPTIONS" :key="opt" :value="opt">
            {{ opt }}
          </option>
        </select>
        <span>records</span>
      </label>
    </header>

    <ExaminationFiltersCard
      :search="filters.search"
      :custom-start-date="filters.customStartDate"
      :custom-end-date="filters.customEndDate"
      :polyclinic="filters.polyclinic"
      :polyclinic-options="polyclinicOptions"
      :loading="loading"
      @update:search="emit('update-filter', { key: 'search', value: $event })"
      @update:custom-start-date="emit('update-filter', { key: 'customStartDate', value: $event })"
      @update:custom-end-date="emit('update-filter', { key: 'customEndDate', value: $event })"
      @update:polyclinic="emit('update-filter', { key: 'polyclinic', value: $event })"
      @apply="emit('apply-filters')"
      @reset="emit('reset-filters')"
    />

    <div class="p-5">
      <BaseDataTable
        :columns="TABLE_COLUMNS"
        :rows="items"
        :loading="loading"
        :sort-column="sortColumn"
        :sort-direction="sortDirection"
        caption="Tabel Daftar Antrian Pemeriksaan Rawat Jalan"
        @sort="emit('sort', $event)"
      >
        <template #cell-no="{ index }">
          <span class="font-medium text-fg-muted tabular-nums">
            {{ (meta.page - 1) * meta.perPage + index + 1 }}
          </span>
        </template>

        <template #cell-antrian="{ row }">
          <span class="font-mono text-sm font-bold text-primary">{{ row.queue_number }}</span>
        </template>

        <template #cell-waktu="{ row }">
          <div class="text-sm font-medium text-fg">
            {{ formatAdmissionDateShort(row.admission_date) }}
          </div>
          <div class="font-mono text-xs text-fg-muted">{{ row.admission_time || '—' }}</div>
        </template>

        <template #cell-nama="{ row }">
          <div class="flex flex-wrap items-center gap-2">
            <BaseBadge :tone="statusTone(row.status)">{{ row.status }}</BaseBadge>
            <span class="font-semibold text-fg">{{ row.patient_name }}</span>
          </div>
          <div class="mt-0.5 text-xs text-fg-muted">
            {{ row.medical_record_number }} | {{ formatGenderText(row.gender) }} |
            {{ formatBirthDateDMY(row.birth_date) }} | {{ formatGuarantorLabel(row.guarantor_type) }}
          </div>
        </template>

        <template #cell-klinik="{ row }">
          <span class="text-sm text-fg">{{ row.polyclinic }}</span>
        </template>

        <template #cell-dokter="{ row }">
          <span class="text-sm text-fg">{{ row.doctor }}</span>
        </template>

        <template #cell-actions="{ row }">
          <div class="flex items-center justify-center gap-1.5">
            <BaseButton
              size="icon"
              variant="secondary"
              :loading="updatingId === row.id"
              :aria-label="`Mulai atau buka RME ${row.patient_name}`"
              @click="emit('start-rme', row)"
            >
              <Plus class="size-4" aria-hidden="true" />
            </BaseButton>
            <BaseButton
              size="icon"
              variant="ghost"
              :aria-label="`Panggil pasien ${row.patient_name}`"
              @click="emit('call-patient', row)"
            >
              <Volume2 class="size-4" aria-hidden="true" />
            </BaseButton>
          </div>
        </template>

        <template #empty>
          <BaseListState
            :framed="false"
            :error="error"
            :filtered="hasActiveFilter"
            error-title="Gagal memuat daftar pemeriksaan dari server."
            retry-text="Muat Ulang"
            empty-search-title="Tidak ada antrian pemeriksaan yang cocok."
            empty-search-description="Ubah kata kunci pencarian, periode tanggal, atau poliklinik tujuan."
            reset-text="Reset Filter"
            :empty-icon="SearchX"
            empty-title="Belum ada pasien dalam antrian pemeriksaan."
            empty-description="Pasien yang didaftarkan melalui Admisi Rawat Jalan akan tampil di daftar ini."
            @retry="emit('retry')"
            @reset="emit('reset-filters')"
          />
        </template>
      </BaseDataTable>

      <div v-if="meta.total > 0 && !error" class="mt-4">
        <BasePagination
          :page="meta.page"
          :last-page="meta.lastPage"
          :total="meta.total"
          :from="meta.from"
          :to="meta.to"
          :disabled="loading"
          @change="emit('page-change', $event)"
        />
      </div>
    </div>
  </section>
</template>
