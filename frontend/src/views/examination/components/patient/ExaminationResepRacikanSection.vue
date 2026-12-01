<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { LayoutGrid, Plus, Search, Trash2 } from 'lucide-vue-next'
import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseBadge from '@/components/ui/BaseBadge.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseDataTable from '@/components/ui/BaseDataTable.vue'
import BaseEmptyState from '@/components/ui/BaseEmptyState.vue'
import BaseField from '@/components/ui/BaseField.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseTextarea from '@/components/ui/BaseTextarea.vue'
import { fieldControlClass } from '@/components/ui/fieldControlClass'
import {
  formatCurrencyIDR,
  isPersistedOrderRow,
  verifiedPriceOrNull,
} from '@/composables/examination/examination.helpers'
import ClinicalSelect from './ClinicalSelect.vue'

const props = defineProps({
  racikanOrders: {
    type: Array,
    default: () => [],
  },
  medicinesCatalog: {
    type: Array,
    default: () => [],
  },
  warehouseOptions: {
    type: Array,
    default: () => [],
  },
  signaOptions: {
    type: Array,
    default: () => [],
  },
  usageRuleOptions: {
    type: Array,
    default: () => [],
  },
  canSave: {
    type: Boolean,
    default: false,
  },
  saveError: {
    type: String,
    default: '',
  },
})

const emit = defineEmits(['add-racikan', 'remove-racikan'])

const isRacikanRowPersisted = (row) => isPersistedOrderRow(row, 'racikan')

const allRacikanPersisted = computed(
  () =>
    props.canSave &&
    props.racikanOrders.length > 0 &&
    props.racikanOrders.every((r) => isRacikanRowPersisted(r)),
)

const racikanStatusLabel = computed(() => {
  if (!props.canSave) return 'Draf Sementara'
  return allRacikanPersisted.value ? 'Tersimpan di Server' : 'Draf Sementara'
})

const RACIKAN_ORDER_COLUMNS = [
  { key: 'name', label: 'Nama Racikan' },
  { key: 'signa', label: 'Signa' },
  { key: 'qty', label: 'Jumlah', class: 'font-mono' },
  { key: 'ingredients', label: 'Komposisi' },
  { key: 'total_price', label: 'Estimasi Harga', class: 'font-mono font-bold' },
  { key: 'status', label: 'Status' },
  { key: 'actions', label: 'Aksi', align: 'center', class: 'w-20' },
]

const RACIKAN_INGREDIENT_COLUMNS = [
  { key: 'name', label: 'Obat Komposisi' },
  { key: 'qty', label: 'Jumlah', class: 'w-24' },
  { key: 'subtotal', label: 'Subtotal', class: 'font-mono font-bold' },
  { key: 'actions', label: '#', align: 'center', class: 'w-16' },
]

const racikanErr = ref('')
const racikanSearch = ref('')
const racikanWarehouse = ref(props.warehouseOptions[0] || 'Gudang Utama')
const showRacikanSuggestions = ref(false)
const racikanSearchRef = ref(null)

const racikanDraft = ref({
  name: '',
  signa: '',
  qty: '',
  usage_rule: '',
  note: '',
  ingredients: [],
})

const filteredRacikanMeds = computed(() => {
  const q = racikanSearch.value.trim().toLowerCase()
  if (!q) return props.medicinesCatalog
  return props.medicinesCatalog.filter(
    (item) => item.code.toLowerCase().includes(q) || item.name.toLowerCase().includes(q),
  )
})

const racikanComputedPriceValue = computed(() => {
  let hasVerifiedPrice = false
  let total = 0
  for (const item of racikanDraft.value.ingredients) {
    const p = verifiedPriceOrNull(item.price)
    if (p !== null) {
      hasVerifiedPrice = true
      total += (Number(item.qty) || 0) * p
    }
  }
  return hasVerifiedPrice ? total : null
})

function pickRacikanIngredient(item) {
  const existing = racikanDraft.value.ingredients.find((i) => i.code === item.code)
  if (existing) {
    existing.qty = (Number(existing.qty) || 1) + 1
  } else {
    racikanDraft.value.ingredients.push({
      id: `ING-${Date.now()}-${Math.random().toString(36).slice(2, 6)}`,
      code: item.code,
      name: item.name,
      qty: 1,
      unit: item.unit || 'Tablet',
      price: verifiedPriceOrNull(item.price),
      warehouse: racikanWarehouse.value,
    })
  }
  racikanSearch.value = ''
  showRacikanSuggestions.value = false
}

