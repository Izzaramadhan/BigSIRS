<script setup>
import { computed, ref, watch } from 'vue'
import { Inbox, Save, Trash2 } from 'lucide-vue-next'
import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseBadge from '@/components/ui/BaseBadge.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseEmptyState from '@/components/ui/BaseEmptyState.vue'
import { verifiedPriceOrNull } from '@/composables/examination/examination.helpers'

const props = defineProps({
  orders: {
    type: Object,
    required: true,
  },
  radiologyCatalog: {
    type: Object,
    default: () => ({ umum: [], koas: [] }),
  },
  radiologyHistory: {
    type: Array,
    default: () => [],
  },
  saving: {
    type: Boolean,
    default: false,
  },
})

const emit = defineEmits(['save-radiology-order', 'remove-order'])

const selectedCodes = ref([])
const sectionErrors = ref({ umum: '', koas: '' })

const sectionsConfig = computed(() => [
  {
    key: 'umum',
    title: 'ORDER ITEM RADIOLOGI UMUM/RESIDEN',
    keterangan: 'Umum/Residen',
    categories: Array.isArray(props.radiologyCatalog?.umum) ? props.radiologyCatalog.umum : [],
  },
  {
    key: 'koas',
    title: 'ORDER ITEM RADIOLOGI KOAS',
    keterangan: 'Koas',
    categories: Array.isArray(props.radiologyCatalog?.koas) ? props.radiologyCatalog.koas : [],
  },
])

const catalogFlatMap = computed(() => {
  const map = new Map()
  sectionsConfig.value.forEach((sec) => {
    sec.categories.forEach((cat) => {
      cat.items.forEach((it) => {
        map.set(it.code, {
          item_id: Number.isInteger(Number(it.item_id ?? it.id)) ? Number(it.item_id ?? it.id) : 0,
          code: it.code,
          name: it.name,
          category: cat.category,
          section: sec.key,
          keterangan: sec.keterangan,
          price: verifiedPriceOrNull(it.price),
        })
      })
    })
  })
  return map
})

function resolveEntryCode(entry) {
  if (!entry) return null
  if (entry.code && catalogFlatMap.value.has(entry.code)) return entry.code
  const entryName = String(entry.item || entry.name || '').trim().toLowerCase()
  for (const [key, meta] of catalogFlatMap.value.entries()) {
    if (entry.order_id && Number(meta.item_id) === Number(entry.order_id)) return key
    if (entryName && meta.name.trim().toLowerCase() === entryName) return key
  }
  return null
}

watch(
  () => [props.orders?.radiology, props.radiologyCatalog],
  ([existingRad]) => {
    const nextCodes = Array.isArray(existingRad) ? existingRad.map(resolveEntryCode).filter(Boolean) : []
    selectedCodes.value = Array.from(new Set(nextCodes))
  },
  { immediate: true },
)

const selectedRows = computed(() =>
  selectedCodes.value.map((code) => catalogFlatMap.value.get(code)).filter(Boolean),
)

const countSelectedBySection = (sectionKey) =>
  selectedRows.value.filter((row) => row.section === sectionKey).length

function toggleItem(code, sectionKey) {
  sectionErrors.value = { ...sectionErrors.value, [sectionKey]: '' }
  selectedCodes.value = selectedCodes.value.includes(code)
    ? selectedCodes.value.filter((c) => c !== code)
    : [...selectedCodes.value, code]
}

function handleRemoveRow(code) {
  selectedCodes.value = selectedCodes.value.filter((c) => c !== code)
  const existing = (props.orders?.radiology || []).find((entry) => resolveEntryCode(entry) === code)
  if (existing) emit('remove-order', { bucket: 'radiology', id: existing.id })
}

function handleSaveSection(sec) {
  const sectionRows = selectedRows.value.filter((row) => row.section === sec.key)
  if (sectionRows.length === 0) {
    sectionErrors.value = {
      ...sectionErrors.value,
      [sec.key]: `Pilih minimal 1 pemeriksaan pada ${sec.title}.`,
    }
    return
  }

  sectionErrors.value = { ...sectionErrors.value, [sec.key]: '' }
  const entries = sectionRows.map((row, idx) => ({
    id: `RAD-${Date.now()}-${idx}-${row.code}`,
    item_id: row.item_id,
    code: row.code,
    item: row.name,
    name: row.name,
    category: row.category,
    section: sec.key,
    note: sec.keterangan,
    price: row.price,
    priority: 'Rutin',
  }))

  emit('save-radiology-order', {
    section: sec.key,
    sectionTitle: sec.title,
    entries,
  })
}
</script>

