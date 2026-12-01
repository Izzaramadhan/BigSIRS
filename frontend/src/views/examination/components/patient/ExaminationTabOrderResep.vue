<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { EyeOff, Inbox, List, Save, Search, Trash2 } from 'lucide-vue-next'
import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseBadge from '@/components/ui/BaseBadge.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseDataTable from '@/components/ui/BaseDataTable.vue'
import BaseEmptyState from '@/components/ui/BaseEmptyState.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import { fieldControlClass } from '@/components/ui/fieldControlClass'
import {
  DEFAULT_SIGNA_OPTIONS,
  DEFAULT_USAGE_RULE_OPTIONS,
  DEFAULT_WAREHOUSE_OPTIONS,
  formatCurrencyIDR,
  isPersistedOrderRow,
  partitionResepSaveState,
  verifiedPriceOrNull,
} from '@/composables/examination/examination.helpers'
import ClinicalSelect from './ClinicalSelect.vue'
import ExaminationResepRacikanSection from './ExaminationResepRacikanSection.vue'

const props = defineProps({
  orders: {
    type: Object,
    required: true,
  },
  medicinesCatalog: {
    type: Array,
    default: () => [],
  },
  packageCatalog: {
    type: Array,
    default: () => [],
  },
  prescriptionHistory: {
    type: Array,
    default: () => [],
  },
  warehouseOptions: {
    type: Array,
    default: () => DEFAULT_WAREHOUSE_OPTIONS,
  },
  signaOptions: {
    type: Array,
    default: () => DEFAULT_SIGNA_OPTIONS,
  },
  usageRuleOptions: {
    type: Array,
    default: () => DEFAULT_USAGE_RULE_OPTIONS,
  },
  saving: {
    type: Boolean,
    default: false,
  },
  canSaveRacikan: {
    type: Boolean,
    default: false,
  },
  racikanSaveError: {
    type: String,
    default: '',
  },
  disabled: {
    type: Boolean,
    default: false,
  },
})

const emit = defineEmits(['add-order', 'update-order-row', 'remove-order', 'save-resep'])

const saveState = computed(() =>
  partitionResepSaveState({
    pharmacy: props.orders?.pharmacy || [],
    racikan: props.orders?.racikan || [],
    canSaveRacikan: props.canSaveRacikan,
  }),
)

const isPharmacyRowPersisted = (row) => isPersistedOrderRow(row, 'pharmacy')

const hasPersistedPharmacy = computed(() =>
  (props.orders?.pharmacy || []).some((row) => isPharmacyRowPersisted(row)),
)

const saveButtonDisabled = computed(
  () => props.disabled || saveState.value.onlyDraftRacikan || saveState.value.allSubmittedReadOnly,
)

const saveButtonTitle = computed(() => {
  if (saveState.value.onlyDraftRacikan) {
    return 'API simpan resep racikan ke server belum tersedia'
  }
  if (saveState.value.allSubmittedReadOnly) {
    return 'Baris resep yang sudah dikirim bersifat baca saja. Tambahkan obat baru untuk menyimpan order tambahan.'
  }
  return 'Simpan order resep ke server'
})

function rowSignaOptions(row) {
  return row?.signa && !props.signaOptions.includes(row.signa)
    ? [row.signa, ...props.signaOptions]
    : props.signaOptions
}

function rowUsageRuleOptions(row) {
  return row?.usage_rule && !props.usageRuleOptions.includes(row.usage_rule)
    ? [row.usage_rule, ...props.usageRuleOptions]
    : props.usageRuleOptions
}

function updatePharmacyRow(row, patch) {
  if (props.disabled || isPharmacyRowPersisted(row)) return
  emit('update-order-row', { bucket: 'pharmacy', id: row.id, patch })
}

function removePharmacyRow(row) {
  if (props.disabled || isPharmacyRowPersisted(row)) return
  emit('remove-order', { bucket: 'pharmacy', id: row.id })
}

const MODE_OPTIONS = ['Satuan', 'Paket']

const PHARMACY_COLUMNS = [
  { key: 'name', label: 'Nama Obat' },
  { key: 'signa', label: 'Signa' },
  { key: 'qty', label: 'Jumlah', class: 'w-24' },
  { key: 'unit', label: 'Satuan' },
  { key: 'usage_rule', label: 'Aturan Pakai' },
  { key: 'note', label: 'Catatan' },
  { key: 'actions', label: 'Aksi', align: 'center', class: 'w-20' },
]

