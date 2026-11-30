<script setup>
import { computed, nextTick, onMounted, onUnmounted, ref, toValue, useId, watch } from 'vue'
import { ChevronDown, Plus, Search, X } from 'lucide-vue-next'
import { useBaseFieldContext } from '@/composables/core/useBaseFieldContext'
import { useTypographyScope } from '@/composables/core/useTypographyScope'
import { fieldControlClass } from '@/components/ui/fieldControlClass'

const props = defineProps({
  modelValue: {
    type: [String, Number],
    default: '',
  },
  options: {
    type: Array,
    required: true,
  },
  placeholder: {
    type: String,
    default: 'Pilih...',
  },
  searchPlaceholder: {
    type: String,
    default: 'Cari...',
  },
  emptyText: {
    type: String,
    default: 'Tidak ada data ditemukan.',
  },
  loading: {
    type: Boolean,
    default: false,
  },
  error: {
    type: String,
    default: '',
  },
  disabled: {
    type: Boolean,
    default: false,
  },
  clearable: {
    type: Boolean,
    default: false,
  },
  isInvalid: {
    type: Boolean,
    default: false,
  },
  serverSearch: {
    type: Boolean,
    default: false,
  },
  id: {
    type: String,
    default: '',
  },
  ariaLabel: {
    type: String,
    default: '',
  },
  ariaLabelledby: {
    type: String,
    default: '',
  },
  ariaDescribedby: {
    type: String,
    default: '',
  },
  creatable: {
    type: Boolean,
    default: false,
  },
  createPrompt: {
    type: [String, Function],
    default: '',
  },
  typography: {
    type: String,
    default: '',
    validator: (value) => ['', 'default', 'pilot'].includes(value),
  },
})

const emit = defineEmits(['update:modelValue', 'search', 'create', 'select'])

const { isPilot, scope } = useTypographyScope(() => props.typography)
const fieldContext = useBaseFieldContext()

const matchesFieldContext = computed(() =>
  fieldContext ? !props.id || props.id === toValue(fieldContext.controlId) : false,
)

const effectiveAriaLabelledby = computed(
  () =>
    props.ariaLabelledby ||
    (matchesFieldContext.value ? toValue(fieldContext.labelId) : '') ||
    undefined,
)

const effectiveAriaDescribedby = computed(
  () =>
    props.ariaDescribedby ||
    (matchesFieldContext.value ? toValue(fieldContext.describedById) : '') ||
    undefined,
)

const effectiveInvalid = computed(
  () =>
    Boolean(props.isInvalid) ||
    (matchesFieldContext.value && Boolean(toValue(fieldContext.invalid))),
)

const effectiveAriaLabel = computed(() =>
  effectiveAriaLabelledby.value ? undefined : props.ariaLabel || props.placeholder,
)

const uid = useId()
const comboboxId = `${uid}-combobox`
const listboxId = `${uid}-listbox`
const optionId = (index) => `${uid}-option-${index}`
const createOptionId = `${uid}-option-create`

const searchQuery = ref('')
const isOpen = ref(false)
const activeIndex = ref(-1)
const dropdownRef = ref(null)
const comboboxRef = ref(null)
const searchInputRef = ref(null)
const optionRefs = ref([])

let debounceTimeout = null

const optionValue = (opt) => (opt?.value !== undefined ? opt.value : opt?.id)

const isSelected = (opt) => String(props.modelValue) === String(optionValue(opt))

const filteredOptions = computed(() => {
  if (props.serverSearch) return props.options
  if (!searchQuery.value) return props.options
  const q = searchQuery.value.toLowerCase()
  return props.options.filter(
    (opt) =>
      opt.name?.toLowerCase().includes(q) ||
      opt.code?.toLowerCase().includes(q) ||
      opt.label?.toLowerCase().includes(q) ||
      opt.description?.toLowerCase().includes(q),
  )
})