<template>
  <div class="space-y-5">
    <section class="overflow-hidden rounded-xl border border-line bg-surface">
      <header class="border-b border-line bg-canvas px-5 py-3">
        <h3 class="text-sm font-bold tracking-wide text-fg">RIWAYAT RADIOLOGI</h3>
      </header>
      <div class="p-4">
        <BaseEmptyState
          v-if="radiologyHistory.length === 0"
          :framed="false"
          :icon="Inbox"
          title="Belum ada riwayat pemeriksaan radiologi"
          description="Riwayat pemeriksaan radiologi sebelumnya akan tampil di sini bila tersedia."
        />
        <ul v-else class="space-y-2 text-xs text-fg">
          <li v-for="hist in radiologyHistory" :key="hist.id" class="rounded-lg border border-line bg-canvas px-3 py-2">
            <strong class="font-mono">{{ hist.date }}</strong> &mdash; {{ hist.unit }} ({{ hist.items.join(', ') }})
          </li>
        </ul>
      </div>
    </section>

    <section class="overflow-hidden rounded-xl border border-line bg-surface">
      <header class="border-b border-line bg-canvas px-5 py-3">
        <h3 class="text-sm font-bold tracking-wide text-fg">RINGKASAN ORDER RADIOLOGI</h3>
      </header>
      <div class="overflow-x-auto p-4">
        <BaseEmptyState v-if="selectedRows.length === 0" :framed="false" :icon="Inbox" title="Belum ada item radiologi dipilih" description="Centang item radiologi yang diinginkan di bagian bawah." />
        <table v-else class="w-full border-collapse text-sm">
          <thead class="bg-canvas text-xs uppercase text-fg-muted">
            <tr>
              <th class="w-12 border-b border-line px-3 py-2 text-center">No</th>
              <th class="border-b border-line px-3 py-2 text-left">Pemeriksaan</th>
              <th class="border-b border-line px-3 py-2 text-left">Kategori</th>
              <th class="border-b border-line px-3 py-2 text-left">Keterangan</th>
              <th class="w-20 border-b border-line px-3 py-2 text-center">Aksi</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-line">
            <tr v-for="(row, idx) in selectedRows" :key="row.code">
              <td class="px-3 py-2 text-center font-mono text-xs text-fg-muted">{{ idx + 1 }}</td>
              <td class="px-3 py-2 font-semibold text-fg">{{ row.name }}</td>
              <td class="px-3 py-2 text-fg-muted">{{ row.category }}</td>
              <td class="px-3 py-2"><BaseBadge :tone="row.section === 'koas' ? 'warning' : 'primary'">{{ row.keterangan }}</BaseBadge></td>
              <td class="px-3 py-2 text-center">
                <BaseButton size="icon" variant="ghost-danger" aria-label="Hapus item radiologi" @click="handleRemoveRow(row.code)">
                  <Trash2 class="size-4" aria-hidden="true" />
                </BaseButton>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>

    <section v-for="sec in sectionsConfig" :key="sec.key" :data-section="sec.key" class="overflow-hidden rounded-xl border border-line bg-surface">
      <header class="flex items-center justify-between border-b border-line bg-canvas px-5 py-3">
        <h3 class="text-sm font-bold tracking-wide text-fg">{{ sec.title }}</h3>
        <BaseBadge v-if="countSelectedBySection(sec.key) > 0" tone="primary">
          {{ countSelectedBySection(sec.key) }} Dipilih
        </BaseBadge>
      </header>

      <div class="space-y-4 p-5">
        <BaseEmptyState v-if="sec.categories.length === 0" :framed="false" :icon="Inbox" title="Item belum tersedia" description="Item pemeriksaan radiologi pada kategori ini belum tersedia di master data." />

        <div v-else class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3">
          <div v-for="cat in sec.categories" :key="cat.id" class="space-y-2 rounded-lg border border-line bg-canvas/40 p-3.5">
            <p class="border-b border-line pb-1.5 text-xs font-bold uppercase text-fg">{{ cat.category }}</p>
            <label v-for="item in cat.items" :key="item.code" class="flex cursor-pointer items-center gap-2 text-sm text-fg">
              <input type="checkbox" :value="item.code" :checked="selectedCodes.includes(item.code)" @change="toggleItem(item.code, sec.key)" />
              <span>{{ item.name }}</span>
            </label>
          </div>
        </div>

        <BaseAlert v-if="sectionErrors[sec.key]" tone="danger">{{ sectionErrors[sec.key] }}</BaseAlert>

        <div class="flex justify-center">
          <BaseButton variant="primary" :loading="saving" @click="handleSaveSection(sec)">
            <Save class="size-4" aria-hidden="true" />
            <span>Simpan Order {{ sec.keterangan }}</span>
          </BaseButton>
        </div>
      </div>
    </section>
  </div>
</template>
