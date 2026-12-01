<script setup>
import { computed, ref, watch } from 'vue'
import { Inbox, Save, Trash2 } from 'lucide-vue-next'
import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseBadge from '@/components/ui/BaseBadge.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseDataTable from '@/components/ui/BaseDataTable.vue'
import BaseEmptyState from '@/components/ui/BaseEmptyState.vue'
import { verifiedPriceOrNull } from '@/composables/examination/examination.helpers'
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

const selectedCodes = ref([])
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
  () => [props.orders?.lab, props.defaultDoctor, props.labCatalog],
  ([existingLab, defDoc]) => {
    if (!doctor.value && defDoc && defDoc !== '-' && defDoc !== '—') {
      doctor.value = defDoc
    } else if (!doctor.value && doctorOptions.value.length > 0) {
      doctor.value = doctorOptions.value[0]
    }
    const nextCodes = Array.isArray(existingLab) ? existingLab.map(resolveEntryCode).filter(Boolean) : []
    selectedCodes.value = Array.from(new Set(nextCodes))

    if (Array.isArray(existingLab) && existingLab.length > 0) {
      const firstMeta = existingLab.find((e) => e.doctor || e.lab_dpjp || e.lab_staff)
      if (firstMeta) {
        if (firstMeta.doctor) doctor.value = firstMeta.doctor
        if (firstMeta.lab_dpjp) labDpjp.value = firstMeta.lab_dpjp
        if (firstMeta.lab_staff) labStaffMember.value = firstMeta.lab_staff
      }
    }
  },
  { immediate: true },
)

const selectedRows = computed(() =>
  selectedCodes.value.map((code) => catalogFlatMap.value.get(code)).filter(Boolean),
)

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

function toggleCategory(cat) {
  localErr.value = ''
  const codes = getCategoryItemCodes(cat)
  if (isCategoryAllChecked(cat)) {
    selectedCodes.value = selectedCodes.value.filter((c) => !codes.includes(c))
  } else {
    selectedCodes.value = Array.from(new Set([...selectedCodes.value, ...codes]))
  }
}

function toggleItem(code) {
  localErr.value = ''
  selectedCodes.value = selectedCodes.value.includes(code)
    ? selectedCodes.value.filter((c) => c !== code)
    : [...selectedCodes.value, code]
}

function handleRemoveRow(code) {
  selectedCodes.value = selectedCodes.value.filter((c) => c !== code)
  const existing = (props.orders?.lab || []).find((entry) => resolveEntryCode(entry) === code)
  if (existing) emit('remove-order', { bucket: 'lab', id: existing.id })
}

function handleSaveLab() {
  if (props.disabled || props.saving) return
  if (selectedRows.value.length === 0) {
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
  const entries = selectedRows.value.map((row, idx) => ({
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
      <div class="p-4">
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
            <span class="font-semibold text-fg">{{ row.name }}</span>
          </template>
          <template #cell-category="{ row }">
            <span class="text-fg-muted">{{ row.category }}</span>
          </template>
          <template #cell-actions="{ row }">
            <BaseButton size="icon" variant="ghost-danger" aria-label="Hapus item lab" @click="handleRemoveRow(row.code)">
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
              <label class="flex cursor-pointer items-center gap-2 text-sm font-bold text-fg">
                <input type="checkbox" :checked="isCategoryAllChecked(cat)" @change="toggleCategory(cat)" />
                <span>{{ cat.category }}</span>
              </label>

              <div v-if="cat.items.length > 0" class="mt-2.5 space-y-1.5 border-t border-line pt-2.5 pl-4">
                <label v-for="item in cat.items" :key="item.code" class="flex cursor-pointer items-center gap-2 text-sm text-fg">
                  <input type="checkbox" :value="item.code" :checked="selectedCodes.includes(item.code)" @change="toggleItem(item.code)" />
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
          <BaseButton type="button" variant="primary" :loading="saving" :disabled="disabled" @click="handleSaveLab">
            <Save class="size-4" aria-hidden="true" />
            <span>Simpan Order Laboratorium</span>
          </BaseButton>
        </div>
      </div>
    </section>
  </form>
</template>
