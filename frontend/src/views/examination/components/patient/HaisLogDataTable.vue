<script setup>
import { computed, ref, watch } from 'vue'
import { ClipboardList, Trash2 } from 'lucide-vue-next'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseDataTable from '@/components/ui/BaseDataTable.vue'
import BaseEmptyState from '@/components/ui/BaseEmptyState.vue'
import BasePagination from '@/components/ui/BasePagination.vue'
import BaseSearchInput from '@/components/ui/BaseSearchInput.vue'
import { fieldControlClass } from '@/components/ui/fieldControlClass'

const props = defineProps({
  rows: {
    type: Array,
    default: () => [],
  },
  idPrefix: {
    type: String,
    default: 'hais',
  },
})

const emit = defineEmits(['remove'])

const perPage = ref(10)
const currentPage = ref(1)
const searchQuery = ref('')
const sortKey = ref('')
const sortDir = ref('asc')

const TABLE_COLUMNS = [
  { key: 'no', label: 'No.', align: 'center', class: 'w-14' },
  { key: 'date', label: 'Tanggal', sortable: true, class: 'whitespace-nowrap' },
  { key: 'variabel', label: 'Variabel', sortable: true },
  { key: 'value', label: 'Value', sortable: true },
  { key: 'actions', label: 'Aksi', align: 'center', class: 'w-20' },
]

const filteredRows = computed(() => {
  const q = searchQuery.value.trim().toLowerCase()
  let list = Array.isArray(props.rows) ? props.rows : []
  if (q) {
    list = list.filter((row) =>
      [row.date, row.variabel, row.value, row.devices, row.note].some((v) =>
        String(v || '').toLowerCase().includes(q),
      ),
    )
  }
  if (sortKey.value) {
    const dir = sortDir.value === 'asc' ? 1 : -1
    list = [...list].sort((a, b) =>
      String(a[sortKey.value] || '').toLowerCase().localeCompare(String(b[sortKey.value] || '').toLowerCase()) *
      dir,
    )
  }
  return list
})

const totalEntries = computed(() => filteredRows.value.length)
const totalPages = computed(() => Math.max(1, Math.ceil(totalEntries.value / perPage.value)))

watch([searchQuery, perPage], () => {
  currentPage.value = 1
})

watch(totalPages, (tp) => {
  if (currentPage.value > tp) currentPage.value = tp
})

const paginatedRows = computed(() => {
  const start = (currentPage.value - 1) * perPage.value
  return filteredRows.value.slice(start, start + perPage.value)
})

const startEntryIndex = computed(() =>
  totalEntries.value === 0 ? 0 : (currentPage.value - 1) * perPage.value + 1,
)
const endEntryIndex = computed(() =>
  totalEntries.value === 0 ? 0 : Math.min(currentPage.value * perPage.value, totalEntries.value),
)

function handleSort(key) {
  if (sortKey.value === key) {
    sortDir.value = sortDir.value === 'asc' ? 'desc' : 'asc'
  } else {
    sortKey.value = key
    sortDir.value = 'asc'
  }
}
</script>

<template>
  <div class="space-y-3">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <label :for="`${idPrefix}-per-page`" class="flex items-center gap-2 text-xs text-fg-muted">
        <select
          :id="`${idPrefix}-per-page`"
          v-model.number="perPage"
          aria-label="Records per page"
          :class="[fieldControlClass(), 'w-auto']"
        >
          <option v-for="n in [10, 25, 50, 100]" :key="n" :value="n">{{ n }}</option>
        </select>
        <span>records</span>
      </label>

      <div class="w-full sm:w-64">
        <BaseSearchInput
          :id="`${idPrefix}-search`"
          v-model="searchQuery"
          label="Cari log HAIs"
          placeholder="Cari variabel atau tanggal..."
        />
      </div>
    </div>

    <BaseDataTable
      :columns="TABLE_COLUMNS"
      :rows="paginatedRows"
      :sort-column="sortKey"
      :sort-direction="sortDir"
      caption="Tabel Log Monitoring HAIs"
      @sort="handleSort"
    >
      <template #cell-no="{ index }">
        <span class="font-mono text-xs text-fg-muted">{{ startEntryIndex + index }}</span>
      </template>

      <template #cell-date="{ row }">
        <span class="font-mono text-xs text-fg">{{ row.date || '—' }}</span>
      </template>

      <template #cell-variabel="{ row }">
        <span class="text-sm font-medium text-fg">{{ row.variabel || 'Monitor HAIs' }}</span>
      </template>

      <template #cell-value="{ row }">
        <span class="text-sm text-fg">{{ row.value || row.finding_status || row.note || '—' }}</span>
      </template>

      <template #cell-actions="{ row }">
        <BaseButton
          size="icon"
          variant="ghost-danger"
          aria-label="Hapus entri HAIs"
          @click="emit('remove', row.id)"
        >
          <Trash2 class="size-4" aria-hidden="true" />
        </BaseButton>
      </template>

      <template #empty>
        <BaseEmptyState
          :framed="false"
          :icon="ClipboardList"
          title="Belum ada catatan HAIs"
          description="Catat tanda infeksi atau evaluasi alat pada formulir di samping."
        />
      </template>
    </BaseDataTable>

    <BasePagination
      v-if="totalEntries > 0"
      :page="currentPage"
      :last-page="totalPages"
      :total="totalEntries"
      :from="startEntryIndex"
      :to="endEntryIndex"
      @change="currentPage = $event"
    />
  </div>
</template>
