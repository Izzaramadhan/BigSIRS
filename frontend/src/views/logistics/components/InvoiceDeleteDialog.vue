<script setup>
defineProps({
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

defineEmits(['close', 'confirm']);
</script>

<template>
  <Teleport to="body">
    <div v-if="isOpen && invoice" class="modal-overlay" @click.self="!isSubmitting && $emit('close')">
      <div class="modal-content modal-sm" role="dialog" aria-modal="true" aria-labelledby="delete-invoice-title">
        <div class="modal-header">
          <h3 id="delete-invoice-title" class="text-danger">Konfirmasi Hapus Faktur</h3>
          <button
            type="button"
            class="btn-close"
            :disabled="isSubmitting"
            @click="!isSubmitting && $emit('close')"
            aria-label="Tutup"
          >
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
              <line x1="18" y1="6" x2="6" y2="18"></line>
              <line x1="6" y1="6" x2="18" y2="18"></line>
            </svg>
          </button>
        </div>

        <div class="modal-body">
          <p v-if="error" role="alert" class="delete-error-message">
            {{ error }}
          </p>
          <p>
            Apakah Anda yakin ingin menghapus faktur
            <strong>{{ invoice.invoiceNumber }}</strong> ({{ invoice.supplierName }})?
          </p>
          <p class="text-secondary delete-warning-text">
            Tindakan ini tidak dapat dibatalkan.
          </p>
        </div>

        <div class="modal-footer">
          <button
            type="button"
            class="btn-cancel"
            :disabled="isSubmitting"
            @click="!isSubmitting && $emit('close')"
          >
            Batal
          </button>
          <button
            type="button"
            class="btn-danger"
            :disabled="isSubmitting"
            @click="!isSubmitting && $emit('confirm')"
          >
            {{ isSubmitting ? 'Menghapus...' : 'Ya, Hapus Faktur' }}
          </button>
        </div>
      </div>
    </div>
  </Teleport>
</template>

<style scoped>
.text-danger {
  color: var(--color-danger, #d64545);
}

.delete-error-message {
  margin: 0 0 0.75rem;
  padding: 0.65rem 0.85rem;
  border-radius: 8px;
  border: 1px solid #fecaca;
  background: #fef2f2;
  color: #991b1b;
  font-size: 0.85rem;
  font-weight: 500;
}

.delete-warning-text {
  font-size: 0.85rem;
  margin-top: 0.5rem;
  color: var(--color-text-secondary, #64748b);
}
</style>
