<script setup>
import { computed, nextTick, onBeforeUnmount, reactive, ref, useId, watch } from 'vue';
import { Save, X } from 'lucide-vue-next';
import BaseAlert from '@/components/ui/BaseAlert.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseConfirmDialog from '@/components/ui/BaseConfirmDialog.vue';
import BaseModal from '@/components/ui/BaseModal.vue';
import InvoiceFormHeaderCard from './InvoiceFormHeaderCard.vue';
import InvoiceFormItemsCard from './InvoiceFormItemsCard.vue';
import {
  buildInvoicePayload,
  calculateInvoiceItemSubtotal,
  calculateInvoiceTotals,
  getTodayDateISO,
  mapInvoiceApiErrors,
  validateInvoiceForm
} from './invoice.helpers';

const props = defineProps({
  isOpen: {
    type: Boolean,
    required: true
  },
  invoice: {
    type: Object,
    default: null
  },
  suppliers: {
    type: Array,
    default: () => []
  },
  medicines: {
    type: Array,
    default: () => []
  },
  isSubmitting: {
    type: Boolean,
    default: false
  },
  formatRupiah: {
    type: Function,
    required: true
  }
});

const emit = defineEmits(['close', 'submit']);

const formId = useId();
const errors = ref({});
const submitError = ref('');
const itemNotice = ref('');
const supplierSearchQuery = ref('');
const isConfirmCloseOpen = ref(false);
let noticeTimer = null;

const createDefaultItem = () => ({
  id: Date.now() + Math.random(),
  medicineId: '',
  medicineName: '',
  medicineCode: '',
  quantity: 1,
  unit: 'Box',
  batchNumber: '',
  expiredDate: '',
  isRepack: false,
  price: 0,
  discountType: 'percentage',
  discount: 0,
  margin: 0.28,
  subtotal: 0
});

const formData = reactive({
  invoiceNumber: '',
  invoiceDate: getTodayDateISO(),
  dueDate: '',
  supplierId: '',
  status: 'Belum Lunas',
  taxType: 'non_tax',
  taxRate: 0,
  notes: '',
  items: []
});

let initialFormSnapshot = '';

const takeSnapshot = () =>
  JSON.stringify({
    invoiceNumber: formData.invoiceNumber,
    invoiceDate: formData.invoiceDate,
    dueDate: formData.status === 'Lunas' ? null : formData.dueDate,
    supplierId: formData.supplierId,
    status: formData.status,
    taxType: formData.taxType,
    notes: formData.notes,
    items: formData.items.map((it) => ({
      medicineId: it.medicineId,
      quantity: it.quantity,
      batchNumber: it.batchNumber,
      expiredDate: it.expiredDate,
      isRepack: it.isRepack,
      price: it.price,
      discount: it.discount,
      margin: it.margin
    }))
  });

const isDirty = computed(() => {
  if (!initialFormSnapshot) return false;
  return takeSnapshot() !== initialFormSnapshot;
});

watch(
  () => formData.status,
  (newStatus, oldStatus) => {
    if (newStatus === 'Lunas') {
      formData.dueDate = '';
      if (errors.value.dueDate || errors.value.due_date) {
        const next = { ...errors.value };
        delete next.dueDate;
        delete next.due_date;
        errors.value = next;
      }
    } else if (newStatus === 'Belum Lunas' && oldStatus === 'Lunas') {
      formData.dueDate = '';
    }
  }
);

const clearFieldError = (...keys) => {
  const next = { ...errors.value };
  let changed = false;
  keys.forEach((key) => {
    if (next[key]) {
      delete next[key];
      changed = true;
    }
  });
  if (changed) {
    errors.value = next;
  }
};

const selectSupplier = (sup) => {
  formData.supplierId = sup.id;
  supplierSearchQuery.value = sup.name;
  clearFieldError('supplierId', 'supplier_id');
};

const clearSupplier = () => {
  formData.supplierId = '';
  supplierSearchQuery.value = '';
};

