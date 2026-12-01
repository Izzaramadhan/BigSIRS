<script setup>
import { computed } from 'vue'
import { ArrowDown, ArrowUp, ArrowUpDown } from 'lucide-vue-next'
import { useTypographyScope } from '@/composables/core/useTypographyScope'

/*
 * Tabel data generik: header, skeleton loading, baris kosong, hover, dan sorting keyboard.
 *
 * columns: [{ key, label, align?: 'left'|'center'|'right', class?: string, sortable?: boolean }]
 * Isi sel kustom: <template #cell-<key>="{ row, index, value }">
 * Baris kosong:   <template #empty>
 */
const props = defineProps({
  columns: {
    type: Array,
    required: true,
  },
  rows: {
    type: Array,
    required: true,
  },
  rowKey: {
    type: String,
    default: 'id',
  },
  loading: {
    type: Boolean,
    default: false,
  },
  /** Judul tabel untuk pembaca layar (tidak tampil). */
  caption: {
    type: String,
    required: true,
  },
  skeletonRows: {
    type: Number,
    default: 5,
  },
  sortColumn: {
    type: String,
    default: '',
  },
  sortDirection: {
    type: String,
    default: 'asc',
    validator: (value) => ['asc', 'desc'].includes(value),
  },
  typography: {
    type: String,
    default: '',
    validator: (value) => ['', 'default', 'pilot'].includes(value),
  },
  size: {
    type: String,
    default: 'md',
    validator: (value) => ['sm', 'md'].includes(value),
  },
  hideHeader: {
    type: Boolean,
    default: false,
  },
})

const emit = defineEmits(['sort'])

const { isPilot } = useTypographyScope(() => props.typography)

const ALIGN = { left: 'text-left', center: 'text-center', right: 'text-right' }
const alignClass = (column) => ALIGN[column.align ?? 'left']
const headerPadding = computed(() => (props.size === 'sm' ? 'px-3 py-2' : 'px-5 py-3'))
const cellPadding = computed(() => (props.size === 'sm' ? 'px-3 py-2' : 'px-5 py-4'))

function ariaSort(column) {
  if (!column.sortable) return undefined
  if (column.key !== props.sortColumn) return 'none'
  return props.sortDirection === 'desc' ? 'descending' : 'ascending'
}

function sortIcon(column) {
  if (column.key !== props.sortColumn) return ArrowUpDown
  return props.sortDirection === 'desc' ? ArrowDown : ArrowUp
}

function handleSort(column) {
  if (!column.sortable) return
  emit('sort', column.key)
}
</script>

<template>
  <div
    class="overflow-hidden rounded-xl border border-line bg-surface"
    :class="isPilot ? 'font-nhs-pilot' : undefined"
  >
    <div class="overflow-x-auto">
      <table
        class="w-full border-collapse"
        :class="isPilot ? 'text-type-ui font-normal' : size === 'sm' ? 'text-xs' : 'text-sm'"
      >
        <caption class="sr-only">
          {{
            caption
          }}
        </caption>

        <thead v-if="!hideHeader" class="bg-canvas">
          <tr>
            <th
              v-for="column in columns"
              :key="column.key"
              scope="col"
              :aria-sort="ariaSort(column)"
              class="border-b border-line whitespace-nowrap text-fg-muted"
              :class="[
                headerPadding,
                isPilot
                  ? 'text-type-ui font-bold'
                  : 'text-xs font-semibold tracking-wide uppercase',
                alignClass(column),
                column.class,
              ]"
            >
              <button
                v-if="column.sortable"
                type="button"
                class="inline-flex cursor-pointer items-center gap-1.5 border-0 bg-transparent p-0 text-inherit transition-colors hover:text-fg focus-visible:rounded focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
                :class="[
                  isPilot ? 'font-nhs-pilot font-bold' : 'font-semibold tracking-wide uppercase',
                  column.align === 'right'
                    ? 'w-full justify-end'
                    : column.align === 'center'
                      ? 'w-full justify-center'
                      : undefined,
                ]"
                @click="handleSort(column)"
                @keydown.enter.prevent="handleSort(column)"
                @keydown.space.prevent="handleSort(column)"
              >
                <span>{{ column.label }}</span>
                <component
                  :is="sortIcon(column)"
                  class="size-3.5 shrink-0"
                  :class="column.key === sortColumn ? 'text-primary' : 'text-fg-muted/60'"
                  aria-hidden="true"
                />
              </button>
              <template v-else>{{ column.label }}</template>
            </th>
          </tr>
        </thead>

        <tbody class="divide-y divide-line" :aria-busy="loading || undefined">
          <template v-if="loading">
            <tr v-for="n in skeletonRows" :key="`skeleton-${n}`">
              <td v-for="column in columns" :key="column.key" :class="cellPadding">
                <div class="h-4 animate-pulse rounded bg-line" />
              </td>
            </tr>
          </template>

          <tr v-else-if="rows.length === 0">
            <td :colspan="columns.length">
              <slot name="empty" />
            </td>
          </tr>

          <template v-else>
            <tr
              v-for="(row, index) in rows"
              :key="row[rowKey]"
              class="transition-colors hover:bg-canvas"
            >
              <td
                v-for="column in columns"
                :key="column.key"
                class="text-fg"
                :class="[cellPadding, isPilot ? 'text-type-ui font-normal' : undefined, alignClass(column), column.class]"
              >
                <slot
                  :name="`cell-${column.key}`"
                  :row="row"
                  :index="index"
                  :value="row[column.key]"
                >
                  {{ row[column.key] ?? '—' }}
                </slot>
              </td>
            </tr>
          </template>
        </tbody>

        <tfoot v-if="$slots.footer && !loading && rows.length > 0" class="border-t border-line bg-canvas font-semibold text-fg">
          <slot name="footer" />
        </tfoot>
      </table>
    </div>
  </div>
</template>
