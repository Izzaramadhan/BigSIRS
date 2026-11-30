<script setup>
import BaseBadge from '@/components/ui/BaseBadge.vue'

defineProps({
  isActive: {
    type: Boolean,
    required: true,
  },
})
</script>

<template>
  <BaseBadge :tone="isActive ? 'success' : 'danger'" typography="pilot">
    {{ isActive ? 'Aktif' : 'Nonaktif' }}
  </BaseBadge>
</template>
