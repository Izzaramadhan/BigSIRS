<script setup>
import { computed } from 'vue'
import {
  ArrowRightCircle,
  FileCheck2,
  List,
  Pencil,
  Printer,
  SearchX,
  Tag,
  Ticket,
  Trash2,
} from 'lucide-vue-next'
import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseBadge from '@/components/ui/BaseBadge.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseDataTable from '@/components/ui/BaseDataTable.vue'
import BaseListState from '@/components/ui/BaseListState.vue'
import BasePagination from '@/components/ui/BasePagination.vue'
import { fieldControlClass } from '@/components/ui/fieldControlClass'
import {
  PATIENT_TABLE_PER_PAGE_OPTIONS,
  formatAdmissionDateShort,
  formatBirthDateWithExactAge,
  formatGuarantorLabel,
  getGuarantorBadgeTone,
  isConsentPrinted,
} from '@/composables/registration/patient.helpers'
import RegistrationToolsMenu from './RegistrationToolsMenu.vue'

const props = defineProps({
  admissions: {
    type: Array,
    required: true,
  },
  totalCount: {
    type: Number,
    required: true,
  },
  currentPage: {
    type: Number,
    default: 1,
  },
  lastPage: {
    type: Number,
    default: 1,
  },
  perPage: {
    type: Number,
    default: 10,
  },
  from: {
    type: Number,
    default: 0,
  },
  to: {
    type: Number,
    default: 0,
  },
  guarantorFilter: {
    type: String,
    default: 'all',
  },
  sortKey: {
    type: String,
    default: '',
  },
  sortDirection: {
    type: String,
    default: 'asc',
  },
  loading: {
    type: Boolean,
    default: false,
  },
  error: {
    type: String,
    default: '',
  },
  guarantorOptions: {
    type: Array,
    default: () => [],
  },
  loadingGuarantors: {
    type: Boolean,
    default: false,
  },
  guarantors: {
    type: Array,
    default: () => [],
  },
  guarantorsLoading: {
    type: Boolean,
    default: false,
  },
  guarantorsError: {
    type: String,
    default: '',
  },
})

const emit = defineEmits([
  'update:guarantorFilter',
  'update:perPage',
  'page-change',
  'sort',
  'admit-patient',
  'edit-admission',
  'delete-admission',
  'print-document',
  'reset-filter',
  'retry',
  'retry-guarantors',
])

const effectiveGuarantors = computed(() =>
  props.guarantors.length > 0 ? props.guarantors : props.guarantorOptions,
)

const TABLE_COLUMNS = [
  { key: 'no', label: 'No.', align: 'center', class: 'w-14' },
  { key: 'antrian', label: 'No. Antrian', sortable: true, class: 'whitespace-nowrap' },
  { key: 'waktu', label: 'Waktu Admisi', sortable: true, class: 'whitespace-nowrap' },
  { key: 'nama', label: 'Nama', sortable: true, class: 'min-w-52' },
  { key: 'hp', label: 'No. HP', sortable: true, class: 'whitespace-nowrap' },
  { key: 'alamat', label: 'Alamat', sortable: true, class: 'min-w-44' },
  { key: 'admisi_ke', label: 'Admisi ke', sortable: true, class: 'whitespace-nowrap' },
  { key: 'asuransi', label: 'Jenis Asuransi', sortable: true, class: 'whitespace-nowrap' },
  { key: 'consent', label: 'General Consent', sortable: true, class: 'whitespace-nowrap' },
  { key: 'actions', label: 'Aksi', align: 'center', class: 'w-28' },
]

const LIST_MENU_ITEMS = [
  { key: 'admit', label: 'Admisi Pasien', icon: ArrowRightCircle },
  { key: 'edit', label: 'Edit Admisi', icon: Pencil },
  { key: 'delete', label: 'Hapus', icon: Trash2, tone: 'danger' },
  { divider: true },
  { section: 'Cetak' },
  { key: 'print', docType: 'No. Antrean', label: 'Cetak Antrean', icon: Ticket },
  { key: 'print', docType: 'Tracer', label: 'Cetak Tracer', icon: Printer },
  { key: 'print', docType: 'Label', label: 'Cetak Label', icon: Tag },
  { key: 'print', docType: 'General Consent', label: 'General Consent', icon: FileCheck2 },
]

function handleRowMenuSelect(item, row) {
  if (item.key === 'admit') emit('admit-patient', row)
  else if (item.key === 'edit') emit('edit-admission', row)
  else if (item.key === 'delete') emit('delete-admission', row)
  else if (item.key === 'print') {
    emit('print-document', { item: row, documentType: item.docType })
  }
}
</script>

