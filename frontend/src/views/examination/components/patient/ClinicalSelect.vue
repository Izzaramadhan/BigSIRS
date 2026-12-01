<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { Check, ChevronDown } from 'lucide-vue-next'
import { fieldControlClass } from '@/components/ui/fieldControlClass'

const props = defineProps({
  id: {
    type: String,
    default: '',
  },
  modelValue: {
    type: [String, Number],
    default: '',
  },
  options: {
    type: Array,
    default: () => [],
  },
  placeholder: {
    type: String,
    default: '---- Silahkan Pilih ----',
  },
  disabled: {
    type: Boolean,
    default: false,
  },
})

const emit = defineEmits(['update:modelValue', 'change'])

const isOpen = ref(false)
const rootRef = ref(null)

const normalizedOptions = computed(() =>
  (Array.isArray(props.options) ? props.options : []).map((opt) => {
    if (opt && typeof opt === 'object') {
      return {
        value: String(opt.value ?? opt.id ?? opt.name ?? ''),
        label: String(opt.label ?? opt.name ?? opt.value ?? ''),
      }
    }
    return { value: String(opt), label: String(opt) }
  }),
)

const selectedLabel = computed(() => {
  const match = normalizedOptions.value.find((opt) => opt.value === String(props.modelValue ?? ''))
  return match ? match.label : props.placeholder
})

function toggleMenu() {
  if (props.disabled) return
  isOpen.value = !isOpen.value
}

function selectOption(value) {
  emit('update:modelValue', value)
  emit('change', value)
  isOpen.value = false
}

function handleClickOutside(event) {
  if (rootRef.value && !rootRef.value.contains(event.target)) {
    isOpen.value = false
  }
}

onMounted(() => document.addEventListener('click', handleClickOutside))
onBeforeUnmount(() => document.removeEventListener('click', handleClickOutside))
</script>

<template>
  <div ref="rootRef" class="relative w-full">
    <button
      :id="id || undefined"
      type="button"
      :disabled="disabled"
      aria-haspopup="listbox"
      :aria-expanded="isOpen"
      :class="[
        fieldControlClass(),
        'flex w-full items-center justify-between gap-2 text-left',
        !modelValue ? 'text-fg-muted' : 'text-fg',
      ]"
      @click.stop="toggleMenu"
      @keydown.escape.prevent="isOpen = false"
    >
      <span class="truncate">{{ selectedLabel }}</span>
      <ChevronDown
        class="size-4 shrink-0 text-fg-muted transition-transform"
        :class="isOpen ? 'rotate-180' : undefined"
        aria-hidden="true"
      />
    </button>

    <ul
      v-if="isOpen"
      role="listbox"
      class="absolute left-0 z-40 mt-1 max-h-60 w-full overflow-y-auto rounded-lg border border-line bg-surface p-1 shadow-lg"
    >
      <li>
        <button
          type="button"
          class="flex w-full items-center justify-between rounded-md px-3 py-2 text-left text-sm text-fg-muted transition-colors hover:bg-canvas"
          @click="selectOption('')"
        >
          <span>{{ placeholder }}</span>
        </button>
      </li>
      <li v-for="opt in normalizedOptions" :key="opt.value">
        <button
          type="button"
          role="option"
          :aria-selected="String(modelValue) === opt.value"
          class="flex w-full items-center justify-between rounded-md px-3 py-2 text-left text-sm transition-colors hover:bg-canvas"
          :class="
            String(modelValue) === opt.value
              ? 'bg-primary-subtle font-semibold text-primary-strong'
              : 'text-fg'
          "
          @click="selectOption(opt.value)"
        >
          <span class="truncate">{{ opt.label }}</span>
          <Check v-if="String(modelValue) === opt.value" class="size-4 shrink-0" aria-hidden="true" />
        </button>
      </li>
    </ul>
  </div>
</template>