const showHistory = ref(false)
const resepSearch = ref('')
const resepWarehouse = ref(props.warehouseOptions[0] || DEFAULT_WAREHOUSE_OPTIONS[0])
const resepMode = ref('Satuan')
const showResepSuggestions = ref(false)
const resepSearchRef = ref(null)

const activeResepCatalog = computed(() =>
  resepMode.value === 'Paket' ? props.packageCatalog : props.medicinesCatalog,
)

const filteredResepItems = computed(() => {
  const q = resepSearch.value.trim().toLowerCase()
  return activeResepCatalog.value.filter(
    (item) => !q || item.code.toLowerCase().includes(q) || item.name.toLowerCase().includes(q),
  )
})

function pickResepItem(item) {
  emit('add-order', {
    bucket: 'pharmacy',
    entry: {
      id: `RX-${Date.now()}-${Math.random().toString(36).slice(2, 6)}`,
      medicine_id: item.id ?? null,
      code: item.code,
      name: item.name,
      signa: item.defaultSigna || props.signaOptions[0] || '3 x 1',
      qty: resepMode.value === 'Paket' ? 1 : 10,
      unit: item.unit || 'Tablet',
      usage_rule: item.usageRule || props.usageRuleOptions[0] || 'Sesudah makan',
      note: '',
      warehouse: resepWarehouse.value,
      mode: resepMode.value,
      price: verifiedPriceOrNull(item.price),
    },
  })
  resepSearch.value = ''
  showResepSuggestions.value = false
}

function copyHistoryToResep(hist) {
  ;(hist.items || []).forEach((item) => {
    emit('add-order', {
      bucket: 'pharmacy',
      entry: {
        id: `RX-${Date.now()}-${Math.random().toString(36).slice(2, 6)}`,
        code: item.code || '',
        name: item.name || item.medicine_name || '',
        signa: item.signa || props.signaOptions[0] || '3 x 1',
        qty: item.qty || item.quantity || 1,
        unit: item.unit || 'Tablet',
        usage_rule: item.usageRule || item.instruction || 'Sesudah makan',
        note: hist.date ? `Salinan riwayat (${hist.date})` : '',
        warehouse: props.warehouseOptions[0] || DEFAULT_WAREHOUSE_OPTIONS[0],
        mode: 'Satuan',
        price: verifiedPriceOrNull(item.price),
      },
    })
  })
}

function handleDocumentClick(e) {
  if (resepSearchRef.value && !resepSearchRef.value.contains(e.target)) {
    showResepSuggestions.value = false
  }
}

onMounted(() => document.addEventListener('click', handleDocumentClick))
onBeforeUnmount(() => document.removeEventListener('click', handleDocumentClick))
</script>

