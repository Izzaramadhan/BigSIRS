<script setup>
import { computed, ref, watch } from 'vue'
import { Inbox, Save, Trash2 } from 'lucide-vue-next'
import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseBadge from '@/components/ui/BaseBadge.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseDataTable from '@/components/ui/BaseDataTable.vue'
import BaseEmptyState from '@/components/ui/BaseEmptyState.vue'
import {
  isPersistedOrderRow,
  resolveOrderCatalogCode,
  verifiedPriceOrNull,
} from '@/composables/examination/examination.helpers'
import ClinicalSelect from './ClinicalSelect.vue'

const props = defineProps({
  orders: {
    type: Object,
    required: true,
  },
  labCatalog: {
    type: Array,
    default: () => [],
  },
  doctors: {
    type: Array,
    default: () => [],
  },
  labDpjpDoctors: {
    type: Array,
    default: () => [],
  },
  labStaff: {
    type: Array,
    default: () => [],
  },
  labHistory: {
    type: Array,
    default: () => [],
  },
  defaultDoctor: {
    type: String,
    default: '',
  },
  saving: {
    type: Boolean,
    default: false,
  },
  disabled: {
    type: Boolean,
    default: false,
  },
})

const emit = defineEmits(['save-lab-order', 'remove-order'])

const draftCodes = ref([])
const doctor = ref('')
const labDpjp = ref('')
const labStaffMember = ref('')
const localErr = ref('')

const doctorOptions = computed(() => {
  const base = Array.isArray(props.doctors) ? [...props.doctors] : []
  if (props.defaultDoctor && props.defaultDoctor !== '-' && props.defaultDoctor !== '—' && !base.includes(props.defaultDoctor)) {
    base.unshift(props.defaultDoctor)
  }
  return base
})

const categoryColumns = computed(() => [
  props.labCatalog.filter((cat) => cat.column === 'left'),
  props.labCatalog.filter((cat) => cat.column === 'right'),
])

const catalogFlatMap = computed(() => {
  const map = new Map()
  props.labCatalog.forEach((cat) => {
    if (!Array.isArray(cat.items) || cat.items.length === 0) {
      map.set(cat.id, {
        item_id: Number.isInteger(Number(cat.group_id)) ? Number(cat.group_id) : 0,
        code: cat.id,
        name: cat.category,
        category: cat.category,
        price: verifiedPriceOrNull(cat.price),
      })
    } else {
      cat.items.forEach((it) => {
        map.set(it.code, {
          item_id: Number.isInteger(Number(it.item_id ?? it.id)) ? Number(it.item_id ?? it.id) : 0,
          code: it.code,
          name: it.name,
          category: cat.category,
          price: verifiedPriceOrNull(it.price ?? cat.price),
        })
      })
    }
  })
  return map
})

const resolveEntryCode = (entry) => resolveOrderCatalogCode(entry, catalogFlatMap.value)

const persistedEntries = computed(() =>
  (Array.isArray(props.orders?.lab) ? props.orders.lab : []).filter((entry) =>
    isPersistedOrderRow(entry, 'lab'),
  ),
)

const hasPersistedLab = computed(() => persistedEntries.value.length > 0)

const persistedCodeSet = computed(() => {
  const codes = new Set()
  persistedEntries.value.forEach((entry) => {
    const code = resolveEntryCode(entry)
    if (code) codes.add(code)
  })
  return codes
})

const isCodePersisted = (code) => Boolean(code && persistedCodeSet.value.has(code))

watch(
  () => [props.defaultDoctor, props.doctors],
  ([defDoc]) => {
    if (!doctor.value && defDoc && defDoc !== '-' && defDoc !== '—') {
      doctor.value = defDoc
    } else if (!doctor.value && doctorOptions.value.length > 0) {
      doctor.value = doctorOptions.value[0]
    }
  },
  { immediate: true },
)

watch(
  () => props.orders?.lab,
  (existingLab) => {
    const list = Array.isArray(existingLab) ? existingLab : []
    const nextDraftCodes = list
      .filter((entry) => !isPersistedOrderRow(entry, 'lab'))
      .map(resolveEntryCode)
      .filter((code) => Boolean(code) && !isCodePersisted(code))
    draftCodes.value = Array.from(new Set(nextDraftCodes))

    if (list.length > 0) {
      const firstMeta = list.find((e) => e.doctor || e.lab_dpjp || e.lab_staff)
      if (firstMeta) {
        if (firstMeta.doctor) doctor.value = firstMeta.doctor
        if (firstMeta.lab_dpjp) labDpjp.value = firstMeta.lab_dpjp
        if (firstMeta.lab_staff) labStaffMember.value = firstMeta.lab_staff
      }
    }
  },
  { immediate: true },
)