function handleAddRacikanOrder() {
  if (!racikanDraft.value.name.trim()) {
    racikanErr.value = 'Nama racikan wajib diisi sebelum menambahkan ke list order racikan.'
    return
  }
  if (racikanDraft.value.ingredients.length === 0) {
    racikanErr.value = 'Pilih minimal 1 obat komposisi racikan pada tabel di sebelah kanan.'
    return
  }
  racikanErr.value = ''

  emit('add-racikan', {
    id: `RCK-${Date.now()}`,
    name: racikanDraft.value.name.trim(),
    signa: racikanDraft.value.signa || props.signaOptions[0] || '3 x 1',
    qty: Math.max(1, Number(racikanDraft.value.qty) || 1),
    usage_rule: racikanDraft.value.usage_rule || props.usageRuleOptions[0] || 'Sesudah makan',
    note: racikanDraft.value.note.trim() || '-',
    total_price: racikanComputedPriceValue.value,
    ingredients: racikanDraft.value.ingredients.map((i) => ({ ...i })),
  })

  racikanDraft.value = { name: '', signa: '', qty: '', usage_rule: '', note: '', ingredients: [] }
}

function handleDocClick(e) {
  if (racikanSearchRef.value && !racikanSearchRef.value.contains(e.target)) {
    showRacikanSuggestions.value = false
  }
}

onMounted(() => document.addEventListener('click', handleDocClick))
onBeforeUnmount(() => document.removeEventListener('click', handleDocClick))
</script>