<template>
  <div class="space-y-5">
    <section class="rounded-xl border border-line bg-surface p-4">
      <div class="flex flex-wrap items-center gap-2">
        <BaseButton variant="secondary" size="sm" @click="showHistory = true">
          <List class="size-4" aria-hidden="true" />
          <span>Tampilkan Riwayat Resep</span>
        </BaseButton>
        <BaseButton v-if="showHistory" variant="ghost" size="sm" @click="showHistory = false">
          <EyeOff class="size-4" aria-hidden="true" />
          <span>Sembunyikan Riwayat</span>
        </BaseButton>
      </div>

      <div v-if="showHistory" class="mt-4 space-y-3 border-t border-line pt-4">
        <BaseEmptyState
          v-if="prescriptionHistory.length === 0"
          :framed="false"
          :icon="Inbox"
          title="Belum ada riwayat resep terdahulu"
          description="Riwayat peresepan dari kunjungan sebelumnya akan tampil di sini bila tersedia."
        />
        <div
          v-for="hist in prescriptionHistory"
          v-else
          :key="hist.id"
          class="space-y-2 rounded-lg border border-line bg-canvas p-3 text-xs"
        >
          <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
              <strong class="font-mono text-fg">{{ hist.date }}</strong>
              <span class="text-fg-muted"> ({{ hist.unit }}) &bull; {{ hist.doctor }}</span>
            </div>
            <BaseButton variant="secondary" size="sm" @click="copyHistoryToResep(hist)">
              Salin ke Resep
            </BaseButton>
          </div>
          <ul class="list-disc space-y-0.5 pl-4 text-fg">
            <li v-for="(it, idx) in hist.items" :key="idx">
              <strong>{{ it.name || it.medicine_name }}</strong> &mdash; {{ it.qty || it.quantity }}
              {{ it.unit || 'Tablet' }} ({{ it.signa || '3 x 1' }})
            </li>
          </ul>
        </div>
      </div>
    </section>

    <section class="rounded-xl border border-line bg-surface">
      <header class="border-b border-line bg-canvas px-5 py-3">
        <h3 class="text-sm font-bold tracking-wide text-fg">RESEP OBAT</h3>
      </header>

      <div class="space-y-4 p-5">
        <div class="grid grid-cols-1 gap-3 md:grid-cols-12">
          <div ref="resepSearchRef" class="relative md:col-span-6">
            <div class="flex gap-2">
              <BaseInput
                id="cari-obat-resep"
                v-model="resepSearch"
                placeholder="Cari kode atau nama obat..."
                aria-label="Cari Obat Resep"
                @focus="showResepSuggestions = true"
                @input="showResepSuggestions = true"
                @keydown.enter.prevent="filteredResepItems.length > 0 && showResepSuggestions ? pickResepItem(filteredResepItems[0]) : (showResepSuggestions = true)"
              />
              <BaseButton variant="secondary" aria-label="Cari Obat Resep" @click="showResepSuggestions = !showResepSuggestions">
                <Search class="size-4" aria-hidden="true" />
              </BaseButton>
            </div>

            <div
              v-if="showResepSuggestions"
              class="absolute left-0 z-40 mt-1 max-h-60 w-full overflow-y-auto rounded-lg border border-line bg-surface p-1 shadow-lg"
            >
              <p v-if="filteredResepItems.length === 0" class="px-3 py-2 text-xs text-fg-muted">
                Obat / Paket tidak ditemukan.
              </p>
              <button
                v-for="item in filteredResepItems"
                v-else
                :key="item.code"
                type="button"
                class="flex w-full items-center justify-between gap-2 rounded-md px-3 py-2 text-left text-xs hover:bg-canvas"
                @click="pickResepItem(item)"
              >
                <span>
                  <strong class="font-mono text-primary">{{ item.code }}</strong> {{ item.name }}
                </span>
                <span class="font-mono text-fg-muted">{{ formatCurrencyIDR(verifiedPriceOrNull(item.price)) }}</span>
              </button>
            </div>
          </div>

          <div class="md:col-span-4">
            <ClinicalSelect id="resep-warehouse-select" v-model="resepWarehouse" :options="warehouseOptions" />
          </div>
          <div class="md:col-span-2">
            <ClinicalSelect id="resep-mode-select" v-model="resepMode" :options="MODE_OPTIONS" />
          </div>
        </div>

        <BaseAlert v-if="hasPersistedPharmacy" tone="info">
          Baris resep yang sudah dikirim ke server bersifat baca saja sampai API perubahan resep tersedia. Anda tetap dapat menambahkan obat baru lewat kolom pencarian di atas.
        </BaseAlert>

        <BaseDataTable
          size="sm"
          :columns="PHARMACY_COLUMNS"
          :rows="orders.pharmacy || []"
          caption="Daftar order resep pasien"
        >
          <template #empty>
            <BaseEmptyState
              :framed="false"
              :icon="Inbox"
              title="Belum ada obat ditambahkan ke resep"
              description="Cari obat atau paket obat pada pencarian di atas untuk membuat resep."
            />
          </template>
          <template #cell-name="{ row }">
            <div class="flex flex-wrap items-center gap-1.5">
              <span class="font-semibold text-fg">{{ row.name }}</span>
              <BaseBadge v-if="isPharmacyRowPersisted(row)" tone="success">
                Tersimpan di Server
              </BaseBadge>
              <BaseBadge v-if="isPharmacyRowPersisted(row)" tone="neutral">
                Baca Saja
              </BaseBadge>
            </div>
            <div class="text-xs text-fg-muted">
              {{ row.warehouse || warehouseOptions[0] }} &bull; {{ row.mode || 'Satuan' }} &bull;
              <span class="font-mono">{{ formatCurrencyIDR(verifiedPriceOrNull(row.price)) }}</span>
            </div>
          </template>
          <template #cell-signa="{ row }">
            <select
              :value="row.signa"
              :disabled="disabled || isPharmacyRowPersisted(row)"
              :title="isPharmacyRowPersisted(row) ? 'Signa resep yang sudah dikirim bersifat baca saja' : 'Signa'"
              aria-label="Signa"
              :class="fieldControlClass()"
              @change="updatePharmacyRow(row, { signa: $event.target.value })"
            >
              <option v-if="!row.signa" value="">&mdash;</option>
              <option v-for="sg in rowSignaOptions(row)" :key="sg" :value="sg">{{ sg }}</option>
            </select>
          </template>
          <template #cell-qty="{ row }">
            <BaseInput
              type="number"
              min="1"
              aria-label="Jumlah Obat"
              :disabled="disabled || isPharmacyRowPersisted(row)"
              :readonly="isPharmacyRowPersisted(row)"
              :title="isPharmacyRowPersisted(row) ? 'Jumlah resep yang sudah dikirim bersifat baca saja' : 'Jumlah obat'"
              :model-value="String(row.qty ?? row.quantity ?? 1)"
              @update:model-value="updatePharmacyRow(row, { qty: Math.max(1, Number($event) || 1), quantity: Math.max(1, Number($event) || 1) })"
            />
          </template>
          <template #cell-unit="{ row }">
            <span class="text-fg">{{ row.unit || 'Tablet' }}</span>
          </template>
          <template #cell-usage_rule="{ row }">
            <select
              :value="row.usage_rule"
              :disabled="disabled || isPharmacyRowPersisted(row)"
              :title="isPharmacyRowPersisted(row) ? 'Aturan pakai resep yang sudah dikirim bersifat baca saja' : 'Aturan Pakai'"
              aria-label="Aturan Pakai"
              :class="fieldControlClass()"
              @change="updatePharmacyRow(row, { usage_rule: $event.target.value, instruction: $event.target.value })"
            >
              <option v-if="!row.usage_rule" value="">&mdash;</option>
              <option v-for="ur in rowUsageRuleOptions(row)" :key="ur" :value="ur">{{ ur }}</option>
            </select>
          </template>
          <template #cell-note="{ row }">
            <BaseInput
              :model-value="row.note ?? row.notes ?? ''"
              placeholder="Catatan..."
              aria-label="Catatan Obat"
              :disabled="disabled || isPharmacyRowPersisted(row)"
              :readonly="isPharmacyRowPersisted(row)"
              :title="isPharmacyRowPersisted(row) ? 'Catatan resep yang sudah dikirim bersifat baca saja' : 'Catatan obat'"
              @update:model-value="updatePharmacyRow(row, { note: $event, notes: $event })"
            />
          </template>
          <template #cell-actions="{ row }">
            <BaseButton
              size="icon"
              variant="ghost-danger"
              :disabled="disabled || isPharmacyRowPersisted(row)"
              :aria-label="isPharmacyRowPersisted(row) ? 'Item resep terkunci (baca saja)' : 'Hapus item resep'"
              :title="isPharmacyRowPersisted(row) ? 'Baris resep yang sudah dikirim bersifat baca saja' : 'Hapus item resep'"
              @click="removePharmacyRow(row)"
            >
              <Trash2 class="size-4" aria-hidden="true" />
            </BaseButton>
          </template>
        </BaseDataTable>
      </div>
    </section>

    <ExaminationResepRacikanSection
      :racikan-orders="orders.racikan || []"
      :medicines-catalog="medicinesCatalog"
      :warehouse-options="warehouseOptions"
      :signa-options="signaOptions"
      :usage-rule-options="usageRuleOptions"
      :can-save="canSaveRacikan"
      :save-error="racikanSaveError"
      @add-racikan="emit('add-order', { bucket: 'racikan', entry: $event })"
      @remove-racikan="emit('remove-order', { bucket: 'racikan', id: $event })"
    />

    <BaseAlert v-if="saveState.onlyDraftRacikan" tone="warning">
      Resep racikan saat ini berstatus draf sementara karena API penyimpanan racikan ke server belum tersedia.
    </BaseAlert>

    <div class="flex justify-center">
      <BaseButton
        type="button"
        variant="primary"
        :loading="saving"
        :disabled="saveButtonDisabled"
        :title="saveButtonTitle"
        @click="emit('save-resep')"
      >
        <Save class="size-4" aria-hidden="true" />
        <span>Simpan Resep</span>
      </BaseButton>
    </div>
  </div>
</template>
