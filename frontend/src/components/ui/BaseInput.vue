<script setup>
import { useTypographyScope } from '@/composables/core/useTypographyScope'
import { fieldControlClass } from './fieldControlClass'

const model = defineModel({ type: [String, Number], default: '' })

const props = defineProps({
  invalid: {
    type: Boolean,
    default: false,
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
  <!-- autocomplete="off" sebagai default, bisa ditimpa lewat atribut dari parent -->
  <input
    v-model="model"
    type="text"
    autocomplete="off"
    :aria-invalid="invalid || undefined"
    :class="fieldControlClass({ invalid, typography: scope })"
  />
</template>
