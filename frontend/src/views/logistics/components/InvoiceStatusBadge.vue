<script setup>
import BaseBadge from '@/components/ui/BaseBadge.vue';

defineProps({
  status: {
    type: String,
    required: true
  },
  isOverdue: {
    type: Boolean,
    default: false
  }
});
</script>

<template>
  <div class="inline-flex flex-col items-start gap-1">
    <BaseBadge :tone="status === 'Lunas' ? 'success' : 'neutral'" size="sm">
      {{ status }}
    </BaseBadge>
    <BaseBadge v-if="status !== 'Lunas' && isOverdue" tone="danger" size="sm">
      Lewat Jatuh Tempo
    </BaseBadge>
  </div>
</template>