const selectMedicineFromSearch = (med) => {
  itemNotice.value = '';
  const existingIndex = formData.items.findIndex(
    (it) => Number(it.medicineId) === Number(med.id)
  );

  if (existingIndex !== -1) {
    formData.items[existingIndex].quantity = (Number(formData.items[existingIndex].quantity) || 1) + 1;
    formData.items[existingIndex].subtotal = calculateInvoiceItemSubtotal(
      formData.items[existingIndex]
    );
    itemNotice.value = `"${med.name}" sudah ada di daftar. Kuantitas ditambahkan menjadi ${formData.items[existingIndex].quantity}.`;
  } else {
    const newItem = {
      id: Date.now() + Math.random(),
      medicineId: med.id,
      medicineName: med.name,
      medicineCode: med.code || '',
      quantity: 1,
      unit: med.unit || 'Box',
      batchNumber: '',
      expiredDate: '',
      isRepack: false,
      price: Number(med.price) || 0,
      discountType: 'percentage',
      discount: 0,
      margin: 0.28,
      subtotal: Number(med.price) || 0
    };
    newItem.subtotal = calculateInvoiceItemSubtotal(newItem);
    formData.items.push(newItem);
    itemNotice.value = `"${med.name}" berhasil ditambahkan ke daftar.`;
  }

  if (noticeTimer) clearTimeout(noticeTimer);
  noticeTimer = setTimeout(() => {
    itemNotice.value = '';
  }, 4000);
};

const updateItemField = ({ index, field, value }) => {
  const item = formData.items[index];
  if (!item) return;
  item[field] = value;
  item.subtotal = calculateInvoiceItemSubtotal(item);
};

const removeItemRow = (index) => {
  formData.items.splice(index, 1);
};

const summaryTotals = computed(() =>
  calculateInvoiceTotals(formData.items, formData.taxType, formData.status)
);

watch(
  () => props.isOpen,
  (open) => {
    if (!open) return;

    errors.value = {};
    submitError.value = '';
    itemNotice.value = '';

    if (props.invoice) {
      formData.invoiceNumber = props.invoice.invoiceNumber || props.invoice.invoice_number || '';
      formData.invoiceDate =
        props.invoice.invoiceDate || props.invoice.invoice_date || getTodayDateISO();
      formData.status = props.invoice.status || 'Belum Lunas';
      formData.dueDate =
        formData.status === 'Lunas'
          ? ''
          : props.invoice.dueDate || props.invoice.due_date || '';
      formData.supplierId = props.invoice.supplierId || props.invoice.supplier_id || '';
      formData.taxType = props.invoice.taxType || props.invoice.tax_type || 'non_tax';
      formData.taxRate = Number(props.invoice.taxRate ?? props.invoice.tax_rate ?? 0);
      formData.notes = props.invoice.notes || '';

      const sup = props.suppliers.find((s) => Number(s.id) === Number(formData.supplierId));
      supplierSearchQuery.value = sup ? sup.name : props.invoice.supplierName || '';

      formData.items = (props.invoice.items || []).map((it) => {
        const itemObj = {
          id: it.id || Date.now() + Math.random(),
          medicineId: it.medicineId || it.medicine_id,
          medicineName: it.medicineName || it.medicine_name || '',
          medicineCode: it.medicineCode || it.medicine_code || '',
          quantity: Number(it.quantity) || 1,
          unit: it.unit || 'Box',
          batchNumber: it.batchNumber || it.batch_number || '',
          expiredDate: it.expiredDate || it.expired_date || '',
          isRepack: Boolean(it.isRepack || it.is_repack),
          price: Number(it.price || it.unitPrice || it.unit_price) || 0,
          discountType: it.discountType || it.discount_type || 'percentage',
          discount: Number(it.discount) || 0,
          margin: it.margin != null ? Number(it.margin) : 0.28,
          subtotal: Number(it.subtotal) || 0
        };
        itemObj.subtotal = calculateInvoiceItemSubtotal(itemObj);
        return itemObj;
      });

      if (formData.items.length === 0) {
        formData.items = [createDefaultItem()];
      }
    } else {
      formData.invoiceNumber = '';
      formData.invoiceDate = getTodayDateISO();
      formData.dueDate = '';
      formData.supplierId = '';
      formData.status = 'Belum Lunas';
      formData.taxType = 'non_tax';
      formData.taxRate = 0;
      formData.notes = '';
      supplierSearchQuery.value = '';
      formData.items = [];
    }

    nextTick(() => {
      initialFormSnapshot = takeSnapshot();
    });
  },
  { immediate: true }
);

