<script setup>
import BaseAlert from '@/components/ui/BaseAlert.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseField from '@/components/ui/BaseField.vue';
import BaseInput from '@/components/ui/BaseInput.vue';
import BaseModal from '@/components/ui/BaseModal.vue';
import { getPosSaleItemUnitPrice } from './posSale.helpers';

defineProps({
  isEditOpen: {
    type: Boolean,
    default: false
  },
  itemToEdit: {
    type: Object,
    default: null
  },
  editQuantity: {
    type: Number,
    default: 1
  },
  editError: {
    type: String,
    default: ''
  },
  isDeleteOpen: {
    type: Boolean,
    default: false
  },
  itemToDelete: {
    type: Object,
    default: null
  },
  deleteError: {
    type: String,
    default: ''
  },
  busy: {
    type: Boolean,
    default: false
  },
  submitting: {
    type: Boolean,
    default: false
  },
  formatRupiah: {
    type: Function,
    required: true
  }
});

const emit = defineEmits([
  'update:editQuantity',
  'clear-edit-error',
  'close-edit',
  'save-edit',
  'close-delete',
  'confirm-delete'
]);

const handleEditQtyInput = (value) => {
  emit('update:editQuantity', Number(value) || 0);
  emit('clear-edit-error');
};
</script>

<template>
  <!-- Modal Edit Quantity Item -->
  <BaseModal
    :open="Boolean(isEditOpen && itemToEdit)"
    title="Edit Jumlah Sediaan"
    size="sm"
    :persistent="busy"
    @close="emit('close-edit')"
  >
    <div v-if="itemToEdit" class="flex flex-col gap-3">
      <div class="flex flex-col gap-0.5 text-sm">
        <span class="text-xs font-medium text-fg-muted">Nama Sediaan</span>
        <span class="font-semibold text-fg">{{ itemToEdit.medicineName || itemToEdit.name }}</span>
      </div>

      <div class="flex flex-col gap-0.5 text-sm">
        <span class="text-xs font-medium text-fg-muted">Harga Jual</span>
        <span class="font-semibold text-fg tabular-nums">
          {{ formatRupiah(getPosSaleItemUnitPrice(itemToEdit)) }}
        </span>
      </div>

      <BaseField
        id="edit-item-quantity"
        v-slot="field"
        label="Jumlah"
        required
        :disabled="busy"
        :error="editError"
      >
        <BaseInput
          v-bind="field"
          :model-value="editQuantity"
          type="number"
          min="1"
          required
          :disabled="busy"
          @update:model-value="handleEditQtyInput"
        />
      </BaseField>

      <div class="rounded-lg border border-line bg-canvas px-3 py-2 text-sm">
        <span class="text-fg-muted">Sub Total Baru: </span>
        <strong class="text-fg tabular-nums">
          {{ formatRupiah(editQuantity * getPosSaleItemUnitPrice(itemToEdit)) }}
        </strong>
      </div>
    </div>

    <template #footer>
      <BaseButton variant="secondary" :disabled="busy" @click="emit('close-edit')">
        Batal
      </BaseButton>
      <BaseButton
        variant="primary"
        :loading="submitting"
        :disabled="busy"
        @click="emit('save-edit')"
      >
        {{ submitting ? 'Menyimpan...' : 'Simpan Perubahan' }}
      </BaseButton>
    </template>
  </BaseModal>

  <!-- Dialog Konfirmasi Hapus Item -->
  <BaseModal
    :open="Boolean(isDeleteOpen && itemToDelete)"
    title="Hapus Detail Sediaan"
    description="Stok sediaan akan dikembalikan ke gudang."
    size="sm"
    :persistent="busy"
    @close="emit('close-delete')"
  >
    <div v-if="itemToDelete" class="flex flex-col gap-3">
      <BaseAlert v-if="deleteError" tone="danger" role="alert">
        {{ deleteError }}
      </BaseAlert>
      <p class="text-sm text-fg">
        Apakah Anda yakin ingin menghapus <strong>{{ itemToDelete.medicineName || itemToDelete.name }}</strong>
        sejumlah <strong>{{ itemToDelete.quantity }} {{ itemToDelete.unit || 'Unit' }}</strong> dari transaksi ini?
      </p>
    </div>

    <template #footer>
      <BaseButton variant="secondary" :disabled="busy" @click="emit('close-delete')">
        Batal
      </BaseButton>
      <BaseButton
        variant="danger"
        :loading="submitting"
        :disabled="busy"
        @click="emit('confirm-delete')"
      >
        {{ submitting ? 'Menghapus...' : 'Ya, Hapus' }}
      </BaseButton>
    </template>
  </BaseModal>
</template>
