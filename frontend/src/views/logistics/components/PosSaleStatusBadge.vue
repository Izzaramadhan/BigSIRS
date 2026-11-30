<script setup>
import { computed } from 'vue';
import { Banknote, CreditCard, QrCode } from 'lucide-vue-next';
import BaseBadge from '@/components/ui/BaseBadge.vue';
import { getPosSaleStatusTone } from './posSale.helpers';

const props = defineProps({
  value: {
    type: String,
    required: true
  },
  type: {
    type: String,
    default: 'status'
  }
});

const badgeTone = computed(() => getPosSaleStatusTone(props.value, props.type));

const paymentIcon = computed(() => {
  if (props.type !== 'payment') return null;
  const val = String(props.value || '').toLowerCase();
  if (val.includes('qris')) return QrCode;
  if (val.includes('tunai') || val.includes('cash')) return Banknote;
  if (val.includes('debit') || val.includes('bca') || val.includes('mandiri')) return CreditCard;
  return null;
});
</script>

<template>
  <BaseBadge :tone="badgeTone" size="sm">
    <component
      :is="paymentIcon"
      v-if="type === 'payment' && paymentIcon"
      class="mr-1 size-3.5 shrink-0"
      aria-hidden="true"
    />
    <span
      v-else-if="type === 'status'"
      class="mr-1.5 size-1.5 shrink-0 rounded-full bg-current"
      aria-hidden="true"
    />
    <span>{{ value }}</span>
  </BaseBadge>
</template>
