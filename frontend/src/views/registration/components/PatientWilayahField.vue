<script setup>
import { onBeforeUnmount, ref } from 'vue'
import { LoaderCircle, Search, X } from 'lucide-vue-next'
import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseField from '@/components/ui/BaseField.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import {
  formatWilayahRegionLabel,
  normalizeWilayahItem,
} from '@/composables/registration/patient.helpers'
import lookupService from '@/services/core/lookup.service'

const props = defineProps({
  query: {
    type: String,
    default: '',
  },
  selectedRegion: {
    type: String,
    default: '',
  },
  hasSelectedVillage: {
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
})

const emit = defineEmits(['update:query', 'select', 'clear'])

const isDropdownOpen = ref(false)
const wilayahResults = ref([])
const isSearching = ref(false)
const searchError = ref('')

let searchTimer = null
let requestSeq = 0

onBeforeUnmount(() => {
  clearTimeout(searchTimer)
  requestSeq += 1
})

function handleFocus() {
  if (wilayahResults.value.length > 0) {
    isDropdownOpen.value = true
  }
}

function handleKeydown(event) {
  if (event.key === 'Escape') {
    isDropdownOpen.value = false
  }
}

function handleQueryUpdate(value) {
  const nextQuery = String(value ?? '')
  emit('update:query', nextQuery)

  if (props.hasSelectedVillage && nextQuery !== props.selectedRegion) {
    emit('clear', { keepQuery: true })
  }

  isDropdownOpen.value = true
  searchError.value = ''
  clearTimeout(searchTimer)

  const trimmed = nextQuery.trim()
  if (!trimmed || trimmed.length < 2) {
    requestSeq += 1
    wilayahResults.value = []
    isSearching.value = false
    return
  }

  const seq = ++requestSeq
  searchTimer = setTimeout(async () => {
    isSearching.value = true
    try {
      const res = await lookupService.getVillages({ search: trimmed })
      if (seq !== requestSeq) return
      const rows = Array.isArray(res) ? res : []
      wilayahResults.value = rows.map(normalizeWilayahItem).filter(Boolean)
    } catch {
      if (seq !== requestSeq) return
      wilayahResults.value = []
      searchError.value = 'Gagal memuat daftar wilayah dari server.'
    } finally {
      if (seq === requestSeq) {
        isSearching.value = false
      }
    }
  }, 250)
}

function handleSelect(item) {
  const label = formatWilayahRegionLabel(item)
  isDropdownOpen.value = false
  emit('select', {
    region: label,
    village_id: item.id ? String(item.id) : '',
    district_id: item.district_id ? String(item.district_id) : '',
    regency_id: item.regency_id ? String(item.regency_id) : '',
    province_id: item.province_id ? String(item.province_id) : '',
    postal_code: item.kodepos || '',
  })
}

function handleClear() {
  clearTimeout(searchTimer)
  requestSeq += 1
  wilayahResults.value = []
  searchError.value = ''
  isSearching.value = false
  isDropdownOpen.value = false
  emit('clear', { keepQuery: false })
}
</script>

<template>
  <div class="relative">
    <BaseField id="wilayah" v-slot="field" label="Wilayah" required :error="error">
      <div class="flex items-center gap-1.5">
        <div class="relative flex-1">
          <BaseInput
            v-bind="field"
            :model-value="query"
            :disabled="disabled"
            placeholder="Ketik nama kelurahan / desa untuk mencari wilayah..."
            @focus="handleFocus"
            @keydown="handleKeydown"
            @update:model-value="handleQueryUpdate"
          />
          <LoaderCircle
            v-if="isSearching"
            class="pointer-events-none absolute top-1/2 right-3 size-4 -translate-y-1/2 animate-spin text-primary"
            aria-hidden="true"
          />
          <Search
            v-else-if="!query"
            class="pointer-events-none absolute top-1/2 right-3 size-4 -translate-y-1/2 text-fg-muted"
            aria-hidden="true"
          />
        </div>

        <BaseButton
          v-if="query"
          variant="ghost"
          size="icon"
          aria-label="Hapus Wilayah"
          :disabled="disabled"
          @click="handleClear"
        >
          <X class="size-4" aria-hidden="true" />
        </BaseButton>
      </div>
    </BaseField>

    <ul
      v-if="isDropdownOpen && wilayahResults.length > 0"
      role="listbox"
      aria-label="Pilihan wilayah"
      class="absolute z-40 mt-1 max-h-60 w-full list-none overflow-y-auto rounded-xl border border-line bg-surface p-1 shadow-lg"
    >
      <li v-for="(w, idx) in wilayahResults" :key="w.id || idx">
        <button
          type="button"
          class="flex w-full cursor-pointer flex-col items-start gap-0.5 rounded-lg border-0 bg-transparent px-3 py-2 text-left transition-colors hover:bg-canvas"
          @click="handleSelect(w)"
        >
          <span class="text-sm text-fg">
            <strong class="font-semibold">{{ w.name }}</strong> — Kec. {{ w.district_name }}
          </span>
          <span class="text-xs text-fg-muted">
            {{ w.regency_name }} — {{ w.province_name }} &bull; Kode Pos: {{ w.kodepos || '—' }}
          </span>
        </button>
      </li>
    </ul>

    <div v-else-if="isDropdownOpen && searchError" class="mt-2">
      <BaseAlert tone="danger">{{ searchError }}</BaseAlert>
    </div>

    <div
      v-else-if="isDropdownOpen && query.trim().length >= 2 && !isSearching"
      class="mt-2"
    >
      <BaseAlert tone="warning">Wilayah tidak ditemukan. Periksa kata kunci kelurahan/desa.</BaseAlert>
    </div>
  </div>
</template>
