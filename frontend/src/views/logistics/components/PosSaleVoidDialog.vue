<script setup>
import { ref, watch } from 'vue';
import { Ban } from 'lucide-vue-next';
import BaseAlert from '@/components/ui/BaseAlert.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseField from '@/components/ui/BaseField.vue';
import BaseModal from '@/components/ui/BaseModal.vue';
import BaseTextarea from '@/components/ui/BaseTextarea.vue';
import { formatNumberID, getPosSaleCustomerName } from './posSale.helpers';

const props = defineProps({
  isOpen: {
    type: Boolean,
    default: false
  },
  sale: {
    type: Object,
    default: null
  },
  submitting: {
    type: Boolean,
    default: false
  },
  error: {
    type: String,
    default: ''
  }
});

const emit = defineEmits(['close', 'confirm']);

const voidReason = ref('');
const reasonError = ref('');

watch(
  () => props.isOpen,
  (val) => {
    if (val) {
      reasonError.value = '';
      voidReason.value = 'Pembatalan transaksi oleh kasir (koreksi data kasir / permintaan pembeli)';
    }
  }
);

const handleClose = () => {
  if (props.submitting) return;
  emit('close');
};

const handleConfirm = () => {
  if (props.submitting) return;
  const trimmed = voidReason.value.trim();
  if (!trimmed) {
    reasonError.value = 'Alasan pembatalan wajib diisi.';
    return;
  }
  reasonError.value = '';
  emit('confirm', {
    id: props.sale?.id,
    reason: trimmed
  });
};
</script>

<template>
  <BaseModal
    :open="Boolean(isOpen && sale)"
    title="Batalkan Transaksi Kasir (Void)"
    description="Tindakan ini akan membatalkan status pembayaran nota kasir."
    size="md"
    :persistent="submitting"
    @close="handleClose"
  >
    <div v-if="sale" class="flex flex-col gap-4">
      <BaseAlert v-if="error" tone="danger" role="alert">
        {{ error }}
      </BaseAlert>

      <div class="flex flex-col gap-2 rounded-xl border border-line bg-canvas p-4 text-sm">
        <div class="flex items-center justify-between gap-2">
          <span class="text-fg-muted">No. Transaksi</span>
          <span class="font-mono font-bold text-fg">{{ sale.transactionNumber || `#${sale.id}` }}</span>
        </div>
        <div class="flex items-center justify-between gap-2">
          <span class="text-fg-muted">Nama Pembeli</span>
          <span class="font-medium text-fg">{{ getPosSaleCustomerName(sale) }}</span>
        </div>
        <div class="flex items-center justify-between gap-2">
          <span class="text-fg-muted">Total Pembayaran</span>
          <span class="font-mono font-bold text-danger-strong tabular-nums">
            Rp {{ formatNumberID(sale.totalAmount || 0) }}
          </span>
        </div>
      </div>

      <BaseAlert tone="warning">
        <strong>Perhatian:</strong> Seluruh item sediaan obat/BMHP dalam transaksi ini akan secara
        otomatis dikembalikan ke stok inventori kasir lokal.
      </BaseAlert>

      <BaseField
        id="void-reason"
        v-slot="field"
        label="Alasan Pembatalan / Void"
        required
        :disabled="submitting"
        :error="reasonError"
      >
        <BaseTextarea
          v-bind="field"
          v-model="voidReason"
          :rows="3"
          placeholder="Tuliskan alasan pembatalan transaksi..."
          required
          :disabled="submitting"
          @input="reasonError = ''"
        />
      </BaseField>
    </div>

    <template #footer>
      <BaseButton variant="secondary" :disabled="submitting" @click="handleClose">
        Tutup
      </BaseButton>
      <BaseButton
        variant="danger"
        :loading="submitting"
        :disabled="submitting"
        @click="handleConfirm"
      >
        <template #icon><Ban class="size-4" aria-hidden="true" /></template>
        {{ submitting ? 'Membatalkan...' : 'Ya, Batalkan Transaksi' }}
      </BaseButton>
    </template>
  </BaseModal>
</template>
