<script setup>
import { computed, ref, watch } from 'vue';
import BaseAlert from '@/components/ui/BaseAlert.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseField from '@/components/ui/BaseField.vue';
import BaseModal from '@/components/ui/BaseModal.vue';
import BaseTextarea from '@/components/ui/BaseTextarea.vue';
import { formatGoodsIssueDate } from './goodsIssue.helpers';

const props = defineProps({
  isOpen: {
    type: Boolean,
    default: false
  },
  issue: {
    type: Object,
    default: null
  },
  isSubmitting: {
    type: Boolean,
    default: false
  },
  error: {
    type: String,
    default: ''
  }
});

const emit = defineEmits(['close', 'confirm']);

const reason = ref('');
const validationError = ref('');

watch(
  () => props.isOpen,
  (val) => {
    if (val) {
      reason.value = '';
      validationError.value = '';
    }
  }
);

watch(reason, () => {
  if (validationError.value) {
    validationError.value = '';
  }
});

const isCompletedDoc = computed(
  () => props.issue?.status === 'Selesai' || props.issue?.statusCode === 'completed'
);

const modalDescription = computed(() =>
  isCompletedDoc.value
    ? 'Dokumen pengeluaran yang sudah selesai akan dibatalkan dan seluruh stok item terkait akan dikembalikan ke gudang.'
    : 'Draft pengeluaran ini akan ditandai Dibatalkan dan tidak lagi dapat diubah atau difinalisasi.'
);

const handleClose = () => {
  if (props.isSubmitting) return;
  emit('close');
};

const handleConfirm = () => {
  if (props.isSubmitting) return;
  const trimmed = reason.value.trim();
  if (!trimmed) {
    validationError.value = 'Alasan pembatalan wajib diisi.';
    return;
  }
  if (trimmed.length < 3) {
    validationError.value = 'Alasan pembatalan minimal 3 karakter.';
    return;
  }
  validationError.value = '';
  emit('confirm', {
    id: props.issue?.id,
    reason: trimmed
  });
};
</script>

<template>
  <BaseModal
    :open="Boolean(isOpen && issue)"
    title="Batalkan Pengeluaran Barang"
    :description="modalDescription"
    size="sm"
    :persistent="isSubmitting"
    @close="handleClose"
  >
    <div v-if="issue" class="flex flex-col gap-4">
      <BaseAlert v-if="error" tone="danger" role="alert">
        {{ error }}
      </BaseAlert>

      <dl class="grid grid-cols-[120px_1fr] gap-x-3 gap-y-2 rounded-lg border border-line bg-canvas p-3.5 text-sm">
        <dt class="text-fg-muted">Tanggal</dt>
        <dd class="font-semibold text-fg tabular-nums">{{ formatGoodsIssueDate(issue) }}</dd>
        <dt class="text-fg-muted">Petugas</dt>
        <dd class="font-semibold text-fg">{{ issue.officerName || issue.officer_name || '-' }}</dd>
        <dt class="text-fg-muted">Status Saat Ini</dt>
        <dd class="font-semibold text-fg">{{ issue.status || 'Draft' }}</dd>
      </dl>

      <BaseField v-slot="field" label="Alasan Pembatalan" required :error="validationError">
        <BaseTextarea
          v-bind="field"
          v-model="reason"
          :rows="3"
          :disabled="isSubmitting"
          placeholder="Tuliskan alasan pembatalan transaksi..."
        />
      </BaseField>
    </div>

    <template #footer>
      <BaseButton variant="secondary" :disabled="isSubmitting" @click="handleClose">
        Tutup
      </BaseButton>
      <BaseButton variant="danger" :loading="isSubmitting" @click="handleConfirm">
        Ya, Batalkan
      </BaseButton>
    </template>
  </BaseModal>
</template>
