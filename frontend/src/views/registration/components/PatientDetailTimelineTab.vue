<script setup>
import { computed, ref } from 'vue'
import {
  Bed,
  Building2,
  CircleAlert,
  Clock,
  CreditCard,
  FlaskConical,
  LoaderCircle,
  Pill,
  Scan,
  Stethoscope,
  User,
  UserPlus,
} from 'lucide-vue-next'
import BaseBadge from '@/components/ui/BaseBadge.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseEmptyState from '@/components/ui/BaseEmptyState.vue'
import { PATIENT_TIMELINE_CATEGORIES } from '@/composables/registration/patient.helpers'
import { formatDateTimeIndo } from '@/utils/patientFormatters'

const props = defineProps({
  events: {
    type: Array,
    default: () => [],
  },
  loading: {
    type: Boolean,
    default: false,
  },
  error: {
    type: String,
    default: '',
  },
})

const emit = defineEmits(['retry'])

const activeCategory = ref('all')

const categoryCounts = computed(() => {
  const counts = Object.fromEntries(PATIENT_TIMELINE_CATEGORIES.map((c) => [c.key, 0]))
  counts.all = props.events.length
  for (const ev of props.events) {
    if (Object.hasOwn(counts, ev.type)) {
      counts[ev.type] += 1
    }
  }
  return counts
})

const filteredEvents = computed(() => {
  if (activeCategory.value === 'all') return props.events
  return props.events.filter((ev) => ev.type === activeCategory.value)
})

const EVENT_ICONS = {
  admisi: UserPlus,
  pemeriksaan: Stethoscope,
  farmasi: Pill,
  laboratorium: FlaskConical,
  radiologi: Scan,
  rawat_inap: Bed,
  billing: CreditCard,
}

const VALID_BADGE_TONES = new Set(['neutral', 'primary', 'success', 'warning', 'danger'])

function eventIcon(type) {
  return EVENT_ICONS[type] || Clock
}

function resolveBadgeTone(variant) {
  if (VALID_BADGE_TONES.has(variant)) return variant
  return 'neutral'
}
</script>

<template>
  <div id="tabpanel-timeline" role="tabpanel" aria-labelledby="tab-timeline" class="flex flex-col gap-4">
    <div class="flex flex-wrap gap-2">
      <BaseButton
        v-for="cat in PATIENT_TIMELINE_CATEGORIES"
        :key="cat.key"
        size="sm"
        :variant="activeCategory === cat.key ? 'primary' : 'secondary'"
        @click="activeCategory = cat.key"
      >
        {{ cat.label }} ({{ categoryCounts[cat.key] ?? 0 }})
      </BaseButton>
    </div>

    <div v-if="loading" class="flex items-center justify-center gap-2 py-12 text-sm text-fg-muted">
      <LoaderCircle class="size-5 animate-spin text-primary" aria-hidden="true" />
      <span>Menyusun kronologi pelayanan medis pasien...</span>
    </div>

    <BaseEmptyState
      v-else-if="error"
      framed
      tone="danger"
      :icon="CircleAlert"
      title="Gagal memuat timeline pelayanan"
      :description="error"
    >
      <template #action>
        <BaseButton variant="secondary" @click="emit('retry')">Coba Lagi</BaseButton>
      </template>
    </BaseEmptyState>

    <BaseEmptyState
      v-else-if="filteredEvents.length === 0"
      framed
      :icon="Clock"
      title="Belum Ada Aktivitas Pelayanan"
      :description="
        events.length > 0
          ? 'Tidak ada aktivitas untuk kategori yang dipilih.'
          : 'Belum ada riwayat aktivitas klinis, penunjang, atau billing tercatat di sistem untuk pasien ini.'
      "
    />

    <div v-else class="flex flex-col gap-3">
      <div
        v-for="ev in filteredEvents"
        :key="ev.id"
        class="flex gap-3 rounded-xl border border-line bg-canvas p-4"
      >
        <div
          class="flex size-9 shrink-0 items-center justify-center rounded-full bg-primary-subtle text-primary-strong"
          aria-hidden="true"
        >
          <component :is="eventIcon(ev.type)" class="size-4" />
        </div>

        <div class="flex min-w-0 flex-1 flex-col gap-2">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex flex-wrap items-center gap-2">
              <BaseBadge tone="primary">{{ ev.category }}</BaseBadge>
              <h5 class="text-sm font-semibold text-fg">{{ ev.title }}</h5>
            </div>
            <span class="text-xs text-fg-muted">{{ formatDateTimeIndo(ev.timestamp) }}</span>
          </div>

          <div class="flex flex-wrap items-center gap-3 text-xs text-fg-muted">
            <span class="inline-flex items-center gap-1 font-medium text-fg">
              <Building2 class="size-3.5" aria-hidden="true" />
              {{ ev.unit }}
            </span>
            <span v-if="ev.practitioner" class="inline-flex items-center gap-1">
              <User class="size-3.5" aria-hidden="true" />
              {{ ev.practitioner }}
            </span>
            <BaseBadge :tone="resolveBadgeTone(ev.status_variant)">
              {{ ev.status }}
            </BaseBadge>
          </div>

          <p v-if="ev.notes" class="rounded-lg bg-surface px-3 py-2 text-xs text-fg-muted">
            {{ ev.notes }}
          </p>
        </div>
      </div>
    </div>
  </div>
</template>