const selectedItem = computed(() => {
  if (props.modelValue === '' || props.modelValue === null || props.modelValue === undefined) {
    return null
  }
  return props.options.find(
    (o) => String(o.id) === String(props.modelValue) || String(o.value) === String(props.modelValue),
  )
})

const hasExactMatch = computed(() => {
  const q = searchQuery.value.trim().replace(/\s+/g, ' ').toLowerCase()
  if (!q) return true
  return props.options.some((opt) => {
    const name = (opt.name || opt.label || '').trim().replace(/\s+/g, ' ').toLowerCase()
    return name === q
  })
})

const showCreateOption = computed(
  () => props.creatable && Boolean(searchQuery.value.trim()) && !hasExactMatch.value && !props.loading,
)

const totalNavigableCount = computed(
  () => filteredOptions.value.length + (showCreateOption.value ? 1 : 0),
)

const activeDescendantId = computed(() => {
  if (!isOpen.value || activeIndex.value < 0) return undefined
  if (activeIndex.value < filteredOptions.value.length) return optionId(activeIndex.value)
  if (showCreateOption.value && activeIndex.value === filteredOptions.value.length) {
    return createOptionId
  }
  return undefined
})

const getDisplayName = (opt) => {
  if (!opt) return ''
  if (opt.label) return opt.label
  if (opt.code && (opt.name || opt.description)) {
    return `${opt.code} — ${opt.name || opt.description}`
  }
  return opt.name || opt.description || opt.code || 'Unknown'
}

const createPromptText = computed(() => {
  const q = searchQuery.value.trim()
  if (typeof props.createPrompt === 'function') return props.createPrompt(q)
  if (props.createPrompt) {
    return props.createPrompt.replace('{name}', q).replace('[name]', q).replace('[nama]', q)
  }
  return `Tambahkan “${q}” sebagai generik baru`
})

function setInitialHighlight(preferLast = false) {
  if (totalNavigableCount.value === 0) {
    activeIndex.value = -1
    return
  }
  const selectedIdx = filteredOptions.value.findIndex((opt) => isSelected(opt))
  if (selectedIdx >= 0) {
    activeIndex.value = selectedIdx
    return
  }
  activeIndex.value = preferLast ? totalNavigableCount.value - 1 : 0
}

function scrollActiveOptionIntoView() {
  nextTick(() => {
    if (activeIndex.value < 0) return
    const target = optionRefs.value[activeIndex.value]
    if (target && typeof target.scrollIntoView === 'function') {
      target.scrollIntoView({ block: 'nearest' })
    }
  })
}

async function openDropdown({ preferLast = false } = {}) {
  if (props.disabled) return
  if (!isOpen.value) {
    isOpen.value = true
  }
  setInitialHighlight(preferLast)
  await nextTick()
  if (isOpen.value) {
    searchInputRef.value?.focus()
    scrollActiveOptionIntoView()
  }
}

function closeDropdown({ restoreFocus = false } = {}) {
  isOpen.value = false
  activeIndex.value = -1
  if (restoreFocus) {
    nextTick(() => comboboxRef.value?.focus())
  }
}

const toggleDropdown = () => {
  if (props.disabled) return
  if (isOpen.value) closeDropdown({ restoreFocus: true })
  else openDropdown()
}

const selectOption = (opt, { restoreFocus = false } = {}) => {
  const id = optionValue(opt)
  emit('update:modelValue', id)
  emit('select', opt)
  searchQuery.value = ''
  closeDropdown({ restoreFocus })
}

const clearSelection = () => {
  if (props.disabled) return
  emit('update:modelValue', '')
  emit('select', null)
  searchQuery.value = ''
  activeIndex.value = -1
  if (props.serverSearch) {
    emit('search', '')
  }
  nextTick(() => comboboxRef.value?.focus())
}

