<script setup>
import BaseAlert from '@/components/ui/BaseAlert.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseModal from '@/components/ui/BaseModal.vue';

const props = defineProps({
  isOpen: {
    type: Boolean,
    required: true
  },
  invoice: {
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

const handleClose = () => {
  if (props.isSubmitting) return;
  emit('close');
};

const handleConfirm = () => {
  if (props.isSubmitting) return;
  emit('confirm');
};
</script>

<template>
  <BaseModal
    :open="Boolean(isOpen && invoice)"
    title="Konfirmasi Hapus Faktur"
    size="sm"
    :persistent="isSubmitting"
    @close="handleClose"
  >
    <div class="flex flex-col gap-3">
      <BaseAlert v-if="error" tone="danger" role="alert">
        {{ error }}
      </BaseAlert>

      <p class="text-sm text-fg">
        Apakah Anda yakin ingin menghapus faktur
        <strong>{{ invoice?.invoiceNumber }}</strong> ({{ invoice?.supplierName }})?
      </p>
      <p class="text-xs text-fg-muted">
        Tindakan ini tidak dapat dibatalkan.
      </p>
    </div>

    <template #footer>
      <BaseButton variant="secondary" :disabled="isSubmitting" @click="handleClose">
        Batal
      </BaseButton>
      <BaseButton
        variant="danger"
        :loading="isSubmitting"
        :disabled="isSubmitting"
        @click="handleConfirm"
      >
        {{ isSubmitting ? 'Menghapus...' : 'Ya, Hapus Faktur' }}
      </BaseButton>
    </template>
  </BaseModal>
</template>