<template>
  <section class="overflow-hidden rounded-xl border border-line bg-surface">
    <header class="flex flex-col gap-3 border-b border-line px-5 py-4 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between">
      <div class="flex items-center gap-3">
        <div
          class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-primary-subtle text-primary-strong"
          aria-hidden="true"
        >
          <List class="size-5" />
        </div>
        <div>
          <div class="flex flex-wrap items-center gap-2">
            <h2 class="text-base font-bold text-fg">DAFTAR PASIEN</h2>
            <BaseBadge tone="primary">{{ totalCount }} Data</BaseBadge>
          </div>
          <p class="text-xs text-fg-muted">
            Daftar pasien dan kunjungan admisi aktif pada unit pendaftaran
          </p>
        </div>
      </div>

      <div class="flex flex-col gap-2 sm:items-end">
        <div class="w-full sm:w-56">
          <select
            id="reg-guarantor-filter"
            :value="guarantorFilter"
            aria-label="Filter Jenis Asuransi"
            :disabled="guarantorsLoading || loadingGuarantors"
            :class="fieldControlClass()"
            @change="emit('update:guarantorFilter', $event.target.value)"
          >
            <option value="all">Semua Jenis Asuransi</option>
            <option
              v-for="g in effectiveGuarantors"
              :key="g.id ?? g.name"
              :value="String(g.id ?? g.name)"
            >
              {{ g.label || g.name || g.jenis_asuransi }}
            </option>
          </select>
        </div>

        <BaseAlert v-if="guarantorsError" tone="danger">
          <span>{{ guarantorsError }}</span>
          <template #action>
            <BaseButton variant="secondary" size="sm" @click="emit('retry-guarantors')">
              Muat Ulang
            </BaseButton>
          </template>
        </BaseAlert>
      </div>
    </header>

    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line px-5 py-3">
      <label for="reg-records-perpage" class="flex items-center gap-2 text-sm text-fg-muted">
        <select
          id="reg-records-perpage"
          :value="perPage"
          aria-label="Jumlah data per halaman"
          :disabled="loading"
          :class="[fieldControlClass(), 'w-auto']"
          @change="emit('update:perPage', Number($event.target.value))"
        >
          <option v-for="opt in PATIENT_TABLE_PER_PAGE_OPTIONS" :key="opt" :value="opt">
            {{ opt }}
          </option>
        </select>
        <span>records</span>
      </label>
    </div>

    <div class="p-5">
      <BaseDataTable
        :columns="TABLE_COLUMNS"
        :rows="admissions"
        :loading="loading"
        :sort-column="sortKey"
        :sort-direction="sortDirection"
        caption="Tabel Daftar Pasien Pendaftaran"
        @sort="emit('sort', $event)"
      >
        <template #cell-no="{ index }">
          <span class="font-medium text-fg-muted tabular-nums">
            {{ (currentPage - 1) * perPage + index + 1 }}
          </span>
        </template>

        <template #cell-antrian="{ row }">
          <span class="font-mono text-xs text-fg-muted">{{ row.queue_number || '—' }}</span>
        </template>

        <template #cell-waktu="{ row }">
          <div class="text-sm font-medium text-fg">
            {{ formatAdmissionDateShort(row.admission_date) }}
          </div>
          <div class="font-mono text-xs text-fg-muted">{{ row.admission_time || '—' }}</div>
        </template>

        <template #cell-nama="{ row }">
          <div class="font-semibold text-fg">{{ row.patient_name }}</div>
          <div class="text-xs italic text-fg-muted">
            {{ row.medical_record_number }} | {{ row.gender }} |
            {{ formatBirthDateWithExactAge(row.birth_date) }}
          </div>
        </template>

        <template #cell-hp="{ row }">
          <span class="font-mono text-xs">{{ row.phone || '—' }}</span>
        </template>

        <template #cell-alamat="{ row }">
          <div class="max-w-xs truncate text-sm text-fg-muted" :title="row.address">
            {{ row.address || '—' }}
          </div>
        </template>

        <template #cell-admisi_ke="{ row }">
          <div class="text-sm text-fg">{{ row.polyclinic || '—' }}</div>
          <div v-if="row.notes" class="text-xs text-fg-muted">({{ row.notes }})</div>
        </template>

        <template #cell-asuransi="{ row }">
          <BaseBadge :tone="getGuarantorBadgeTone(row.guarantor_type)">
            {{ formatGuarantorLabel(row.guarantor_type) }}
          </BaseBadge>
        </template>

        <template #cell-consent="{ row }">
          <BaseBadge :tone="isConsentPrinted(row.general_consent) ? 'success' : 'danger'">
            {{ isConsentPrinted(row.general_consent) ? 'Sudah diprint' : 'Belum diprint' }}
          </BaseBadge>
        </template>

        <template #cell-actions="{ row }">
          <RegistrationToolsMenu
            :items="LIST_MENU_ITEMS"
            :menu-width="195"
            @select="handleRowMenuSelect($event, row)"
          />
        </template>

        <template #empty>
          <BaseListState
            :framed="false"
            :error="error"
            :filtered="guarantorFilter !== 'all'"
            error-title="Gagal memuat data pasien dari server."
            retry-text="Muat Ulang"
            empty-search-title="Tidak ada data pasien yang ditemukan."
            empty-search-description="Ubah filter jenis asuransi untuk menampilkan data lainnya."
            reset-text="Reset Filter Daftar"
            :empty-icon="SearchX"
            empty-title="Tidak ada data pasien yang ditemukan."
            empty-description="Belum ada data pasien yang terdaftar."
            @retry="emit('retry')"
            @reset="emit('reset-filter')"
          />
        </template>
      </BaseDataTable>

      <div class="mt-4">
        <BasePagination
          :page="currentPage"
          :last-page="lastPage"
          :total="totalCount"
          :from="from"
          :to="to"
          :disabled="loading"
          @change="emit('page-change', $event)"
        />
      </div>
    </div>
  </section>
</template>
