<script setup>
import { computed, ref } from 'vue'
import {
  ArrowRightCircle,
  CircleAlert,
  Eye,
  Pencil,
  Plus,
  RotateCcw,
  Search,
  SearchX,
  ShieldCheck,
  Trash2,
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
import { formatBirthDateDMY } from '@/composables/registration/patient.helpers'
import { formatGender, maskNik } from '@/utils/patientFormatters'
import RegistrationToolsMenu from './RegistrationToolsMenu.vue'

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
  'search',
  'reset',
  'retry',
  'page-change',
  'register-new',
  'open-kyc',
  'view-detail',
  'edit-patient',
  'delete-patient',
  'admit-patient',
])

const isBirthDateFocused = ref(false)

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
  Boolean(props.keyword.trim() || props.birthDate || props.hasSearched || props.loading),
)

const SEARCH_COLUMNS = [
  { key: 'medical_record_number', label: 'No. RM', class: 'whitespace-nowrap' },
  { key: 'nik', label: 'NIK', class: 'whitespace-nowrap' },
  { key: 'name', label: 'Nama Pasien', class: 'min-w-44' },
  { key: 'birth_date', label: 'Tgl Lahir / Gender', class: 'whitespace-nowrap' },
  { key: 'phone', label: 'No. HP', class: 'whitespace-nowrap' },
  { key: 'actions', label: 'Aksi', align: 'center', class: 'w-28' },
]

const SEARCH_MENU_ITEMS = [
  { key: 'detail', label: 'Detail', icon: Eye },
  { key: 'edit', label: 'Edit', icon: Pencil },
  { key: 'delete', label: 'Delete', icon: Trash2, tone: 'danger' },
  { divider: true },
  { key: 'admit', label: 'Admisi', icon: ArrowRightCircle },
]

function handleMenuAction(item, patient) {
  if (item.key === 'detail') emit('view-detail', patient)
  else if (item.key === 'edit') emit('edit-patient', patient)
  else if (item.key === 'delete') emit('delete-patient', patient)
  else if (item.key === 'admit') emit('admit-patient', patient)
}

function clearKeyword() {
  emit('update:keyword', '')
  if (!props.birthDate && props.hasSearched) {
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
        <Search class="size-5" />
      </div>
      <div class="min-w-0">
        <h2 class="text-base font-bold text-fg">FORM PENCARIAN PASIEN</h2>
        <p class="text-xs text-fg-muted">
          Cari pasien terdaftar atau mulai registrasi pasien baru dan verifikasi SatuSehat KYC
        </p>
      </div>
    </header>

    <form autocomplete="off" class="flex flex-col gap-4 p-5" @submit.prevent="emit('search')">
      <div class="flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-center">
        <div class="flex min-w-0 flex-1 items-center gap-1.5">
          <BaseSearchInput
            id="reg-patient-query"
            v-model="internalKeyword"
            label="Masukkan Data Pasien (No. KTP / NIK / No. RM / Nama Pasien)"
            placeholder="Masukkan Data Pasien (No. KTP / NIK / No. RM / Nama Pasien)"
            :aria-invalid="Boolean(validationError) || undefined"
          />
          <BaseButton
            v-if="internalKeyword"
            variant="ghost"
            size="icon"
            aria-label="Hapus kata kunci"
            @click="clearKeyword"
          >
            <X class="size-4" aria-hidden="true" />
          </BaseButton>
        </div>

        <div class="w-full sm:w-44">
          <BaseInput
            id="reg-patient-birthdate"
            v-model="internalBirthDate"
            :type="isDateInputMode ? 'date' : 'text'"
            aria-label="Tanggal Lahir"
            placeholder="Tanggal Lahir"
            @focus="isBirthDateFocused = true"
            @blur="isBirthDateFocused = false"
          />
        </div>

        <div class="flex flex-wrap items-center gap-2">
          <BaseButton type="submit" variant="primary" :loading="loading">
            <template #icon><Search class="size-4" aria-hidden="true" /></template>
            Cari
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

      <div class="flex flex-wrap items-center gap-3 border-t border-line pt-4">
        <BaseButton variant="primary" @click="emit('register-new')">
          <template #icon><Plus class="size-4" aria-hidden="true" /></template>
          Registrasi Pasien Baru
        </BaseButton>

        <BaseButton variant="secondary" @click="emit('open-kyc')">
          <template #icon><ShieldCheck class="size-4" aria-hidden="true" /></template>
          SatuSehat KYC
        </BaseButton>
      </div>
    </form>

    <div
      v-if="hasSearched || loading || error"
      class="flex flex-col gap-3 border-t border-line bg-canvas p-5"
    >
      <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="flex flex-wrap items-center gap-2">
          <span class="text-sm font-semibold text-fg">Hasil Pencarian Pasien</span>
          <BaseBadge v-if="!loading && !error" tone="primary">
            Ditemukan {{ totalCount ?? results.length }} pasien
          </BaseBadge>
        </div>

        <BaseButton variant="ghost" size="sm" @click="emit('reset')">
          <template #icon><X class="size-4" aria-hidden="true" /></template>
          Tutup
        </BaseButton>
      </div>

      <BaseEmptyState
        v-if="error && !loading"
        framed
        tone="danger"
        :icon="CircleAlert"
        title="Gagal memuat hasil pencarian pasien."
        :description="error"
      >
        <template #action>
          <BaseButton variant="primary" @click="emit('retry')">Coba Lagi</BaseButton>
        </template>
      </BaseEmptyState>

      <template v-else>
        <BaseDataTable
          :columns="SEARCH_COLUMNS"
          :rows="results"
          :loading="loading"
          caption="Hasil Pencarian Pasien"
        >
          <template #cell-medical_record_number="{ value }">
            <span class="font-mono text-xs font-semibold text-primary-strong">
              {{ value || '—' }}
            </span>
          </template>

          <template #cell-nik="{ row }">
            <span class="font-mono text-xs text-fg-muted">
              {{ maskNik(row.nik || row.nik_masked) }}
            </span>
          </template>

          <template #cell-name="{ row }">
            <div class="font-semibold text-fg">{{ row.name }}</div>
            <div class="max-w-xs truncate text-xs text-fg-muted" :title="row.address">
              {{ row.address || '—' }}
            </div>
          </template>

          <template #cell-birth_date="{ row }">
            <div>{{ formatBirthDateDMY(row.birth_date) }}</div>
            <div class="text-xs text-fg-muted">{{ formatGender(row.gender) }}</div>
          </template>

          <template #cell-phone="{ value }">
            <span class="font-mono text-xs">{{ value || '—' }}</span>
          </template>

          <template #cell-actions="{ row }">
            <RegistrationToolsMenu
              :items="SEARCH_MENU_ITEMS"
              :menu-width="160"
              @select="handleMenuAction($event, row)"
            />
          </template>

          <template #empty>
            <BaseEmptyState
              :icon="SearchX"
              title="Data pasien tidak ditemukan."
              description="Silakan periksa kembali kata kunci atau daftarkan sebagai pasien baru."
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
          v-if="lastPage > 1"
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
