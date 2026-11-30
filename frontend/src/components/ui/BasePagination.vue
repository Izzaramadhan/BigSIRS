<script setup>
import { computed } from 'vue'
import { ChevronLeft, ChevronRight } from 'lucide-vue-next'
import { useTypographyScope } from '@/composables/core/useTypographyScope'
import { buildPageRange, ELLIPSIS } from '@/utils/pagination'

const props = defineProps({
  page: {
    type: Number,
    required: true,
  },
  lastPage: {
    type: Number,
    required: true,
  },
  total: {
    type: Number,
    required: true,
  },
  from: {
    type: Number,
    default: 0,
  },
  to: {
    type: Number,
    default: 0,
  },
  disabled: {
    type: Boolean,
    default: false,
  },
  typography: {
    type: String,
    default: '',
    validator: (value) => ['', 'default', 'pilot'].includes(value),
  },
})

const emit = defineEmits(['change'])

const { isPilot } = useTypographyScope(() => props.typography)

const pages = computed(() => buildPageRange(props.page, props.lastPage))

const pageButtonClass = computed(() => [
  'inline-flex size-9 cursor-pointer items-center justify-center rounded-lg border-0 p-0 transition-colors disabled:pointer-events-none disabled:opacity-50',
  isPilot.value ? 'font-nhs-pilot text-type-ui tabular-nums' : 'font-sans text-sm',
])
</script>

<template>
  <nav
    v-if="total > 0"
    aria-label="Paginasi"
    class="flex flex-wrap items-center justify-between gap-3 text-fg-muted"
    :class="isPilot ? 'font-nhs-pilot text-type-ui font-normal tabular-nums' : 'text-sm'"
  >
    <p>Menampilkan {{ from }}–{{ to }} dari {{ total }} data</p>

    <div class="flex items-center gap-1">
      <button
        type="button"
        :class="[pageButtonClass, 'bg-transparent text-fg hover:bg-canvas']"
        :disabled="disabled || page <= 1"
        aria-label="Halaman sebelumnya"
        @click="emit('change', page - 1)"
      >
        <ChevronLeft class="size-4" aria-hidden="true" />
      </button>

      <template v-for="(item, index) in pages" :key="`${item}-${index}`">
        <span v-if="item === ELLIPSIS" class="px-1" aria-hidden="true">{{ ELLIPSIS }}</span>
        <button
          v-else
          type="button"
          :class="[
            pageButtonClass,
            item === page
              ? isPilot
                ? 'bg-primary font-bold text-white'
                : 'bg-primary font-semibold text-white'
              : isPilot
                ? 'bg-transparent font-normal text-fg hover:bg-canvas'
                : 'bg-transparent text-fg hover:bg-canvas',
          ]"
          :disabled="disabled"
          :aria-current="item === page ? 'page' : undefined"
          @click="item !== page && emit('change', item)"
        >
          {{ item }}
        </button>
      </template>

      <button
        type="button"
        :class="[pageButtonClass, 'bg-transparent text-fg hover:bg-canvas']"
        :disabled="disabled || page >= lastPage"
        aria-label="Halaman berikutnya"
        @click="emit('change', page + 1)"
      >
        <ChevronRight class="size-4" aria-hidden="true" />
      </button>
    </div>
  </nav>
</template>
