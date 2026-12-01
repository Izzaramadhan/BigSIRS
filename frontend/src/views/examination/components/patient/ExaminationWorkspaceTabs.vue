<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { ChevronDown } from 'lucide-vue-next'

defineProps({
  activeTab: {
    type: String,
    required: true,
  },
  activeSubTabs: {
    type: Object,
    required: true,
  },
  hasAllergy: {
    type: Boolean,
    default: false,
  },
  tabMenus: {
    type: Object,
    required: true,
  },
})

const emit = defineEmits(['select-tab', 'select-sub-tab'])

const openDropdown = ref(null)
const navRef = ref(null)

function toggleDropdown(key) {
  openDropdown.value = openDropdown.value === key ? null : key
}

function handleSelectTab(tab) {
  openDropdown.value = null
  emit('select-tab', tab)
}

function handleSelectSubTab(tab, subKey) {
  openDropdown.value = null
  emit('select-sub-tab', { tab, subKey })
}

function handleOutsideClick(event) {
  if (navRef.value && !navRef.value.contains(event.target)) {
    openDropdown.value = null
  }
}

onMounted(() => document.addEventListener('click', handleOutsideClick))
onBeforeUnmount(() => document.removeEventListener('click', handleOutsideClick))

const BASE_TAB_CLASS =
  'inline-flex cursor-pointer items-center gap-1.5 rounded-t-lg border border-b-0 px-3.5 py-2.5 text-xs font-bold tracking-wide transition-colors whitespace-nowrap -mb-px'
</script>