const selectedCodes = computed(() =>
  Array.from(new Set([...persistedCodeSet.value, ...draftCodes.value])),
)

const persistedRows = computed(() => {
  const rows = []
  const seenKeys = new Set()
  persistedEntries.value.forEach((entry, idx) => {
    const code = resolveEntryCode(entry)
    const meta = code ? catalogFlatMap.value.get(code) : null
    const row = meta
      ? { ...meta, persisted: true }
      : {
          item_id: Number.isInteger(Number(entry.item_id)) ? Number(entry.item_id) : 0,
          code: String(entry.code || entry.id || entry.order_id || `PERSISTED-LAB-${idx}`),
          name: entry.name || entry.item || 'Order Lab',
          category: entry.category || 'Laboratorium',
          price: verifiedPriceOrNull(entry.price),
          persisted: true,
        }
    const dedupeKey = `${row.code}|${String(row.name).trim().toLowerCase()}`
    if (!seenKeys.has(dedupeKey)) {
      seenKeys.add(dedupeKey)
      rows.push(row)
    }
  })
  return rows
})

const draftRows = computed(() =>
  draftCodes.value
    .filter((code) => !isCodePersisted(code))
    .map((code) => catalogFlatMap.value.get(code))
    .filter(Boolean)
    .map((meta) => ({ ...meta, persisted: false })),
)

const selectedRows = computed(() => [...persistedRows.value, ...draftRows.value])

const allLabSubmittedReadOnly = computed(() => hasPersistedLab.value && draftRows.value.length === 0)

const LAB_SUMMARY_COLUMNS = [
  { key: 'no', label: 'No', align: 'center', class: 'w-12' },
  { key: 'name', label: 'Pemeriksaan' },
  { key: 'category', label: 'Kategori' },
  { key: 'actions', label: 'Aksi', align: 'center', class: 'w-20' },
]

const getCategoryItemCodes = (cat) => (cat.items.length === 0 ? [cat.id] : cat.items.map((it) => it.code))
const isCategoryAllChecked = (cat) => {
  const codes = getCategoryItemCodes(cat)
  return codes.length > 0 && codes.every((c) => selectedCodes.value.includes(c))
}
const isCategoryAllPersisted = (cat) => {
  const codes = getCategoryItemCodes(cat)
  return codes.length > 0 && codes.every((c) => isCodePersisted(c))
}

function toggleCategory(cat) {
  localErr.value = ''
  const toggleableCodes = getCategoryItemCodes(cat).filter((c) => !isCodePersisted(c))
  if (toggleableCodes.length === 0) return
  if (toggleableCodes.every((c) => draftCodes.value.includes(c))) {
    draftCodes.value = draftCodes.value.filter((c) => !toggleableCodes.includes(c))
  } else {
    draftCodes.value = Array.from(new Set([...draftCodes.value, ...toggleableCodes]))
  }
}

function toggleItem(code) {
  if (isCodePersisted(code)) return
  localErr.value = ''
  draftCodes.value = draftCodes.value.includes(code)
    ? draftCodes.value.filter((c) => c !== code)
    : [...draftCodes.value, code]
}

function handleRemoveRow(rowOrCode) {
  const code = typeof rowOrCode === 'object' ? rowOrCode?.code : rowOrCode
  if ((typeof rowOrCode === 'object' && rowOrCode?.persisted) || isCodePersisted(code)) return
  draftCodes.value = draftCodes.value.filter((c) => c !== code)
  const existing = (props.orders?.lab || []).find(
    (entry) => !isPersistedOrderRow(entry, 'lab') && resolveEntryCode(entry) === code,
  )
  if (existing) emit('remove-order', { bucket: 'lab', id: existing.id })
}

