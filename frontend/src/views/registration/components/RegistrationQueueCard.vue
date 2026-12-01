<script setup>
import { ListOrdered, SkipBack, SkipForward, Volume2 } from 'lucide-vue-next'
import BaseButton from '@/components/ui/BaseButton.vue'

defineProps({
  queueNumber: {
    type: String,
    default: '—',
  },
  canPrev: {
    type: Boolean,
    default: false,
  },
  disabled: {
    type: Boolean,
    default: false,
  },
})

const emit = defineEmits(['call', 'prev', 'next'])
</script>

<template>
  <section class="w-full overflow-hidden rounded-xl border border-line bg-surface">
    <header class="flex items-center gap-3 border-b border-line px-5 py-4">
      <div
        class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-primary-subtle text-primary-strong"
        aria-hidden="true"
      >
        <ListOrdered class="size-5" />
      </div>
      <div class="min-w-0">
        <h2 class="text-base font-bold text-fg">NO. ANTRIAN</h2>
        <p class="text-xs text-fg-muted">Loket panggilan antrean pendaftaran</p>
      </div>
    </header>

    <div class="flex flex-col gap-3 p-5">
      <div class="flex items-center justify-between gap-3 rounded-lg border border-line bg-canvas px-4 py-3">
        <div
          class="font-mono text-2xl font-bold tracking-wide text-primary-strong tabular-nums"
          aria-label="Nomor Antrean Aktif"
        >
          {{ queueNumber }}
        </div>
        <BaseButton variant="primary" :disabled="disabled" @click="emit('call')">
          <template #icon><Volume2 class="size-4" aria-hidden="true" /></template>
          Panggil
        </BaseButton>
      </div>

      <div class="grid grid-cols-2 gap-3">
        <BaseButton variant="secondary" :disabled="!canPrev || disabled" @click="emit('prev')">
          <template #icon><SkipBack class="size-4" aria-hidden="true" /></template>
          Prev
        </BaseButton>

        <BaseButton variant="secondary" :disabled="disabled" @click="emit('next')">
          Next
          <SkipForward class="size-4" aria-hidden="true" />
        </BaseButton>
      </div>
    </div>
  </section>
</template>
