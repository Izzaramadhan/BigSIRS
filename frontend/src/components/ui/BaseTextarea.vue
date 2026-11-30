<script setup>
import { useTypographyScope } from '@/composables/core/useTypographyScope'
import { fieldControlClass } from './fieldControlClass'

const model = defineModel({ type: String, default: '' })

const props = defineProps({
  invalid: {
    type: Boolean,
    default: false,
  },
  rows: {
    type: Number,
    default: 3,
  },
  typography: {
    type: String,
    default: '',
    validator: (value) => ['', 'default', 'pilot'].includes(value),
  },
})

const { scope } = useTypographyScope(() => props.typography)
</script>

<template>
  <textarea
    v-model="model"
    :rows="rows"
    :aria-invalid="invalid || undefined"
    :class="[fieldControlClass({ invalid, typography: scope }), 'min-h-20 resize-y']"
  />
</template>
