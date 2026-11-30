<script setup>
import BaseAlert from '@/components/ui/BaseAlert.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseModal from '@/components/ui/BaseModal.vue';
import { formatPosSaleDate, getPosSaleCustomerName } from './posSale.helpers';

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

const handleClose = () => {
  if (props.submitting) return;
  emit('close');
};

const handleConfirm = () => {
  if (props.submitting) return;
  emit('confirm');
};
</script>

<template>
  <BaseModal
    :open="Boolean(isOpen && sale)"
    title="Hapus Penjualan Bebas"
    description="Apakah Anda yakin ingin menghapus transaksi penjualan bebas ini?"
    size="sm"
    :persistent="submitting"
    @close="handleClose"
  >
    <div v-if="sale" class="flex flex-col gap-3">
      <BaseAlert v-if="error" tone="danger" role="alert">
        {{ error }}
      </BaseAlert>

      <p class="text-sm text-fg">
        Transaksi untuk pembeli <strong>{{ getPosSaleCustomerName(sale) }}</strong>
        pada tanggal <strong>{{ formatPosSaleDate(sale) }}</strong>
        akan dihapus. Seluruh pengurangan stok sediaan pada transaksi ini akan dikembalikan secara otomatis ke gudang terkait.
      </p>
    </div>

    <template #footer>
      <BaseButton variant="secondary" :disabled="submitting" @click="handleClose">
        Batal
      </BaseButton>
      <BaseButton
        variant="danger"
        :loading="submitting"
        :disabled="submitting"
        @click="handleConfirm"
      >
        {{ submitting ? 'Menghapus...' : 'Ya, Hapus Data' }}
      </BaseButton>
    </template>
  </BaseModal>
</template>
