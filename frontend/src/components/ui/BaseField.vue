<script setup>
import { computed, useId } from 'vue'
import { useTypographyScope } from '@/composables/core/useTypographyScope'

/*
 * Label + kontrol + pesan error/hint, dengan id & aria terhubung otomatis.
 *
 *   <BaseField v-slot="field" label="Nama Bed" required :error="errors.name">
 *     <BaseInput v-bind="field" v-model="form.name" />
 *   </BaseField>
 *
 * `field` berisi { id, invalid, 'aria-describedby' }.
 */
const props = defineProps({
  label: {
    type: String,
    required: true,
  },
  required: {
    type: Boolean,
    default: false,
  },
  error: {
    type: String,
    default: '',
  },
  hint: {
    type: String,
    default: '',
  },
  id: {
    type: String,
    default: '',
  },
  typography: {
    type: String,
    default: '',
    validator: (value) => ['', 'default', 'pilot'].includes(value),
  },
})

const { isPilot } = useTypographyScope(() => props.typography)

const generatedId = useId()
const controlId = computed(() => props.id || generatedId)
const messageId = computed(() => `${controlId.value}-message`)
const message = computed(() => props.error || props.hint)

// Diteruskan sebagai SATU objek: prop slot bernama (`:aria-describedby`) akan
// di-camelCase oleh Vue menjadi `ariaDescribedby` dan tidak sampai ke <input>.
const controlAttrs = computed(() => ({
  id: controlId.value,
  invalid: Boolean(props.error),
  'aria-describedby': message.value ? messageId.value : undefined,
}))
</script>

<template>
  <div class="flex flex-col gap-1.5">
    <label
      :for="controlId"
      class="text-fg"
      :class="isPilot ? 'text-type-ui font-bold' : 'text-sm font-medium'"
    >
      {{ label }}
      <span v-if="required" class="text-danger" aria-hidden="true">*</span>
    </label>

    <slot v-bind="controlAttrs" />

    <p
      v-if="message"
      :id="messageId"
      :class="[
        isPilot
          ? error
            ? 'text-type-ui font-normal'
            : 'text-type-secondary font-normal'
          : 'text-xs',
        error ? 'text-danger-strong' : 'text-fg-muted',
      ]"
    >
      {{ message }}
    </p>
  </div>
</template>
