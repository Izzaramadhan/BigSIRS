<script setup>
import { onMounted, onUnmounted, ref } from 'vue';
import { ChevronDown, CircleAlert, LoaderCircle, Search, X } from 'lucide-vue-next';
import BaseButton from '@/components/ui/BaseButton.vue';
import { fieldControlClass } from '@/components/ui/fieldControlClass';

const props = defineProps({
  id: {
    type: String,
    required: true
  },
  modelValue: {
    type: [Number, String],
    default: ''
  },
  isDisabled: {
    type: Boolean,
    default: false
  },
  effectiveInvalid: {
    type: Boolean,
    default: false
  },
  inputComboboxAriaAttrs: {
    type: Object,
    required: true
  },
  displayInputValue: {
    type: String,
    default: ''
  },
  displayPlaceholder: {
    type: String,
    default: ''
  },
  hasClearableValue: {
    type: Boolean,
    default: false
  },
  clearAriaLabel: {
    type: String,
    default: 'Hapus sediaan terpilih'
  },
  loading: {
    type: Boolean,
    default: false
  },
  hasSearched: {
    type: Boolean,
    default: false
  },
  shouldShowDropdown: {
    type: Boolean,
    default: false
  },
  trimmedQuery: {
    type: String,
    default: ''
  },
  errorMessage: {
    type: String,
    default: ''
  },
  options: {
    type: Array,
    default: () => []
  },
  highlightedIndex: {
    type: Number,
    default: -1
  },
  listboxId: {
    type: String,
    required: true
  },
  optionId: {
    type: Function,
    required: true
  },
  setOptionRef: {
    type: Function,
    required: true
  },
  minCharMessage: {
    type: String,
    default: 'Ketik minimal 2 karakter'
  },
  loadingMessage: {
    type: String,
    default: 'Mencari sediaan...'
  },
  clearTabindex: {
    type: [Number, String],
    default: undefined
  }
});

const emit = defineEmits([
  'input',
  'focus',
  'keydown',
  'clear',
  'retry',
  'select',
  'highlight',
  'close-dropdown'
]);

const containerRef = ref(null);
const inputRef = ref(null);

const handleBoxClick = () => {
  if (props.isDisabled) return;
  inputRef.value?.focus();
};

const handleClearClick = () => {
  emit('clear');
  inputRef.value?.focus();
};

const handleClickOutside = (event) => {
  if (containerRef.value && !containerRef.value.contains(event.target)) {
    emit('close-dropdown');
  }
};

onMounted(() => {
  document.addEventListener('click', handleClickOutside);
});

onUnmounted(() => {
  document.removeEventListener('click', handleClickOutside);
});
</script>

<template>
  <div ref="containerRef" class="relative w-full">
    <div
      class="select-box relative flex items-center"
      :class="{ 'is-disabled opacity-65': isDisabled }"
      @click="handleBoxClick"
    >
      <Search
        class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-fg-muted"
        aria-hidden="true"
      />

      <input
        :id="id"
        ref="inputRef"
        type="text"
        v-bind="inputComboboxAriaAttrs"
        :value="displayInputValue"
        :placeholder="displayPlaceholder"
        :disabled="isDisabled"
        autocomplete="off"
        :class="[
          fieldControlClass({ invalid: effectiveInvalid, withIcon: true }),
          'main-search-input pr-12'
        ]"
        @input="emit('input', $event)"
        @focus="emit('focus')"
        @keydown="emit('keydown', $event)"
      />

      <div class="absolute top-1/2 right-3 flex -translate-y-1/2 items-center gap-1.5">
        <button
          v-if="hasClearableValue && !isDisabled"
          type="button"
          class="inline-flex size-6 cursor-pointer items-center justify-center rounded border-0 bg-transparent text-fg-muted transition-colors hover:bg-canvas hover:text-fg"
          :title="clearAriaLabel"
          :aria-label="clearAriaLabel"
          :tabindex="clearTabindex"
          @click.stop="handleClearClick"
        >
          <X class="size-3.5" aria-hidden="true" />
        </button>

        <LoaderCircle
          v-if="loading"
          class="size-4 animate-spin text-primary"
          aria-hidden="true"
        />
        <ChevronDown
          v-else
          class="size-4 text-fg-muted transition-transform"
          :class="{ 'rotate-180': shouldShowDropdown }"
          aria-hidden="true"
        />
      </div>
    </div>

    <div
      v-if="shouldShowDropdown"
      class="dropdown-popover absolute right-0 left-0 z-30 mt-1.5 max-h-72 overflow-y-auto rounded-xl border border-line bg-surface shadow-lg"
    >
      <div class="p-1.5">
        <div
          v-if="trimmedQuery.length === 1"
          :id="listboxId"
          role="status"
          aria-live="polite"
          class="flex items-center gap-2 px-3 py-2.5 text-sm text-fg-muted"
        >
          <CircleAlert class="size-4 shrink-0 text-fg-muted" aria-hidden="true" />
          <span class="font-medium">{{ minCharMessage }}</span>
        </div>

        <div
          v-else-if="loading && options.length === 0"
          :id="listboxId"
          role="status"
          aria-live="polite"
          class="flex items-center gap-2 px-3 py-3 text-sm text-fg-muted"
        >
          <LoaderCircle class="size-4 animate-spin text-primary" aria-hidden="true" />
          <span>{{ loadingMessage }}</span>
        </div>

        <div
          v-else-if="errorMessage"
          :id="listboxId"
          role="status"
          aria-live="polite"
          class="flex flex-col items-start gap-2 px-3 py-3 text-sm"
        >
          <span class="font-medium text-danger-strong">{{ errorMessage }}</span>
          <BaseButton
            variant="secondary"
            size="sm"
            class="btn-retry"
            @click.stop="emit('retry')"
          >
            Coba Lagi
          </BaseButton>
        </div>

        <div
          v-else-if="hasSearched && options.length === 0"
          :id="listboxId"
          role="status"
          aria-live="polite"
        >
          <slot name="empty">
            <div class="px-3 py-3 text-sm font-medium text-fg-muted">
              Sediaan tidak ditemukan pada gudang ini
            </div>
          </slot>
        </div>

        <ul
          v-else-if="options.length > 0"
          :id="listboxId"
          role="listbox"
          aria-label="Pilihan stok sediaan"
          class="flex list-none flex-col gap-0.5 p-0"
        >
          <li
            v-for="(opt, idx) in options"
            :id="optionId(idx)"
            :key="opt.stock_id || idx"
            :ref="(el) => setOptionRef(idx, el)"
            role="option"
            :aria-selected="String(opt.stock_id) === String(modelValue) ? 'true' : 'false'"
            class="option-item cursor-pointer rounded-lg px-3 py-2 text-left transition-colors hover:bg-canvas"
            :class="{
              'bg-primary-subtle': highlightedIndex === idx || String(opt.stock_id) === String(modelValue)
            }"
            @click="emit('select', opt)"
            @mouseenter="emit('highlight', idx)"
          >
            <slot name="option" :option="opt" />
          </li>
        </ul>
      </div>
    </div>
  </div>
</template>