<template>
  <div
    ref="navRef"
    role="tablist"
    aria-label="Menu Pemeriksaan Pasien"
    class="flex flex-wrap items-end gap-1 border-b border-line bg-canvas px-4 pt-3"
    @keydown.escape="openDropdown = null"
  >
    <button
      type="button"
      role="tab"
      :aria-selected="activeTab === 'riwayat'"
      :class="[
        BASE_TAB_CLASS,
        activeTab === 'riwayat'
          ? 'border-line bg-surface text-primary-strong shadow-[inset_0_2px_0_var(--color-primary)]'
          : 'border-transparent bg-transparent text-fg-muted hover:bg-surface/60 hover:text-fg',
      ]"
      @click="handleSelectTab('riwayat')"
    >
      RIWAYAT
    </button>

    <button
      type="button"
      role="tab"
      :aria-selected="activeTab === 'alergi'"
      :class="[
        BASE_TAB_CLASS,
        activeTab === 'alergi'
          ? 'border-line bg-surface text-danger-strong shadow-[inset_0_2px_0_var(--color-danger)]'
          : 'border-transparent bg-transparent text-danger hover:bg-surface/60',
      ]"
      @click="handleSelectTab('alergi')"
    >
      <span>ALERGI</span>
      <span
        v-if="hasAllergy"
        title="Pasien memiliki catatan alergi"
        class="inline-flex size-4 items-center justify-center rounded-full bg-danger text-[10px] font-bold text-white"
      >
        !
      </span>
    </button>

    <div
      v-for="dropdown in [
        { key: 'pemeriksaan', label: 'PEMERIKSAAN', items: tabMenus.pemeriksaan || [] },
      ]"
      :key="dropdown.key"
      class="relative"
    >
      <button
        type="button"
        role="tab"
        :aria-selected="activeTab === dropdown.key"
        :aria-expanded="openDropdown === dropdown.key"
        :class="[
          BASE_TAB_CLASS,
          activeTab === dropdown.key
            ? 'border-line bg-surface text-primary-strong shadow-[inset_0_2px_0_var(--color-primary)]'
            : 'border-transparent bg-transparent text-fg-muted hover:bg-surface/60 hover:text-fg',
        ]"
        @click.stop="toggleDropdown(dropdown.key)"
      >
        <span>{{ dropdown.label }}</span>
        <ChevronDown
          class="size-3.5 transition-transform"
          :class="openDropdown === dropdown.key ? 'rotate-180' : undefined"
          aria-hidden="true"
        />
      </button>

      <div
        v-if="openDropdown === dropdown.key"
        role="menu"
        class="absolute left-0 z-40 mt-1 min-w-52 rounded-lg border border-line bg-surface p-1 shadow-lg"
      >
        <button
          v-for="sub in dropdown.items"
          :key="sub.key"
          type="button"
          role="menuitem"
          class="block w-full rounded-md px-3 py-2 text-left text-xs font-semibold transition-colors hover:bg-canvas"
          :class="
            activeTab === dropdown.key && activeSubTabs[dropdown.key] === sub.key
              ? 'bg-primary-subtle text-primary-strong'
              : 'text-fg'
          "
          @click="handleSelectSubTab(dropdown.key, sub.key)"
        >
          {{ sub.label }}
        </button>
      </div>
    </div>

    <button
      type="button"
      role="tab"
      :aria-selected="activeTab === 'diagnosis'"
      :class="[
        BASE_TAB_CLASS,
        activeTab === 'diagnosis'
          ? 'border-line bg-surface text-primary-strong shadow-[inset_0_2px_0_var(--color-primary)]'
          : 'border-transparent bg-transparent text-fg-muted hover:bg-surface/60 hover:text-fg',
      ]"
      @click="handleSelectTab('diagnosis')"
    >
      DIAGNOSIS
    </button>

    <button
      type="button"
      role="tab"
      :aria-selected="activeTab === 'tindakan'"
      :class="[
        BASE_TAB_CLASS,
        activeTab === 'tindakan'
          ? 'border-line bg-surface text-primary-strong shadow-[inset_0_2px_0_var(--color-primary)]'
          : 'border-transparent bg-transparent text-fg-muted hover:bg-surface/60 hover:text-fg',
      ]"
      @click="handleSelectTab('tindakan')"
    >
      TINDAKAN
    </button>

    <div
      v-for="dropdown in [
        { key: 'order', label: 'ORDER', items: tabMenus.order || [] },
        { key: 'operasi', label: 'OPERASI', items: tabMenus.operasi || [] },
      ]"
      :key="dropdown.key"
      class="relative"
    >
      <button
        type="button"
        role="tab"
        :aria-selected="activeTab === dropdown.key"
        :aria-expanded="openDropdown === dropdown.key"
        :class="[
          BASE_TAB_CLASS,
          activeTab === dropdown.key
            ? 'border-line bg-surface text-primary-strong shadow-[inset_0_2px_0_var(--color-primary)]'
            : 'border-transparent bg-transparent text-fg-muted hover:bg-surface/60 hover:text-fg',
        ]"
        @click.stop="toggleDropdown(dropdown.key)"
      >
        <span>{{ dropdown.label }}</span>
        <ChevronDown
          class="size-3.5 transition-transform"
          :class="openDropdown === dropdown.key ? 'rotate-180' : undefined"
          aria-hidden="true"
        />
      </button>

      <div
        v-if="openDropdown === dropdown.key"
        role="menu"
        class="absolute left-0 z-40 mt-1 min-w-52 rounded-lg border border-line bg-surface p-1 shadow-lg"
      >
        <button
          v-for="sub in dropdown.items"
          :key="sub.key"
          type="button"
          role="menuitem"
          class="block w-full rounded-md px-3 py-2 text-left text-xs font-semibold transition-colors hover:bg-canvas"
          :class="
            activeTab === dropdown.key && activeSubTabs[dropdown.key] === sub.key
              ? 'bg-primary-subtle text-primary-strong'
              : 'text-fg'
          "
          @click="handleSelectSubTab(dropdown.key, sub.key)"
        >
          {{ sub.label }}
        </button>
      </div>
    </div>

    <button
      type="button"
      role="tab"
      :aria-selected="activeTab === 'resume'"
      :class="[
        BASE_TAB_CLASS,
        activeTab === 'resume'
          ? 'border-line bg-surface text-primary-strong shadow-[inset_0_2px_0_var(--color-primary)]'
          : 'border-transparent bg-transparent text-fg-muted hover:bg-surface/60 hover:text-fg',
      ]"
      @click="handleSelectTab('resume')"
    >
      RESUME MEDIS
    </button>

    <button
      type="button"
      role="tab"
      :aria-selected="activeTab === 'tagihan'"
      :class="[
        BASE_TAB_CLASS,
        activeTab === 'tagihan'
          ? 'border-line bg-surface text-primary-strong shadow-[inset_0_2px_0_var(--color-primary)]'
          : 'border-transparent bg-transparent text-fg-muted hover:bg-surface/60 hover:text-fg',
      ]"
      @click="handleSelectTab('tagihan')"
    >
      TAGIHAN
    </button>
  </div>
</template>
