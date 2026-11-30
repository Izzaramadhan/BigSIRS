<script setup>
import { Power } from 'lucide-vue-next'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseRowActions from '@/components/ui/BaseRowActions.vue'

defineProps({
  showToggle: { type: Boolean, default: false },
  isActive: { type: Boolean, default: false },
})

const emit = defineEmits(['edit', 'delete', 'toggle-status'])
</script>

<template>
  <BaseRowActions @edit="emit('edit')" @delete="emit('delete')">
    <template v-if="showToggle" #prepend>
      <BaseButton
        variant="ghost"
        size="icon"
        :title="isActive ? 'Nonaktifkan' : 'Aktifkan'"
        :aria-label="isActive ? 'Nonaktifkan' : 'Aktifkan'"
        @click="emit('toggle-status')"
      >
        <template #icon><Power class="size-4" aria-hidden="true" /></template>
      </BaseButton>
    </template>
  </BaseRowActions>
</template>
