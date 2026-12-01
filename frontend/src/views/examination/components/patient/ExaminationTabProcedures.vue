<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { ClipboardList, Save, Search, Trash2 } from 'lucide-vue-next'
import BaseBadge from '@/components/ui/BaseBadge.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseEmptyState from '@/components/ui/BaseEmptyState.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import { fieldControlClass } from '@/components/ui/fieldControlClass'
import {
  formatCurrencyIDR,
  verifiedPriceOrNull,
} from '@/composables/examination/examination.helpers'

const props = defineProps({
  procedures: {
    type: Array,
    default: () => [],
  },
  procedureCatalog: {
    type: Array,
    default: () => [],
  },
  packageCatalog: {
    type: Array,
    default: () => [],
  },
  doctors: {
    type: Array,
    default: () => [],
  },
  paramedics: {
    type: Array,
    default: () => [],
  },
  defaultDoctor: {
    type: String,
    default: '',
  },
  saving: {
    type: Boolean,
    default: false,
  },
})

const emit = defineEmits([
  'add-procedure',
  'update-procedure-row',
  'remove-procedure',
  'save-procedures',
])

const selectedMode = ref('Satuan')
const searchQuery = ref('')
const showSuggestions = ref(false)
const searchBoxRef = ref(null)

const doctorOptions = computed(() => {
  const list = new Set(props.doctors)
  if (props.defaultDoctor && props.defaultDoctor !== '-' && props.defaultDoctor !== '—') {
    list.add(props.defaultDoctor)
  }
  return Array.from(list)
})

const activeCatalog = computed(() =>
  selectedMode.value === 'Paket' ? props.packageCatalog : props.procedureCatalog,
)

const filteredItems = computed(() => {
  const q = searchQuery.value.trim().toLowerCase()
  if (!q) return activeCatalog.value
  return activeCatalog.value.filter(
    (item) => item.code.toLowerCase().includes(q) || item.name.toLowerCase().includes(q),
  )
})

function pickItem(item) {
  const verifiedTariff = verifiedPriceOrNull(item.tariff ?? item.harga ?? item.price)
  const fallbackDoctor =
    props.defaultDoctor && props.defaultDoctor !== '-' && props.defaultDoctor !== '—'
      ? props.defaultDoctor
      : doctorOptions.value[0] || '-'
  emit('add-procedure', {
    id: `PR-${Date.now()}-${Math.random().toString(36).slice(2, 6)}`,
    procedure_id: item.procedure_id ?? item.id ?? null,
    code: item.code,
    name: item.name,
    mode: selectedMode.value,
    paramedic: props.paramedics[0] || '-',
    doctor: fallbackDoctor,
    quantity: 1,
    tariff: verifiedTariff ?? 0,
    subtotal: verifiedTariff ?? 0,
  })
  searchQuery.value = ''
  showSuggestions.value = false
}

function handleDocumentClick(e) {
  if (searchBoxRef.value && !searchBoxRef.value.contains(e.target)) {
    showSuggestions.value = false
  }
}

onMounted(() => document.addEventListener('click', handleDocumentClick))
onBeforeUnmount(() => document.removeEventListener('click', handleDocumentClick))
</script>

