<script setup>
import { useTypographyScope } from '@/composables/core/useTypographyScope'

const props = defineProps({
  title: {
    type: String,
    required: true,
  },
  description: {
    type: String,
    default: '',
  },
  /** Label breadcrumb berurutan; item terakhir = halaman aktif. */
  breadcrumbs: {
    type: Array,
    default: () => [],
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
  <header
    class="flex flex-wrap items-start justify-between gap-4"
    :class="isPilot ? 'font-nhs-pilot' : undefined"
  >
    <div class="min-w-0">
      <nav v-if="breadcrumbs.length" aria-label="Breadcrumb" class="mb-2">
        <ol
          class="flex list-none flex-wrap items-center gap-2 p-0 text-fg-muted"
          :class="isPilot ? 'text-type-secondary font-normal' : 'text-xs'"
        >
          <li v-for="(crumb, index) in breadcrumbs" :key="crumb" class="flex items-center gap-2">
            <span
              :class="
                index === breadcrumbs.length - 1
                  ? isPilot
                    ? 'font-bold text-primary'
                    : 'font-medium text-primary'
                  : undefined
              "
              :aria-current="index === breadcrumbs.length - 1 ? 'page' : undefined"
            >
              {{ crumb }}
            </span>
            <span v-if="index < breadcrumbs.length - 1" aria-hidden="true">/</span>
          </li>
        </ol>
      </nav>
      <h1 :class="isPilot ? 'text-type-page font-bold text-fg' : 'text-2xl font-bold text-fg'">
        {{ title }}
      </h1>
      <p
        v-if="description"
        class="mt-1 text-fg-muted"
        :class="isPilot ? 'text-type-ui font-normal' : 'text-sm'"
      >
        {{ description }}
      </p>
    </div>

    <div v-if="$slots.actions" class="flex flex-wrap items-center gap-3">
      <slot name="actions" />
    </div>
  </header>
</template>