const handleSearchInput = (e) => {
  const val = e.target.value
  searchQuery.value = val
  if (props.serverSearch) {
    if (debounceTimeout) clearTimeout(debounceTimeout)
    debounceTimeout = setTimeout(() => {
      emit('search', val)
    }, 300)
  }
}

const onNativeSelectChange = (e) => {
  emit('update:modelValue', e.target.value)
}

const handleHiddenSelectFocus = () => {
  if (!props.disabled) comboboxRef.value?.focus()
}

const handleCreateClick = ({ restoreFocus = false } = {}) => {
  const text = searchQuery.value.trim().replace(/\s+/g, ' ')
  emit('create', text)
  closeDropdown({ restoreFocus })
}

function moveHighlight(delta) {
  const count = totalNavigableCount.value
  if (count === 0) {
    activeIndex.value = -1
    return
  }
  if (activeIndex.value < 0) {
    activeIndex.value = delta > 0 ? 0 : count - 1
  } else {
    activeIndex.value = (activeIndex.value + delta + count) % count
  }
  scrollActiveOptionIntoView()
}

function activateCurrentOption() {
  if (activeIndex.value < 0) return
  if (activeIndex.value < filteredOptions.value.length) {
    selectOption(filteredOptions.value[activeIndex.value], { restoreFocus: true })
    return
  }
  if (showCreateOption.value && activeIndex.value === filteredOptions.value.length) {
    handleCreateClick({ restoreFocus: true })
  }
}

function handleComboboxKeydown(event) {
  if (props.disabled) return

  switch (event.key) {
    case 'Enter':
    case ' ':
      event.preventDefault()
      if (!isOpen.value) openDropdown()
      else if (activeIndex.value >= 0) activateCurrentOption()
      else closeDropdown({ restoreFocus: true })
      break
    case 'ArrowDown':
      event.preventDefault()
      if (!isOpen.value) openDropdown()
      else moveHighlight(1)
      break
    case 'ArrowUp':
      event.preventDefault()
      if (!isOpen.value) openDropdown({ preferLast: true })
      else moveHighlight(-1)
      break
    case 'Home':
      if (isOpen.value && totalNavigableCount.value > 0) {
        event.preventDefault()
        activeIndex.value = 0
        scrollActiveOptionIntoView()
      }
      break
    case 'End':
      if (isOpen.value && totalNavigableCount.value > 0) {
        event.preventDefault()
        activeIndex.value = totalNavigableCount.value - 1
        scrollActiveOptionIntoView()
      }
      break
    case 'Escape':
      if (isOpen.value) {
        event.preventDefault()
        event.stopPropagation()
        closeDropdown({ restoreFocus: true })
      }
      break
    case 'Tab':
      if (isOpen.value) closeDropdown()
      break
  }
}

function handleSearchKeydown(event) {
  switch (event.key) {
    case 'ArrowDown':
      event.preventDefault()
      moveHighlight(1)
      break
    case 'ArrowUp':
      event.preventDefault()
      moveHighlight(-1)
      break
    case 'Enter':
      event.preventDefault()
      activateCurrentOption()
      break
    case 'Escape':
      event.preventDefault()
      event.stopPropagation()
      closeDropdown({ restoreFocus: true })
      break
    case 'Tab':
      closeDropdown()
      break
  }
}

const handleClickOutside = (e) => {
  if (dropdownRef.value && !dropdownRef.value.contains(e.target)) {
    closeDropdown()
  }
}

watch(
  () => props.modelValue,
  () => {
    if (props.modelValue === '' || props.modelValue === null) {
      searchQuery.value = ''
    }
  },
)

watch(
  [filteredOptions, showCreateOption],
  () => {
    optionRefs.value = []
    if (!isOpen.value) return
    if (totalNavigableCount.value === 0) {
      activeIndex.value = -1
      return
    }
    if (activeIndex.value < 0 || activeIndex.value >= totalNavigableCount.value) {
      activeIndex.value = 0
    }
  },
  { flush: 'post' },
)

