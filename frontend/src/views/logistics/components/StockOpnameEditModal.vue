<script setup>
import { computed, reactive, ref, useId, watch } from 'vue';
import BaseAlert from '@/components/ui/BaseAlert.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseField from '@/components/ui/BaseField.vue';
import BaseInput from '@/components/ui/BaseInput.vue';
import BaseModal from '@/components/ui/BaseModal.vue';
import {
  createStockOpnameEditForm,
  formatEditModalSubtitle,
  formatStockQuantity,
  formatUnitName,
  mapStockOpnameApiErrors,
  toStockOpnamePatchPayload,
  validateStockOpnameEditForm
} from './stockOpname.helpers';

const props = defineProps({
  isOpen: {
    type: Boolean,
    required: true
  },
  item: {
    type: Object,
    default: null
  },
  isSubmitting: {
    type: Boolean,
    default: false
  },
  apiErrors: {
    type: Object,
    default: () => ({})
  },
  submitError: {
    type: String,
    default: ''
  }
});

const emit = defineEmits(['close', 'submit']);

const formId = useId();
const form = reactive(createStockOpnameEditForm());
const clientErrors = ref({});
const serverFieldErrors = ref({});

const errors = computed(() => ({
  ...serverFieldErrors.value,
  ...clientErrors.value
}));

const modalSubtitle = computed(() => formatEditModalSubtitle(props.item));

function clearFieldError(field) {
  if (clientErrors.value[field]) {
    const next = { ...clientErrors.value };
    delete next[field];
    clientErrors.value = next;
  }
  if (serverFieldErrors.value[field]) {
    const next = { ...serverFieldErrors.value };
    delete next[field];
    serverFieldErrors.value = next;
  }
}

watch(
  () => props.isOpen,
  (open) => {
    if (open && props.item) {
      Object.assign(form, createStockOpnameEditForm(props.item));
      clientErrors.value = {};
      serverFieldErrors.value = mapStockOpnameApiErrors(props.apiErrors);
    }
  },
  { immediate: true }
);

watch(
  () => props.apiErrors,
  (val) => {
    serverFieldErrors.value = mapStockOpnameApiErrors(val);
  },
  { immediate: true, deep: true }
);

for (const field of ['expiration_date', 'selling_price', 'stock']) {
  watch(
    () => form[field],
    () => clearFieldError(field)
  );
}

function handleClose() {
  if (props.isSubmitting) return;
  emit('close');
}

function handleSubmit() {
  if (props.isSubmitting) return;
  clientErrors.value = validateStockOpnameEditForm(form);
  if (Object.keys(clientErrors.value).length > 0) return;

  emit('submit', toStockOpnamePatchPayload(form), form.stockRowId);
}
</script>

<template>
  <BaseModal
    :open="isOpen"
    title="Edit Stok Opname"
    :description="modalSubtitle"
    size="md"
    :persistent="isSubmitting"
    @close="handleClose"
  >
    <form :id="formId" autocomplete="off" class="flex flex-col gap-4" novalidate @submit.prevent="handleSubmit">
      <BaseAlert v-if="submitError || errors.warehouse_id" tone="danger">
        {{ errors.warehouse_id || submitError }}
      </BaseAlert>

      <BaseField
        id="edit-warehouse"
        v-slot="field"
        label="Gudang"
        hint="Gudang bersifat read-only. Untuk pemindahan antar gudang gunakan modul Mutasi."
      >
        <BaseInput
          v-bind="field"
          :model-value="form.warehouseName"
          disabled
          readonly
        />
      </BaseField>

      <BaseField
        id="edit-exp-date"
        v-slot="field"
        label="Tanggal Kadaluarsa"
        :error="errors.expiration_date"
      >
        <BaseInput
          v-bind="field"
          v-model="form.expiration_date"
          type="date"
          :disabled="isSubmitting"
        />
      </BaseField>

      <BaseField
        id="edit-selling-price"
        v-slot="field"
        label="Harga Jual"
        required
        :error="errors.selling_price"
      >
        <div class="flex items-center gap-2">
          <span class="shrink-0 text-sm font-medium text-fg-muted" aria-hidden="true">Rp</span>
          <BaseInput
            v-bind="field"
            v-model="form.selling_price"
            type="number"
            min="0"
            step="any"
            :disabled="isSubmitting"
          />
        </div>
      </BaseField>

      <BaseField
        id="edit-stock"
        v-slot="field"
        label="Stok Sediaan"
        required
        :error="errors.stock"
      >
        <BaseInput
          v-bind="field"
          v-model="form.stock"
          type="number"
          min="0"
          step="any"
          :disabled="isSubmitting"
        />
        <p v-if="item" class="stock-helper text-xs text-fg-muted">
          Stok sebelumnya:
          <strong class="font-semibold text-fg">
            {{ formatStockQuantity(item.stock ?? item.quantity ?? 0) }} {{ formatUnitName(item) }}
          </strong>
        </p>
      </BaseField>
    </form>

    <template #footer>
      <BaseButton variant="secondary" :disabled="isSubmitting" @click="handleClose">Batal</BaseButton>
      <BaseButton type="submit" :form="formId" :loading="isSubmitting">
        {{ isSubmitting ? 'Menyimpan...' : 'Simpan Perubahan' }}
      </BaseButton>
    </template>
  </BaseModal>
</template>
