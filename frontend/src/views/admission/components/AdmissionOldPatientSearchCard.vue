<script setup>
import { computed, ref } from 'vue'
import {
  ArrowRightCircle,
  CircleAlert,
  Eye,
  Plus,
  RotateCcw,
  Search,
  SearchX,
  UserSearch,
  X,
} from 'lucide-vue-next'
import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseBadge from '@/components/ui/BaseBadge.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseDataTable from '@/components/ui/BaseDataTable.vue'
import BaseEmptyState from '@/components/ui/BaseEmptyState.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BasePagination from '@/components/ui/BasePagination.vue'
import BaseSearchInput from '@/components/ui/BaseSearchInput.vue'
import { fieldControlClass } from '@/components/ui/fieldControlClass'
import {
  ADMISSION_PATIENT_SEARCH_PER_PAGE_OPTIONS,
  formatBirthDateDMY,
  formatDetailedAgeLabel,
  sortPatientSearchRows,
} from '@/composables/admission/admission.helpers'
import { formatGenderCode, maskNik } from '@/utils/patientFormatters'

const props = defineProps({
  keyword: {
    type: String,
    default: '',
  },
  birthDate: {
    type: String,
    default: '',
  },
  results: {
    type: Array,
    default: () => [],
  },
  hasSearched: {
    type: Boolean,
    default: false,
  },
  loading: {
    type: Boolean,
    default: false,
  },
  validationError: {
    type: String,
    default: '',
  },
  error: {
    type: String,
    default: '',
  },
  totalCount: {
    type: Number,
    default: 0,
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
    default: 20,
  },
  from: {
    type: Number,
    default: 0,
  },
  to: {
    type: Number,
    default: 0,
  },
})

const emit = defineEmits([
  'update:keyword',
  'update:birthDate',
  'update:perPage',
  'search',
  'reset',
  'retry',
  'page-change',
  'select-patient',
  'view-detail',
  'register-new',
])

const isBirthDateFocused = ref(false)
const sortKey = ref('')
const sortDirection = ref('asc')

const internalKeyword = computed({
  get: () => props.keyword,
  set: (val) => emit('update:keyword', val),
})

const internalBirthDate = computed({
  get: () => props.birthDate,
  set: (val) => emit('update:birthDate', val),
})

const isDateInputMode = computed(() => isBirthDateFocused.value || Boolean(props.birthDate))

const hasInputOrResults = computed(() =>
  Boolean(props.keyword.trim() || props.birthDate || props.hasSearched || props.loading || props.error),
)

const perPageOptions = computed(() => {
  const opts = new Set([...ADMISSION_PATIENT_SEARCH_PER_PAGE_OPTIONS, props.perPage || 20])
  return [...opts].sort((a, b) => a - b)
})

const sortedResults = computed(() =>
  sortPatientSearchRows(props.results, sortKey.value, sortDirection.value),
)

const SEARCH_COLUMNS = [
  { key: 'no', label: 'No.', align: 'center', class: 'w-14' },
  { key: 'rm', label: 'No. RM', sortable: true, class: 'whitespace-nowrap' },
  { key: 'ktp', label: 'No. KTP', sortable: true, class: 'whitespace-nowrap' },
  { key: 'name', label: 'Nama Lengkap', sortable: true, class: 'min-w-48' },
  { key: 'birth', label: 'Lahir', sortable: true, class: 'whitespace-nowrap' },
  { key: 'address', label: 'Alamat', sortable: true, class: 'min-w-44' },
  { key: 'actions', label: 'Aksi', align: 'center', class: 'w-44' },
]

function handleSort(columnKey) {
  if (columnKey === 'no') return
  if (sortKey.value === columnKey) {
    sortDirection.value = sortDirection.value === 'asc' ? 'desc' : 'asc'
  } else {
    sortKey.value = columnKey
    sortDirection.value = 'asc'
  }
}

function clearKeyword() {
  emit('update:keyword', '')
  if (!props.birthDate && (props.hasSearched || props.error)) {
    emit('reset')
  }
}
</script>

