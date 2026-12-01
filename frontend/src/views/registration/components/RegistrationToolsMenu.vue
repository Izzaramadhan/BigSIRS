<script setup>
import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue'
import { ChevronDown } from 'lucide-vue-next'
import BaseButton from '@/components/ui/BaseButton.vue'

const props = defineProps({
  items: {
    type: Array,
    required: true,
  },
  label: {
    type: String,
    default: 'Tools',
  },
  menuWidth: {
    type: Number,
    default: 180,
  },
})

const emit = defineEmits(['select'])

const isOpen = ref(false)
const triggerRef = ref(null)
const coords = ref({ top: '0px', left: '0px' })

function close() {
  isOpen.value = false
}

async function toggle() {
  if (isOpen.value) {
    close()
    return
  }
  isOpen.value = true
  await nextTick()
  const el = triggerRef.value?.$el || triggerRef.value
  if (!el || typeof el.getBoundingClientRect !== 'function') return

  const rect = el.getBoundingClientRect()
  const estHeight = props.items.length * 36 + 16
  let left = rect.right - props.menuWidth
  if (left < 8) left = 8

  let top = rect.bottom + 4
  if (top + estHeight > window.innerHeight && rect.top - estHeight - 4 > 8) {
    top = rect.top - estHeight - 4
  }

  coords.value = { top: `${top}px`, left: `${left}px` }
}

function handleSelect(item) {
  close()
  emit('select', item)
}

function handleDocClick(event) {
  if (!isOpen.value) return
  const target = event.target
  if (target?.closest?.('[data-reg-tools-menu]') || target?.closest?.('[data-reg-tools-trigger]')) {
    return
  }
  close()
}

function handleKeydown(event) {
  if (event.key === 'Escape' && isOpen.value) {
    close()
  }
}

onMounted(() => {
  document.addEventListener('click', handleDocClick)
  document.addEventListener('keydown', handleKeydown)
  window.addEventListener('resize', close)
  window.addEventListener('scroll', close, true)
})

onBeforeUnmount(() => {
  document.removeEventListener('click', handleDocClick)
  document.removeEventListener('keydown', handleKeydown)
  window.removeEventListener('resize', close)
  window.removeEventListener('scroll', close, true)
})
</script>

<template>
  <div class="inline-block">
    <BaseButton
      ref="triggerRef"
      data-reg-tools-trigger
      variant="secondary"
      size="sm"
      aria-haspopup="menu"
      :aria-expanded="isOpen"
      @click="toggle"
    >
      <span>{{ label }}</span>
      <ChevronDown class="size-3.5" aria-hidden="true" />
    </BaseButton>

    <Teleport to="body">
      <div
        v-if="isOpen"
        data-reg-tools-menu
        class="fixed z-50 min-w-44 rounded-xl border border-line bg-surface p-1.5 shadow-lg"
        :style="coords"
        role="menu"
      >
        <template v-for="(item, idx) in items" :key="item.key || idx">
          <div v-if="item.divider" class="my-1 border-t border-line" role="separator" />
          <p
            v-else-if="item.section"
            class="px-2.5 py-1 text-xs font-semibold text-fg-muted uppercase"
          >
            {{ item.section }}
          </p>
          <button
            v-else
            type="button"
            role="menuitem"
            class="flex w-full cursor-pointer items-center gap-2 rounded-lg border-0 bg-transparent px-2.5 py-2 text-left text-xs font-medium transition-colors"
            :class="
              item.tone === 'danger'
                ? 'text-danger-strong hover:bg-danger-subtle'
                : 'text-fg hover:bg-canvas hover:text-primary-strong'
            "
            @click="handleSelect(item)"
          >
            <component :is="item.icon" v-if="item.icon" class="size-3.5 shrink-0" aria-hidden="true" />
            <span>{{ item.label }}</span>
          </button>
        </template>
      </div>
    </Teleport>
  </div>
</template>