function handleSaveLab() {
  if (props.disabled || props.saving || allLabSubmittedReadOnly.value) return
  if (draftRows.value.length === 0) {
    localErr.value = 'Pilih minimal 1 pemeriksaan pada daftar ORDER LABORATORIUM.'
    return
  }
  if (!doctor.value) {
    localErr.value = 'Dokter pengirim wajib dipilih.'
    return
  }
  if (!labDpjp.value) {
    localErr.value = 'DPJP Laboratorium wajib dipilih.'
    return
  }
  if (!labStaffMember.value) {
    localErr.value = 'Staf Laboratorium Klinis wajib dipilih.'
    return
  }

  localErr.value = ''
  const entries = draftRows.value.map((row, idx) => ({
    id: `LAB-${Date.now()}-${idx}-${row.code}`,
    item_id: row.item_id,
    code: row.code,
    item: row.name,
    name: row.name,
    category: row.category,
    price: row.price,
    priority: 'Rutin',
    doctor: doctor.value,
    lab_dpjp: labDpjp.value,
    lab_staff: labStaffMember.value,
    note: `${labStaffMember.value} (${labDpjp.value})`,
  }))

  emit('save-lab-order', {
    entries,
    doctor: doctor.value,
    lab_dpjp: labDpjp.value,
    lab_staff: labStaffMember.value,
  })
}
</script>