<template>
  <section class="min-w-0 overflow-hidden rounded-xl border border-line bg-surface">
    <header class="flex items-center gap-3 border-b border-line px-5 py-4">
      <div
        class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-primary-subtle text-primary-strong"
        aria-hidden="true"
      >
        <UserSearch class="size-5" />
      </div>
      <div class="min-w-0">
        <h2 class="text-base font-bold text-fg">PENCARIAN PASIEN LAMA</h2>
        <p class="text-xs text-fg-muted">
          Cari pasien terdaftar berdasarkan No. KTP/NIK, No. RM, Nama, atau Tanggal Lahir sebelum mendaftarkan admisi rawat jalan
        </p>
      </div>
    </header>

    <form autocomplete="off" class="flex flex-col gap-4 p-5" @submit.prevent="emit('search')">
      <div class="flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-center">
        <div class="flex min-w-0 flex-1 items-center gap-1.5">
          <BaseSearchInput
            id="admission-old-patient-query"
            v-model="internalKeyword"
            label="Cari Pasien Lama (No. KTP / NIK / No. RM / Nama Pasien)"
            placeholder="Masukkan No. KTP / NIK, No. RM, atau Nama Pasien"
            :aria-invalid="Boolean(validationError) || undefined"
          />
          <BaseButton
            v-if="internalKeyword"
            variant="ghost"
            size="icon"
            aria-label="Hapus kata kunci pasien"
            @click="clearKeyword"
          >
            <X class="size-4" aria-hidden="true" />
          </BaseButton>
        </div>

        <div class="w-full sm:w-44">
          <BaseInput
            id="admission-old-patient-birthdate"
            v-model="internalBirthDate"
            :type="isDateInputMode ? 'date' : 'text'"
            aria-label="Tanggal Lahir Pasien"
            placeholder="Tanggal Lahir"
            @focus="isBirthDateFocused = true"
            @blur="isBirthDateFocused = false"
          />
        </div>

        <div class="flex flex-wrap items-center gap-2">
          <BaseButton type="submit" variant="primary" :loading="loading">
            <template #icon><Search class="size-4" aria-hidden="true" /></template>
            Cari Pasien
          </BaseButton>

          <BaseButton
            v-if="hasInputOrResults"
            variant="secondary"
            @click="emit('reset')"
          >
            <template #icon><RotateCcw class="size-4" aria-hidden="true" /></template>
            Reset
          </BaseButton>
        </div>
      </div>

      <BaseAlert v-if="validationError" tone="danger">
        {{ validationError }}
      </BaseAlert>
    </form>

    <div
      v-if="hasSearched || loading || error"
      class="flex flex-col gap-4 border-t border-line bg-canvas p-5"
    >
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-2">
          <span class="text-sm font-semibold text-fg">Hasil Pencarian Pasien Lama</span>
          <BaseBadge v-if="!loading && !error" tone="primary">
            Ditemukan {{ totalCount }} pasien
          </BaseBadge>
        </div>

        <div class="flex items-center gap-3">
          <label
            v-if="!error && (results.length > 0 || loading)"
            for="admission-search-perpage"
            class="flex items-center gap-2 text-xs text-fg-muted"
          >
            <select
              id="admission-search-perpage"
              :value="perPage"
              aria-label="Jumlah hasil pencarian per halaman"
              :disabled="loading"
              :class="[fieldControlClass(), 'h-8 w-auto py-1 text-xs']"
              @change="emit('update:perPage', Number($event.target.value))"
            >
              <option v-for="opt in perPageOptions" :key="opt" :value="opt">
                {{ opt }}
              </option>
            </select>
            <span>baris</span>
          </label>

          <BaseButton variant="ghost" size="sm" @click="emit('reset')">
            <template #icon><X class="size-4" aria-hidden="true" /></template>
            Tutup
          </BaseButton>
        </div>
      </div>

      <BaseEmptyState
        v-if="error && !loading"
        framed
        tone="danger"
        :icon="CircleAlert"
        title="Gagal memuat hasil pencarian pasien lama."
        :description="error"
      >
        <template #action>
          <BaseButton variant="primary" @click="emit('retry')">Coba Lagi</BaseButton>
        </template>
      </BaseEmptyState>

      <template v-else>
        <BaseDataTable
          :columns="SEARCH_COLUMNS"
          :rows="sortedResults"
          :loading="loading"
          :sort-column="sortKey"
          :sort-direction="sortDirection"
          caption="Hasil Pencarian Pasien Lama Admisi"
          @sort="handleSort"
        >
          <template #cell-no="{ index }">
            <span class="font-medium text-fg-muted tabular-nums">
              {{ (currentPage - 1) * perPage + index + 1 }}
            </span>
          </template>

          <template #cell-rm="{ row }">
            <span class="font-mono text-xs font-semibold text-primary-strong">
              {{ row.medical_record_number || '—' }}
            </span>
          </template>

          <template #cell-ktp="{ row }">
            <span class="font-mono text-xs text-fg-muted">
              {{ maskNik(row.nik || row.nik_masked) }}
            </span>
          </template>

          <template #cell-name="{ row }">
            <div class="font-semibold text-fg">{{ row.name || '—' }}</div>
            <div class="mt-0.5 flex flex-wrap items-center gap-1.5 text-xs text-fg-muted">
              <span>{{ formatDetailedAgeLabel(row.birth_date) }}</span>
              <span>•</span>
              <BaseBadge size="sm" tone="neutral">{{ formatGenderCode(row.gender) }}</BaseBadge>
            </div>
          </template>

          <template #cell-birth="{ row }">
            <span class="text-xs text-fg tabular-nums">{{ formatBirthDateDMY(row.birth_date) }}</span>
          </template>

          <template #cell-address="{ row }">
            <div class="max-w-xs truncate text-sm text-fg-muted" :title="row.address">
              {{ row.address || '—' }}
            </div>
          </template>

          <template #cell-actions="{ row }">
            <div class="flex items-center justify-center gap-1.5">
              <BaseButton
                variant="secondary"
                size="icon"
                :aria-label="`Lihat detail ${row.name}`"
                title="Lihat Detail Pasien"
                @click="emit('view-detail', row)"
              >
                <template #icon><Eye class="size-4" aria-hidden="true" /></template>
              </BaseButton>

              <BaseButton
                variant="primary"
                size="sm"
                :aria-label="`Daftarkan admisi ${row.name}`"
                @click="emit('select-patient', row)"
              >
                <template #icon><ArrowRightCircle class="size-4" aria-hidden="true" /></template>
                Admisi
              </BaseButton>
            </div>
          </template>

          <template #empty>
            <BaseEmptyState
              :icon="SearchX"
              title="Pasien lama tidak ditemukan."
              description="Periksa kembali NIK, No. Rekam Medis, Nama, atau Tanggal Lahir yang dimasukkan."
            >
              <template #action>
                <BaseButton variant="primary" @click="emit('register-new')">
                  <template #icon><Plus class="size-4" aria-hidden="true" /></template>
                  Registrasi Pasien Baru
                </BaseButton>
              </template>
            </BaseEmptyState>
          </template>
        </BaseDataTable>

        <BasePagination
          v-if="totalCount > 0"
          :page="currentPage"
          :last-page="lastPage"
          :total="totalCount"
          :from="from"
          :to="to"
          :disabled="loading"
          @change="emit('page-change', $event)"
        />
      </template>
    </div>
  </section>
</template>
