<script setup>
import { computed } from 'vue';
import BaseBadge from '@/components/ui/BaseBadge.vue';
import { getGoodsIssueStatusTone } from './goodsIssue.helpers';

const props = defineProps({
  value: {
    type: String,
    required: true
  },
  type: {
    type: String,
    default: 'status' // 'status' | 'purpose'
  }
});

const badgeTone = computed(() => {
  if (props.type === 'purpose') {
    const val = String(props.value || '').toLowerCase();
    if (val.includes('rusak')) return 'danger';
    if (val.includes('kedaluwarsa') || val.includes('pemusnahan')) return 'warning';
    if (val.includes('internal')) return 'primary';
    if (val.includes('sosial') || val.includes('baksos')) return 'success';
    return 'neutral';
  }
  return getGoodsIssueStatusTone(props.value);
});
</script>

<template>
  <BaseBadge :tone="badgeTone" size="sm">
    {{ value }}
  </BaseBadge>
</template>
