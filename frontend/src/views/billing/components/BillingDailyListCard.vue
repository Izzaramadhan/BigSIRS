<script setup>
import { computed } from 'vue'
import { Eye, List, Plus, SearchX, Volume2 } from 'lucide-vue-next'
import BaseBadge from '@/components/ui/BaseBadge.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseDataTable from '@/components/ui/BaseDataTable.vue'
import BaseListState from '@/components/ui/BaseListState.vue'
import BasePagination from '@/components/ui/BasePagination.vue'
import { fieldControlClass } from '@/components/ui/fieldControlClass'
import {
  BILLING_PER_PAGE_OPTIONS,
  formatBillingTimeWithSeconds,
  formatDateLong,
  formatGuarantorShort,
  formatRupiah,
  getBillingExamTone,
  getBillingPaymentTone,
  getBillingPharmacyTone,
} from '@/composables/billing/billing.helpers'
import BillingFiltersCard from './BillingFiltersCard.vue'

const props = defineProps({
  records: {
    type: Array,
    required: true,
  },
  meta: {
    type: Object,
    required: true,
  },
  search: {
    type: String,
    default: '',
  },
  filters: {
    type: Object,
    required: true,
  },
  polyclinics: {
    type: Array,
    default: () => [],
  },
  sortKey: {
    type: String,
    default: '',
  },
  sortDirection: {
    type: String,
    default: 'asc',
  },
  pageVerifiedSubtotal: {
    type: Number,
    default: 0,
  },
  pageRemainingBalance: {
    type: Number,
    default: 0,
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

const emit = defineEmits([
  'update:search',
  'update-filter',
  'update:perPage',
  'page-change',
  'sort',
  'search',
  'reset',
  'retry',
  'open-bill',
  'preview-bill',
  'call-patient',
])

const TABLE_COLUMNS = [
  { key: 'no', label: 'No.', align: 'center', class: 'w-12' },
  { key: 'antrian', label: 'No. Antrian', sortable: true, class: 'whitespace-nowrap' },
  { key: 'waktu', label: 'Waktu', sortable: true, class: 'whitespace-nowrap' },
  { key: 'nama', label: 'Pasien', sortable: true, class: 'min-w-60' },
  { key: 'klinik', label: 'Poliklinik', sortable: true, class: 'whitespace-nowrap' },
  { key: 'exam_status', label: 'Pemeriksaan', sortable: true, class: 'whitespace-nowrap' },
  { key: 'pharmacy_status', label: 'Farmasi', sortable: true, class: 'whitespace-nowrap' },
  { key: 'payment_status', label: 'Status & Total', sortable: true, class: 'whitespace-nowrap' },
  { key: 'actions', label: 'Aksi', align: 'center', class: 'w-32' },
]

const hasActiveFilter = computed(
  () =>
    Boolean(String(props.search || '').trim()) ||
    Boolean(props.filters.customStartDate) ||
    Boolean(props.filters.customEndDate) ||
    props.filters.polyclinic !== 'Semua Poliklinik' ||
    props.filters.guarantor !== 'Semua Jenis Penjamin' ||
    props.filters.status !== 'Semua',
)
</script>

<template>
  <section class="overflow-hidden rounded-xl border border-line bg-surface">
    <header class="flex flex-col gap-3 border-b border-line px-5 py-4 lg:flex-row lg:items-center lg:justify-between">
      <div class="flex items-center gap-3">
        <div
          class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-primary-subtle text-primary-strong"
          aria-hidden="true"
        >
          <List class="size-5" />
        </div>
        <div>
          <div class="flex flex-wrap items-center gap-2">
            <h2 class="text-base font-bold text-fg">DAFTAR TAGIHAN PASIEN</h2>
            <BaseBadge tone="primary">{{ meta.total }} Data</BaseBadge>
          </div>
          <p class="text-xs text-fg-muted">
            Ringkasan halaman — Terverifikasi:
            <strong class="font-mono text-fg">{{ formatRupiah(pageVerifiedSubtotal) }}</strong>
            &bull; Sisa Tagihan:
            <strong class="font-mono text-fg">{{ formatRupiah(pageRemainingBalance) }}</strong>
          </p>
        </div>
      </div>

      <label for="billing-records-perpage" class="flex items-center gap-2 text-sm text-fg-muted">
        <select
          id="billing-records-perpage"
          :value="meta.perPage"
          aria-label="Jumlah data billing per halaman"
          :disabled="loading"
          :class="[fieldControlClass(), 'w-auto']"
          @change="emit('update:perPage', Number($event.target.value))"
        >
          <option v-for="opt in BILLING_PER_PAGE_OPTIONS" :key="opt" :value="opt">{{ opt }}</option>
        </select>
        <span>records</span>
      </label>
    </header>

    <BillingFiltersCard
      :search="search"
      :filters="filters"
      :polyclinics="polyclinics"
      :loading="loading"
      @update:search="emit('update:search', $event)"
      @update-filter="emit('update-filter', $event)"
      @search="emit('search')"
      @reset="emit('reset')"
    />

    <div class="p-5">
      <BaseDataTable
        :columns="TABLE_COLUMNS"
        :rows="records"
        :loading="loading"
        :sort-column="sortKey"
        :sort-direction="sortDirection"
        caption="Tabel Daftar Tagihan Billing Rawat Jalan"
        @sort="emit('sort', $event)"
      >
        <template #cell-no="{ index }">
          <span class="font-mono text-xs text-fg-muted">
            {{ (meta.page - 1) * meta.perPage + index + 1 }}
          </span>
        </template>

        <template #cell-antrian="{ row }">
          <span class="font-mono text-sm font-bold text-primary">{{ row.queue_number }}</span>
        </template>

        <template #cell-waktu="{ row }">
          <div class="text-sm font-medium text-fg">
            {{ formatDateLong(row.service_date, { emptyText: '—', padDay: true }) }}
          </div>
          <div class="font-mono text-xs text-fg-muted">
            {{ formatBillingTimeWithSeconds(row.service_time) }}
          </div>
        </template>

        <template #cell-nama="{ row }">
          <div class="font-semibold text-fg">{{ row.patient_name }}</div>
          <div class="text-xs text-fg-muted">
            {{ row.medical_record_number }} | {{ row.gender || '—' }} | {{ row.birth_date || '—' }} |
            {{ formatGuarantorShort(row.guarantor_type) }}
          </div>
        </template>

        <template #cell-klinik="{ row }">
          <span class="text-sm text-fg">{{ row.polyclinic }}</span>
        </template>

        <template #cell-exam_status="{ row }">
          <BaseBadge :tone="getBillingExamTone(row.exam_status)">
            {{ row.exam_status || 'Belum Dilayani' }}
          </BaseBadge>
        </template>

        <template #cell-pharmacy_status="{ row }">
          <BaseBadge :tone="getBillingPharmacyTone(row.pharmacy_status)">
            {{ row.pharmacy_status || 'Tidak Ada Resep' }}
          </BaseBadge>
        </template>

        <template #cell-payment_status="{ row }">
          <div class="space-y-1">
            <BaseBadge :tone="getBillingPaymentTone(row.status)">{{ row.status }}</BaseBadge>
            <div class="font-mono text-xs font-semibold text-fg">
              {{ formatRupiah(row.verified_subtotal) }}
            </div>
            <div v-if="row.unpriced_item_count > 0" class="text-[11px] text-warning-strong">
              {{ row.unpriced_item_count }} item belum bertarif
            </div>
          </div>
        </template>

        <template #cell-actions="{ row }">
          <div class="flex items-center justify-center gap-1">
            <BaseButton
              size="icon"
              variant="secondary"
              :aria-label="`Buka rincian tagihan ${row.patient_name}`"
              @click="emit('open-bill', row)"
            >
              <Plus class="size-4" aria-hidden="true" />
            </BaseButton>
            <BaseButton
              size="icon"
              variant="ghost"
              :aria-label="`Pratinjau cepat ${row.patient_name}`"
              @click="emit('preview-bill', row)"
            >
              <Eye class="size-4" aria-hidden="true" />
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
            error-title="Gagal memuat data tagihan dari server."
            retry-text="Coba Lagi"
            empty-search-title="Tidak ada data billing sesuai filter."
            empty-search-description="Ubah kata kunci pencarian, periode tanggal, status bayar, klinik, atau jaminan."
            reset-text="Reset Filter"
            :empty-icon="SearchX"
            empty-title="Belum ada data tagihan rawat jalan."
            empty-description="Tagihan kunjungan pasien rawat jalan dari server akan tampil di daftar ini."
            @retry="emit('retry')"
            @reset="emit('reset')"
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
