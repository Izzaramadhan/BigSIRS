<script setup>
import { useTypographyScope } from '@/composables/core/useTypographyScope'

const props = defineProps({
  /** Komponen ikon dari lucide-vue-next, mis. `Inbox`. */
  icon: {
    type: [Object, Function],
    required: true,
  },
  title: {
    type: String,
    required: true,
  },
  description: {
    type: String,
    default: '',
  },
  tone: {
    type: String,
    default: 'neutral',
    validator: (value) => ['neutral', 'danger'].includes(value),
  },
  /** Tambahkan bingkai card (`border` + `bg-surface`) saat dipakai di luar BaseDataTable. */
  framed: {
    type: Boolean,
    default: false,
  },
  typography: {
    type: String,
    default: '',
    validator: (value) => ['', 'default', 'pilot'].includes(value),
  },
})

const { isPilot } = useTypographyScope(() => props.typography)
</script>

<template>
  <div
    class="flex flex-col items-center px-6 py-12 text-center"
    :class="[
      framed ? 'rounded-xl border border-line bg-surface' : undefined,
      isPilot ? 'font-nhs-pilot' : undefined,
    ]"
  >
    <div
      class="mb-4 flex size-12 items-center justify-center rounded-full"
      :class="tone === 'danger' ? 'bg-danger-subtle text-danger' : 'bg-canvas text-fg-muted'"
    >
      <component :is="icon" class="size-6" aria-hidden="true" />
    </div>
    <h3
      class="text-fg"
      :class="isPilot ? 'text-type-card font-bold' : 'text-base font-semibold'"
    >
      {{ title }}
    </h3>
    <p
      v-if="description"
      class="mt-1 max-w-sm text-fg-muted"
      :class="isPilot ? 'text-type-ui font-normal' : 'text-sm'"
    >
      {{ description }}
    </p>
    <div v-if="$slots.action" class="mt-5">
      <slot name="action" />
    </div>
  </div>
</template>