onMounted(() => {
  document.addEventListener('click', handleClickOutside)
})

onUnmounted(() => {
  document.removeEventListener('click', handleClickOutside)
  if (debounceTimeout) clearTimeout(debounceTimeout)
})
</script>

<template>
  <div
    ref="dropdownRef"
    class="searchable-select relative w-full"
    :class="isPilot ? 'font-nhs-pilot' : undefined"
  >
    <!-- Select tersembunyi agar label[for] dan helper tes berbasis id tetap terhubung -->
    <select
      v-if="id"
      :id="id"
      :value="modelValue"
      class="sr-only"
      tabindex="-1"
      aria-hidden="true"
      :aria-invalid="effectiveInvalid || undefined"
      :disabled="disabled"
      @focus="handleHiddenSelectFocus"
      @change="onNativeSelectChange"
    >
      <option value="">{{ placeholder }}</option>
      <option
        v-for="opt in options"
        :key="optionValue(opt)"
        :value="String(optionValue(opt))"
      >
        {{ getDisplayName(opt) }}
      </option>
    </select>

    <!-- Trigger Combobox -->
    <div
      :id="comboboxId"
      ref="comboboxRef"
      role="combobox"
      :tabindex="disabled ? -1 : 0"
      :aria-expanded="isOpen ? 'true' : 'false'"
      :aria-controls="listboxId"
      aria-haspopup="listbox"
      :aria-activedescendant="activeDescendantId"
      :aria-invalid="effectiveInvalid || undefined"
      :aria-disabled="disabled || undefined"
      :aria-labelledby="effectiveAriaLabelledby"
      :aria-describedby="effectiveAriaDescribedby"
      :aria-label="effectiveAriaLabel"
      class="selected-box relative flex min-h-10 w-full items-center rounded-lg border bg-surface py-2 pr-14 pl-3.5 transition-colors focus:ring-3 focus:outline-none"
      :class="[
        isPilot ? 'font-nhs-pilot text-type-body font-normal' : 'font-sans text-sm',
        effectiveInvalid
          ? 'is-invalid border-danger focus:ring-danger/15'
          : isOpen
            ? 'is-open border-primary ring-3 ring-primary/15'
            : 'border-line-strong hover:border-fg-muted focus:border-primary focus:ring-primary/15',
        disabled
          ? 'is-disabled cursor-not-allowed bg-canvas opacity-70'
          : 'cursor-pointer',
      ]"
      @click="toggleDropdown"
      @keydown="handleComboboxKeydown"
    >
      <span v-if="loading && !selectedItem" class="placeholder truncate text-fg-muted">Memuat...</span>
      <span v-else-if="!selectedItem" class="placeholder truncate text-fg-muted">{{ placeholder }}</span>
      <span
        v-else
        class="selected-text truncate pr-2 text-fg"
        :title="getDisplayName(selectedItem)"
      >
        {{ getDisplayName(selectedItem) }}
      </span>

      <span class="box-actions absolute right-3 flex items-center gap-1.5">
        <button
          v-if="clearable && selectedItem && !disabled"
          type="button"
          class="clear-btn inline-flex size-5 cursor-pointer items-center justify-center rounded border-0 bg-transparent p-0 text-fg-muted transition-colors hover:text-fg focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-primary"
          aria-label="Hapus pilihan"
          title="Hapus pilihan"
          @click.stop="clearSelection"
          @keydown.enter.stop
          @keydown.space.stop
        >
          <X class="size-3.5" aria-hidden="true" />
        </button>
        <ChevronDown
          class="caret size-4 text-fg-muted transition-transform"
          :class="isOpen ? 'rotate-180' : undefined"
          aria-hidden="true"
        />
      </span>
    </div>

    <!-- Dropdown Menu -->
    <div
      v-if="isOpen"
      class="dropdown-menu absolute top-full right-0 left-0 z-50 mt-1 flex max-h-64 flex-col overflow-hidden rounded-lg border border-line bg-surface shadow-lg"
    >
      <div class="search-box border-b border-line bg-canvas p-2">
        <div class="relative">
          <Search
            class="pointer-events-none absolute top-1/2 left-3 size-3.5 -translate-y-1/2 text-fg-muted"
            aria-hidden="true"
          />
          <input
            ref="searchInputRef"
            autocomplete="off"
            type="text"
            :value="searchQuery"
            :placeholder="searchPlaceholder"
            :aria-label="searchPlaceholder"
            aria-autocomplete="list"
            :aria-controls="listboxId"
            :aria-activedescendant="activeDescendantId"
            :class="fieldControlClass({ withIcon: true, typography: scope })"
            class="py-1.5"
            @input="handleSearchInput"
            @keydown="handleSearchKeydown"
            @click.stop
          />
        </div>
      </div>

      <div
        :id="listboxId"
        role="listbox"
        :aria-label="placeholder"
        class="options-list max-h-48 overflow-y-auto py-1"
      >
        <div
          v-if="loading"
          class="no-options px-3 py-3 text-center text-fg-muted"
          :class="isPilot ? 'text-type-ui' : 'text-sm'"
        >
          Memuat data...
        </div>
        <div
          v-else-if="error"
          class="no-options px-3 py-3 text-center text-danger-strong"
          :class="isPilot ? 'text-type-ui' : 'text-sm'"
        >
          {{ error }}
        </div>
        <div
          v-else-if="filteredOptions.length === 0"
          class="no-options px-3 py-3 text-center text-fg-muted"
          :class="isPilot ? 'text-type-ui' : 'text-sm'"
        >
          {{ emptyText }}
        </div>
        <div
          v-for="(opt, idx) in filteredOptions"
          :id="optionId(idx)"
          :key="optionValue(opt)"
          :ref="
            (el) => {
              if (el) optionRefs[idx] = el
            }
          "
          role="option"
          :aria-selected="isSelected(opt) ? 'true' : 'false'"
          class="option-item cursor-pointer px-3 py-2 transition-colors"
          :class="[
            isPilot ? 'text-type-ui' : 'text-sm',
            isSelected(opt)
              ? 'is-selected bg-primary/10 font-medium text-primary'
              : activeIndex === idx
                ? 'is-active bg-canvas text-fg'
                : 'text-fg hover:bg-canvas',
            activeIndex === idx && isSelected(opt) ? 'is-active ring-1 ring-inset ring-primary/30' : '',
          ]"
          @mouseenter="activeIndex = idx"
          @click.stop="selectOption(opt, { restoreFocus: true })"
        >
          <slot
            name="option"
            :option="opt"
            :selected="isSelected(opt)"
            :active="activeIndex === idx"
          >
            {{ getDisplayName(opt) }}
          </slot>
        </div>

        <!-- Opsi Tambah Data Baru -->
        <div
          v-if="showCreateOption"
          :id="createOptionId"
          :ref="
            (el) => {
              if (el) optionRefs[filteredOptions.length] = el
            }
          "
          role="option"
          :aria-selected="activeIndex === filteredOptions.length ? 'true' : 'false'"
          class="create-option-item flex cursor-pointer items-center gap-2 border-t border-dashed border-line bg-canvas px-3 py-2.5 font-medium text-primary transition-colors hover:bg-primary/10"
          :class="[
            isPilot ? 'text-type-ui' : 'text-sm',
            activeIndex === filteredOptions.length ? 'bg-primary/10' : undefined,
          ]"
          @mouseenter="activeIndex = filteredOptions.length"
          @click.stop="handleCreateClick({ restoreFocus: true })"
        >
          <Plus class="create-plus size-4 shrink-0" aria-hidden="true" />
          <span>{{ createPromptText }}</span>
        </div>
      </div>
    </div>
  </div>
</template>