<template>
  <div class="space-y-4">
    <section v-if="racikanOrders.length > 0" class="overflow-hidden rounded-xl border border-line bg-surface">
      <header class="flex flex-wrap items-center justify-between gap-2 border-b border-line bg-canvas px-5 py-3">
        <div class="flex items-center gap-2">
          <LayoutGrid class="size-4 text-primary" aria-hidden="true" />
          <h4 class="text-sm font-bold text-fg">List Order Racikan</h4>
          <BaseBadge tone="primary">{{ racikanOrders.length }} Racikan</BaseBadge>
        </div>
        <BaseBadge :tone="allRacikanPersisted ? 'success' : 'warning'" role="status">
          {{ racikanStatusLabel }}
        </BaseBadge>
      </header>

      <div class="p-4">
        <BaseDataTable
          size="sm"
          :columns="RACIKAN_ORDER_COLUMNS"
          :rows="racikanOrders"
          caption="Daftar order resep racikan"
        >
          <template #cell-name="{ row }">
            <span class="font-semibold text-fg">{{ row.name }}</span>
          </template>
          <template #cell-signa="{ row }">
            <span>{{ row.signa }} ({{ row.usage_rule }})</span>
          </template>
          <template #cell-ingredients="{ row }">
            <div v-for="ing in row.ingredients" :key="ing.id">{{ ing.name }} ({{ ing.qty }} {{ ing.unit }})</div>
          </template>
          <template #cell-total_price="{ row }">
            {{ formatCurrencyIDR(row.total_price) }}
          </template>
          <template #cell-status="{ row }">
            <BaseBadge :tone="canSave && isRacikanRowPersisted(row) ? 'success' : 'warning'">
              {{ canSave && isRacikanRowPersisted(row) ? 'Tersimpan di Server' : 'Draf Sementara' }}
            </BaseBadge>
          </template>
          <template #cell-actions="{ row }">
            <BaseButton
              size="icon"
              variant="ghost-danger"
              :disabled="isRacikanRowPersisted(row)"
              :aria-label="isRacikanRowPersisted(row) ? 'Item racikan terkunci (baca saja)' : 'Hapus racikan'"
              :title="isRacikanRowPersisted(row) ? 'Racikan yang sudah dikirim bersifat baca saja' : 'Hapus racikan'"
              @click="!isRacikanRowPersisted(row) && emit('remove-racikan', row.id)"
            >
              <Trash2 class="size-3.5" aria-hidden="true" />
            </BaseButton>
          </template>
        </BaseDataTable>
      </div>
    </section>

    <section class="rounded-xl border border-line bg-surface">
      <header class="flex flex-wrap items-center justify-between gap-2 border-b border-line bg-canvas px-5 py-3">
        <div class="flex items-center gap-2">
          <LayoutGrid class="size-4 text-primary" aria-hidden="true" />
          <h4 class="text-sm font-bold text-fg">FORM RACIKAN</h4>
          <BaseBadge v-if="racikanOrders.length === 0" :tone="canSave ? 'success' : 'warning'" role="status">
            {{ racikanStatusLabel }}
          </BaseBadge>
        </div>
        <BaseButton variant="secondary" size="sm" @click="handleAddRacikanOrder">
          <Plus class="size-3.5" aria-hidden="true" />
          <span>Tambah Racikan</span>
        </BaseButton>
      </header>

      <div class="space-y-4 p-5">
        <BaseAlert v-if="!canSave" tone="warning">
          API penyimpanan resep racikan ke server belum tersedia. Resep racikan hanya bersifat draf sementara dan belum tersimpan permanen jika halaman dimuat ulang.
        </BaseAlert>
        <BaseAlert v-else-if="saveError" tone="danger">{{ saveError }}</BaseAlert>
        <BaseAlert v-if="racikanErr" tone="danger">{{ racikanErr }}</BaseAlert>

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-12">
          <div class="space-y-3 lg:col-span-5">
            <BaseField id="racikan-name" v-slot="field" label="Nama Racikan">
              <BaseInput v-bind="field" v-model="racikanDraft.name" placeholder="Nama racikan" />
            </BaseField>

            <div class="grid grid-cols-2 gap-3">
              <div>
                <label for="racikan-signa" class="mb-1 block text-xs font-medium text-fg">Signa</label>
                <select id="racikan-signa" v-model="racikanDraft.signa" :class="fieldControlClass()">
                  <option value="">-- pilih --</option>
                  <option v-for="sg in signaOptions" :key="sg" :value="sg">{{ sg }}</option>
                </select>
              </div>
              <BaseField id="racikan-qty" v-slot="field" label="Jumlah">
                <BaseInput v-bind="field" v-model="racikanDraft.qty" type="number" min="1" placeholder="1" />
              </BaseField>
            </div>

            <div class="grid grid-cols-2 gap-3">
              <div>
                <label for="racikan-usage" class="mb-1 block text-xs font-medium text-fg">Aturan Pakai</label>
                <select id="racikan-usage" v-model="racikanDraft.usage_rule" :class="fieldControlClass()">
                  <option value="">-- pilih --</option>
                  <option v-for="ur in usageRuleOptions" :key="ur" :value="ur">{{ ur }}</option>
                </select>
              </div>
              <BaseField id="racikan-price" v-slot="field" label="Estimasi Harga">
                <BaseInput v-bind="field" :model-value="formatCurrencyIDR(racikanComputedPriceValue)" readonly />
              </BaseField>
            </div>

            <BaseField id="racikan-note" v-slot="field" label="Catatan Racikan">
              <BaseTextarea v-bind="field" v-model="racikanDraft.note" :rows="2" placeholder="Catatan" />
            </BaseField>
          </div>

          <div class="space-y-3 lg:col-span-7">
            <div class="flex flex-col gap-3 sm:flex-row">
              <div ref="racikanSearchRef" class="relative flex-1">
                <div class="flex gap-2">
                  <BaseInput
                    id="cari-obat-racikan"
                    v-model="racikanSearch"
                    placeholder="Cari obat komposisi racikan..."
                    aria-label="Cari Obat Racikan"
                    @focus="showRacikanSuggestions = true"
                    @input="showRacikanSuggestions = true"
                  />
                  <BaseButton variant="secondary" aria-label="Cari Obat Racikan" @click="showRacikanSuggestions = !showRacikanSuggestions">
                    <Search class="size-4" aria-hidden="true" />
                  </BaseButton>
                </div>
                <div v-if="showRacikanSuggestions" class="absolute left-0 z-40 mt-1 max-h-56 w-full overflow-y-auto rounded-lg border border-line bg-surface p-1 shadow-lg">
                  <p v-if="filteredRacikanMeds.length === 0" class="px-3 py-2 text-xs text-fg-muted">Obat tidak ditemukan.</p>
                  <button
                    v-for="item in filteredRacikanMeds"
                    v-else
                    :key="item.code"
                    type="button"
                    class="flex w-full items-center justify-between gap-2 rounded-md px-3 py-2 text-left text-xs hover:bg-canvas"
                    @click="pickRacikanIngredient(item)"
                  >
                    <span><strong class="font-mono text-primary">{{ item.code }}</strong> {{ item.name }}</span>
                    <span class="font-mono text-fg-muted">{{ formatCurrencyIDR(verifiedPriceOrNull(item.price)) }}</span>
                  </button>
                </div>
              </div>
              <div class="sm:w-44">
                <ClinicalSelect id="racikan-warehouse-select" v-model="racikanWarehouse" :options="warehouseOptions" />
              </div>
            </div>

            <BaseDataTable
              size="sm"
              :columns="RACIKAN_INGREDIENT_COLUMNS"
              :rows="racikanDraft.ingredients"
              caption="Komposisi obat racikan"
            >
              <template #empty>
                <BaseEmptyState
                  :framed="false"
                  :icon="LayoutGrid"
                  title="Belum ada komposisi racikan dipilih"
                  description="Cari dan pilih obat pada kolom di atas untuk menambah komposisi racikan."
                />
              </template>
              <template #cell-name="{ row }">
                <div class="font-semibold text-fg">{{ row.name }}</div>
                <div class="font-mono text-fg-muted">{{ formatCurrencyIDR(verifiedPriceOrNull(row.price)) }} / {{ row.unit }}</div>
              </template>
              <template #cell-qty="{ row }">
                <BaseInput v-model.number="row.qty" type="number" min="1" aria-label="Jumlah Komposisi Obat" />
              </template>
              <template #cell-subtotal="{ row }">
                {{ verifiedPriceOrNull(row.price) === null ? '—' : formatCurrencyIDR((Number(row.qty) || 0) * verifiedPriceOrNull(row.price)) }}
              </template>
              <template #cell-actions="{ row }">
                <BaseButton size="icon" variant="ghost-danger" aria-label="Hapus komposisi" @click="racikanDraft.ingredients = racikanDraft.ingredients.filter((i) => i.id !== row.id)">
                  <Trash2 class="size-3.5" aria-hidden="true" />
                </BaseButton>
              </template>
            </BaseDataTable>
          </div>
        </div>
      </div>
    </section>
  </div>
</template>