onBeforeUnmount(() => {
  if (noticeTimer) clearTimeout(noticeTimer);
});

const handleRequestClose = () => {
  if (props.isSubmitting) return;
  if (isDirty.value) {
    isConfirmCloseOpen.value = true;
  } else {
    emit('close');
  }
};

const handleConfirmDiscard = () => {
  isConfirmCloseOpen.value = false;
  emit('close');
};

const handleSubmit = () => {
  if (props.isSubmitting) return;
  submitError.value = '';
  const validationErrors = validateInvoiceForm(formData);
  errors.value = validationErrors;
  if (Object.keys(validationErrors).length > 0) return;

  const payload = buildInvoicePayload(formData);

  emit('submit', {
    payload,
    onError: (res) => {
      const nextErrors = res?.fieldErrors || res?.errors || res?.error?.fieldErrors || {};
      errors.value = mapInvoiceApiErrors(nextErrors);
      if (Object.keys(nextErrors).length === 0 && res?.message) {
        submitError.value = res.message;
      }
    }
  });
};
</script>

<template>
  <BaseModal
    :open="isOpen"
    :title="invoice ? 'Edit Faktur' : 'Tambah Faktur'"
    :description="
      invoice
        ? 'Perbarui informasi faktur pembelian farmasi.'
        : 'Lengkapi formulir untuk menambahkan faktur pembelian baru.'
    "
    size="xl"
    :persistent="isSubmitting"
    @close="handleRequestClose"
  >
    <form
      :id="formId"
      autocomplete="off"
      class="flex flex-col gap-5"
      novalidate
      @submit.prevent="handleSubmit"
    >
      <BaseAlert v-if="submitError" tone="danger" role="alert">
        {{ submitError }}
      </BaseAlert>

      <InvoiceFormHeaderCard
        v-model:invoice-date="formData.invoiceDate"
        v-model:invoice-number="formData.invoiceNumber"
        v-model:status="formData.status"
        v-model:due-date="formData.dueDate"
        v-model:supplier-query="supplierSearchQuery"
        :supplier-id="formData.supplierId"
        :suppliers="suppliers"
        :errors="errors"
        :disabled="isSubmitting"
        @select-supplier="selectSupplier"
        @clear-supplier="clearSupplier"
        @clear-error="clearFieldError"
      />

      <InvoiceFormItemsCard
        v-model:tax-type="formData.taxType"
        :items="formData.items"
        :medicines="medicines"
        :summary-totals="summaryTotals"
        :errors="errors"
        :item-notice="itemNotice"
        :disabled="isSubmitting"
        :format-rupiah="formatRupiah"
        @select-medicine="selectMedicineFromSearch"
        @update-item-field="updateItemField"
        @remove-item="removeItemRow"
      />
    </form>

    <template #footer>
      <BaseButton variant="secondary" :disabled="isSubmitting" @click="handleRequestClose">
        <template #icon><X class="size-4" aria-hidden="true" /></template>
        Tutup
      </BaseButton>
      <BaseButton
        type="submit"
        :form="formId"
        variant="primary"
        :loading="isSubmitting"
        :disabled="isSubmitting"
      >
        <template #icon><Save class="size-4" aria-hidden="true" /></template>
        {{ isSubmitting ? 'Menyimpan...' : (invoice ? 'Simpan Perubahan' : 'Simpan Faktur') }}
      </BaseButton>
    </template>
  </BaseModal>

  <BaseConfirmDialog
    :open="isConfirmCloseOpen"
    title="Perubahan Belum Disimpan"
    message="Ada perubahan formulir faktur yang belum disimpan. Apakah Anda yakin ingin keluar dan membuang perubahan ini?"
    confirm-text="Tutup Tanpa Menyimpan"
    tone="danger"
    @close="isConfirmCloseOpen = false"
    @confirm="handleConfirmDiscard"
  />
</template>
