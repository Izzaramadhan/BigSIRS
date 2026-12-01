<script setup>
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseConfirmDialog from '@/components/ui/BaseConfirmDialog.vue';
import BaseField from '@/components/ui/BaseField.vue';
import BaseInput from '@/components/ui/BaseInput.vue';
import BaseModal from '@/components/ui/BaseModal.vue';
import GoodsIssueCancelDialog from './GoodsIssueCancelDialog.vue';
import { formatRupiah } from './goodsIssue.helpers';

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
    type: [Number, String],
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
  deleteMessage: {
    type: String,
    default: ''
  },
  isCancelOpen: {
    type: Boolean,
    default: false
  },
  issue: {
    type: Object,
    default: null
  },
  cancelError: {
    type: String,
    default: ''
  },
  submitting: {
    type: Boolean,
    default: false
  }
});

const emit = defineEmits([
  'update:editQuantity',
  'close-edit',
  'save-edit',
  'close-delete',
  'confirm-delete',
  'close-cancel',
  'confirm-cancel'
]);
</script>

<template>
  <div>
    <!-- Modal Edit Quantity Item -->
    <BaseModal
      :open="Boolean(isEditOpen && itemToEdit)"
      title="Edit Jumlah Sediaan"
      size="sm"
      :persistent="submitting"
      @close="emit('close-edit')"
    >
      <div v-if="itemToEdit" class="flex flex-col gap-4">
        <dl class="grid grid-cols-1 gap-2 rounded-lg border border-line bg-canvas p-3.5 text-sm sm:grid-cols-[110px_1fr]">
          <dt class="text-fg-muted">Nama Sediaan</dt>
          <dd class="font-semibold break-words text-fg">
            {{ itemToEdit.medicineName || itemToEdit.medicine_name || itemToEdit.name }}
          </dd>
          <dt class="text-fg-muted">Harga Jual</dt>
          <dd class="font-semibold text-fg tabular-nums">
            {{ formatRupiah(itemToEdit.unitPrice || itemToEdit.price || itemToEdit.unit_price) }}
          </dd>
        </dl>

        <BaseField
          id="edit-item-quantity"
          v-slot="field"
          label="Jumlah"
          required
          :disabled="submitting"
          :error="editError"
        >
          <BaseInput
            v-bind="field"
            :model-value="editQuantity"
            type="number"
            min="1"
            step="any"
            :disabled="submitting"
            @update:model-value="emit('update:editQuantity', $event === '' ? '' : Number($event))"
          />
        </BaseField>

        <div class="rounded-lg border border-line bg-canvas px-3.5 py-2.5 text-sm">
          <span class="text-fg-muted">Sub Total Baru: </span>
          <strong class="text-fg tabular-nums">
            {{
              formatRupiah(
                (Number(editQuantity) || 0) *
                  (itemToEdit.unitPrice || itemToEdit.price || itemToEdit.unit_price || 0)
              )
            }}
          </strong>
        </div>
      </div>

      <template #footer>
        <BaseButton variant="secondary" :disabled="submitting" @click="emit('close-edit')">
          Batal
        </BaseButton>
        <BaseButton :loading="submitting" :disabled="submitting" @click="emit('save-edit')">
          {{ submitting ? 'Menyimpan...' : 'Simpan Perubahan' }}
        </BaseButton>
      </template>
    </BaseModal>

    <!-- Dialog Konfirmasi Hapus Item -->
    <BaseConfirmDialog
      :open="Boolean(isDeleteOpen && itemToDelete)"
      title="Hapus Detail Sediaan"
      :message="deleteMessage"
      confirm-text="Ya, Hapus"
      tone="danger"
      :loading="submitting"
      @close="emit('close-delete')"
      @confirm="emit('confirm-delete')"
    />

    <!-- Dialog Konfirmasi Pembatalan Dokumen -->
    <GoodsIssueCancelDialog
      :is-open="isCancelOpen"
      :issue="issue"
      :is-submitting="submitting"
      :error="cancelError"
      @close="emit('close-cancel')"
      @confirm="emit('confirm-cancel', $event)"
    />
  </div>
</template>