<template>
  <form class="space-y-5" @submit.prevent="handleSaveLab">
    <section class="overflow-hidden rounded-xl border border-line bg-surface">
      <header class="border-b border-line bg-canvas px-5 py-3">
        <h3 class="text-sm font-bold tracking-wide text-fg">RIWAYAT LABORATORIUM</h3>
      </header>
      <div class="p-4">
        <BaseEmptyState
          v-if="labHistory.length === 0"
          :framed="false"
          :icon="Inbox"
          title="Belum ada riwayat pemeriksaan laboratorium"
          description="Riwayat hasil pemeriksaan laboratorium sebelumnya akan tampil di sini."
        />
        <ul v-else class="space-y-2 text-xs text-fg">
          <li v-for="hist in labHistory" :key="hist.id" class="rounded-lg border border-line bg-canvas px-3 py-2">
            <strong class="font-mono">{{ hist.date }}</strong> &mdash; {{ hist.unit }} ({{ hist.items.join(', ') }})
          </li>
        </ul>
      </div>
    </section>

    <section class="overflow-hidden rounded-xl border border-line bg-surface">
      <header class="flex items-center justify-between border-b border-line bg-canvas px-5 py-3">
        <h3 class="text-sm font-bold tracking-wide text-fg">RINGKASAN ORDER TERPILIH</h3>
        <BaseBadge v-if="selectedRows.length > 0" tone="primary">{{ selectedRows.length }} Dipilih</BaseBadge>
      </header>
      <div class="space-y-3 p-4">
        <BaseAlert v-if="hasPersistedLab" tone="info">
          Order laboratorium yang sudah dikirim ke server bersifat baca saja sampai API perubahan atau penghapusan tersedia. Centang item lain di bawah untuk menambah order baru.
        </BaseAlert>
        <BaseDataTable
          size="sm"
          row-key="code"
          :columns="LAB_SUMMARY_COLUMNS"
          :rows="selectedRows"
          caption="Ringkasan order pemeriksaan laboratorium"
        >
          <template #empty>
            <BaseEmptyState :framed="false" :icon="Inbox" title="Belum ada pemeriksaan dipilih" description="Centang pemeriksaan laboratorium yang diperlukan pada daftar di bawah." />
          </template>
          <template #cell-no="{ index }">
            <span class="font-mono text-xs text-fg-muted">{{ index + 1 }}</span>
          </template>
          <template #cell-name="{ row }">
            <div class="flex flex-wrap items-center gap-1.5">
              <span class="font-semibold text-fg">{{ row.name }}</span>
              <BaseBadge v-if="row.persisted" tone="success">Tersimpan di Server</BaseBadge>
              <BaseBadge v-if="row.persisted" tone="neutral">Baca Saja</BaseBadge>
            </div>
          </template>
          <template #cell-category="{ row }">
            <span class="text-fg-muted">{{ row.category }}</span>
          </template>
          <template #cell-actions="{ row }">
            <BaseButton
              size="icon"
              variant="ghost-danger"
              :disabled="disabled || row.persisted"
              :aria-label="row.persisted ? 'Hapus item lab (baca saja)' : 'Hapus item lab'"
              :title="row.persisted ? 'Order laboratorium yang sudah dikirim bersifat baca saja' : 'Hapus item lab'"
              @click="handleRemoveRow(row)"
            >
              <Trash2 class="size-4" aria-hidden="true" />
            </BaseButton>
          </template>
        </BaseDataTable>
      </div>
    </section>

    <section class="rounded-xl border border-line bg-surface">
      <header class="border-b border-line bg-canvas px-5 py-3">
        <h3 class="text-sm font-bold tracking-wide text-fg">ORDER LABORATORIUM</h3>
      </header>

      <div class="space-y-5 p-5">
        <BaseEmptyState
          v-if="labCatalog.length === 0"
          :framed="false"
          :icon="Inbox"
          title="Katalog laboratorium kosong"
          description="Pastikan master data kelompok atau item laboratorium aktif tersedia dari server."
        />

        <div v-else class="grid grid-cols-1 gap-4 md:grid-cols-2">
          <div v-for="(cats, colIdx) in categoryColumns" :key="colIdx" class="space-y-3">
            <div v-for="cat in cats" :key="cat.id" class="rounded-lg border border-line bg-canvas/40 p-3.5">
              <label
                class="flex items-center gap-2 text-sm font-bold text-fg"
                :class="isCategoryAllPersisted(cat) ? 'cursor-not-allowed opacity-75' : 'cursor-pointer'"
              >
                <input
                  type="checkbox"
                  :checked="isCategoryAllChecked(cat)"
                  :disabled="disabled || isCategoryAllPersisted(cat)"
                  @change="toggleCategory(cat)"
                />
                <span>{{ cat.category }}</span>
              </label>

              <div v-if="cat.items.length > 0" class="mt-2.5 space-y-1.5 border-t border-line pt-2.5 pl-4">
                <label
                  v-for="item in cat.items"
                  :key="item.code"
                  class="flex items-center gap-2 text-sm text-fg"
                  :class="isCodePersisted(item.code) ? 'cursor-not-allowed opacity-75' : 'cursor-pointer'"
                >
                  <input
                    type="checkbox"
                    :value="item.code"
                    :checked="selectedCodes.includes(item.code)"
                    :disabled="disabled || isCodePersisted(item.code)"
                    :title="isCodePersisted(item.code) ? 'Order laboratorium yang sudah dikirim bersifat baca saja' : item.name"
                    @change="toggleItem(item.code)"
                  />
                  <span>{{ item.name }}</span>
                </label>
              </div>
            </div>
          </div>
        </div>

        <div class="grid grid-cols-1 gap-4 border-t border-line pt-4 md:grid-cols-3">
          <div>
            <label for="lab-doctor-select" class="mb-1.5 block text-xs font-semibold text-fg">Dokter Pengirim <span class="text-danger">*</span></label>
            <ClinicalSelect id="lab-doctor-select" v-model="doctor" :options="doctorOptions" placeholder="-- Pilih Dokter --" />
          </div>
          <div>
            <label for="lab-dpjp-select" class="mb-1.5 block text-xs font-semibold text-fg">DPJP Laboratorium <span class="text-danger">*</span></label>
            <ClinicalSelect id="lab-dpjp-select" v-model="labDpjp" :options="labDpjpDoctors" placeholder="-- Pilih DPJP Laboratorium --" />
          </div>
          <div>
            <label for="lab-staff-select" class="mb-1.5 block text-xs font-semibold text-fg">Staf Laboratorium Klinis <span class="text-danger">*</span></label>
            <ClinicalSelect id="lab-staff-select" v-model="labStaffMember" :options="labStaff" placeholder="-- Pilih Staf Lab --" />
          </div>
        </div>

        <BaseAlert v-if="localErr" tone="danger">{{ localErr }}</BaseAlert>

        <div class="flex justify-center">
          <BaseButton
            type="button"
            variant="primary"
            :loading="saving"
            :disabled="disabled || allLabSubmittedReadOnly"
            :title="allLabSubmittedReadOnly ? 'Order laboratorium yang sudah dikirim bersifat baca saja. Centang item baru untuk menyimpan order tambahan.' : 'Simpan order laboratorium ke server'"
            @click="handleSaveLab"
          >
            <Save class="size-4" aria-hidden="true" />
            <span>Simpan Order Laboratorium</span>
          </BaseButton>
        </div>
      </div>
    </section>
  </form>
</template>