<template>
  <form class="space-y-5" @submit.prevent="emit('save-procedures')">
    <section class="rounded-xl border border-line bg-surface">
      <header class="border-b border-line bg-canvas px-5 py-3">
        <h3 class="text-sm font-bold tracking-wide text-fg">TINDAKAN MEDIS</h3>
      </header>

      <div class="space-y-4 p-5">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-end">
          <div ref="searchBoxRef" class="relative flex-1">
            <label for="cari-tindakan" class="mb-1.5 block text-xs font-semibold text-fg">
              Cari Tindakan / Paket Tindakan
            </label>
            <div class="flex gap-2">
              <BaseInput
                id="cari-tindakan"
                v-model="searchQuery"
                placeholder="Cari kode atau nama tindakan..."
                @focus="showSuggestions = true"
                @input="showSuggestions = true"
                @keydown.enter.prevent="filteredItems.length > 0 && showSuggestions ? pickItem(filteredItems[0]) : (showSuggestions = true)"
              />
              <BaseButton
                variant="secondary"
                aria-label="Cari Tindakan"
                @click="showSuggestions = !showSuggestions"
              >
                <Search class="size-4" aria-hidden="true" />
              </BaseButton>
            </div>

            <div
              v-if="showSuggestions"
              class="absolute left-0 z-40 mt-1 max-h-60 w-full overflow-y-auto rounded-lg border border-line bg-surface p-1 shadow-lg"
            >
              <p v-if="filteredItems.length === 0" class="px-3 py-2 text-xs text-fg-muted">
                Tindakan tidak ditemukan.
              </p>
              <button
                v-for="item in filteredItems"
                v-else
                :key="item.code"
                type="button"
                class="flex w-full items-center justify-between gap-2 rounded-md px-3 py-2 text-left text-xs hover:bg-canvas"
                @click="pickItem(item)"
              >
                <span class="flex items-center gap-2">
                  <span class="rounded bg-primary-subtle px-1.5 py-0.5 font-mono font-bold text-primary-strong">
                    {{ item.code }}
                  </span>
                  <span class="text-fg">{{ item.name }}</span>
                </span>
                <span class="font-mono text-fg-muted">
                  {{ formatCurrencyIDR(verifiedPriceOrNull(item.tariff ?? item.price)) }}
                </span>
              </button>
            </div>
          </div>

          <div class="w-full sm:w-44">
            <label for="procedure-mode-select" class="mb-1.5 block text-xs font-semibold text-fg">
              Mode Tarif
            </label>
            <select
              id="procedure-mode-select"
              v-model="selectedMode"
              aria-label="Jenis Tindakan"
              :class="fieldControlClass()"
              @change="showSuggestions = false"
            >
              <option value="Satuan">Satuan</option>
              <option value="Paket">Paket</option>
            </select>
          </div>
        </div>

        <BaseEmptyState
          v-if="procedures.length === 0"
          :framed="false"
          :icon="ClipboardList"
          title="Belum ada tindakan dipilih"
          description="Cari dan pilih tindakan atau paket tindakan melalui kotak pencarian di atas."
        />

        <div v-else class="overflow-x-auto rounded-lg border border-line">
          <table class="w-full border-collapse text-sm">
            <thead class="bg-canvas text-xs uppercase text-fg-muted">
              <tr>
                <th class="border-b border-line px-3 py-2.5 text-left">Tindakan</th>
                <th class="border-b border-line px-3 py-2.5 text-left">Paramedis</th>
                <th class="border-b border-line px-3 py-2.5 text-left">Dokter</th>
                <th class="border-b border-line px-3 py-2.5 text-center">Aksi</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-line">
              <tr v-for="proc in procedures" :key="proc.id">
                <td class="px-3 py-2.5">
                  <div class="font-semibold text-fg">{{ proc.name }}</div>
                  <div class="mt-1 flex flex-wrap items-center gap-2 text-xs">
                    <BaseBadge tone="primary">{{ proc.mode || 'Satuan' }}</BaseBadge>
                    <span class="font-mono text-fg-muted">
                      {{ formatCurrencyIDR(verifiedPriceOrNull(proc.tariff ?? proc.price)) }}
                    </span>
                  </div>
                </td>
                <td class="px-3 py-2.5">
                  <select
                    :value="proc.paramedic || '-'"
                    aria-label="Pilih Paramedis"
                    :class="fieldControlClass()"
                    @change="emit('update-procedure-row', { id: proc.id, patch: { paramedic: $event.target.value } })"
                  >
                    <option value="-">-</option>
                    <option v-for="pm in paramedics" :key="pm" :value="pm">{{ pm }}</option>
                  </select>
                </td>
                <td class="px-3 py-2.5">
                  <select
                    :value="proc.doctor || '-'"
                    aria-label="Pilih Dokter"
                    :class="fieldControlClass()"
                    @change="emit('update-procedure-row', { id: proc.id, patch: { doctor: $event.target.value } })"
                  >
                    <option value="-">-</option>
                    <option v-for="doc in doctorOptions" :key="doc" :value="doc">{{ doc }}</option>
                  </select>
                </td>
                <td class="px-3 py-2.5 text-center">
                  <BaseButton
                    size="icon"
                    variant="ghost-danger"
                    aria-label="Hapus tindakan"
                    @click="emit('remove-procedure', proc.id)"
                  >
                    <Trash2 class="size-4" aria-hidden="true" />
                  </BaseButton>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </section>

    <div class="flex justify-center">
      <BaseButton type="button" variant="primary" :loading="saving" @click="emit('save-procedures')">
        <Save class="size-4" aria-hidden="true" />
        <span>Simpan Tindakan</span>
      </BaseButton>
    </div>
  </form>
</template>
