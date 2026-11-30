<script setup>
import { computed } from 'vue';
import BaseConfirmDialog from '@/components/ui/BaseConfirmDialog.vue';
import { formatGoodsIssueDate, getGoodsIssuePurposeDisplay } from './goodsIssue.helpers';

const props = defineProps({
  isOpen: {
    type: Boolean,
    required: true
  },
  issue: {
    type: Object,
    default: null
  },
  isSubmitting: {
    type: Boolean,
    default: false
  }
});

const emit = defineEmits(['close', 'confirm']);

const confirmMessage = computed(() => {
  if (!props.issue) return 'Apakah Anda yakin ingin menghapus draft pengeluaran barang ini?';
  const dateLabel = formatGoodsIssueDate(props.issue);
  const officer = props.issue.officerName || props.issue.officer_name || '-';
  const purpose = getGoodsIssuePurposeDisplay(props.issue);
  return `Hapus draft pengeluaran barang tanggal ${dateLabel} atas nama ${officer} (keperluan: ${purpose})?`;
});
</script>

<template>
  <BaseConfirmDialog
    :open="Boolean(isOpen && issue)"
    title="Konfirmasi Hapus Data"
    :message="confirmMessage"
    confirm-text="Ya, Hapus"
    tone="danger"
    :loading="isSubmitting"
    @close="emit('close')"
    @confirm="emit('confirm')"
  />
</template>
