<script setup>
import { computed } from 'vue'
import { useTypographyScope } from '@/composables/core/useTypographyScope'

const props = defineProps({
  tone: {
    type: String,
    default: 'neutral',
    validator: (value) => ['neutral', 'primary', 'success', 'warning', 'danger'].includes(value),
  },
  size: {
    type: String,
    default: 'sm',
    validator: (value) => ['sm', 'md'].includes(value),
  },
  typography: {
    type: String,
    default: '',
    validator: (value) => ['', 'default', 'pilot'].includes(value),
  },
})

const { isPilot } = useTypographyScope(() => props.typography)

const TONES = {
  neutral: 'bg-canvas text-fg-muted',
  primary: 'bg-primary-subtle text-primary-strong',
  success: 'bg-success-subtle text-success-strong',
  warning: 'bg-warning-subtle text-warning-strong',
  danger: 'bg-danger-subtle text-danger-strong',
}

const SIZES = {
  sm: 'px-2.5 py-0.5 text-xs',
  md: 'px-3 py-1 text-sm',
}

const PILOT_SIZES = {
  sm: 'px-2.5 py-0.5 text-type-caption',
  md: 'px-3 py-1 text-type-ui',
}

const classes = computed(() => [
  'inline-flex items-center rounded-full whitespace-nowrap',
  isPilot.value ? 'font-nhs-pilot font-bold' : 'font-medium',
  TONES[props.tone],
  (isPilot.value ? PILOT_SIZES : SIZES)[props.size],
])
</script>

<template>
  <span :class="classes">
    <slot />
  </span>
</template>
