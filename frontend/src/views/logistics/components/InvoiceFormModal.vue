<script setup>
import { computed, nextTick, onBeforeUnmount, reactive, ref, useId, watch } from 'vue';
import {
  FileText,
  Info,
  Package,
  PackagePlus,
  Save,
  Search,
  Trash2,
  X
} from 'lucide-vue-next';
import BaseAlert from '@/components/ui/BaseAlert.vue';
import BaseBadge from '@/components/ui/BaseBadge.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseConfirmDialog from '@/components/ui/BaseConfirmDialog.vue';
import BaseField from '@/components/ui/BaseField.vue';
import BaseInput from '@/components/ui/BaseInput.vue';
import BaseModal from '@/components/ui/BaseModal.vue';
import { fieldControlClass } from '@/components/ui/fieldControlClass';
import {
  STANDARD_MARGINS,
  buildInvoicePayload,
  calculateInvoiceItemSubtotal,
  calculateInvoiceTotals,
  formatNumberID,
  getInvoiceItemError,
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
const isConfirmCloseOpen = ref(false);
let noticeTimer = null;

// Search state for Medicines & Suppliers
const medicineSearchQuery = ref('');
const showMedicineDropdown = ref(false);
const supplierSearchQuery = ref('');
const showSupplierDropdown = ref(false);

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

const selectedSupplier = computed(() => {
  if (!formData.supplierId) return null;
  return props.suppliers.find((s) => Number(s.id) === Number(formData.supplierId)) || null;
});

const filteredSuppliers = computed(() => {
  const q = (supplierSearchQuery.value || '').toLowerCase().trim();
  if (!q) return props.suppliers.slice(0, 50);
  return props.suppliers
    .filter(
      (s) =>
        (s.name && s.name.toLowerCase().includes(q)) ||
        (s.city && s.city.toLowerCase().includes(q)) ||
        (s.phone && s.phone.toLowerCase().includes(q))
    )
    .slice(0, 30);
});

const filteredMedicines = computed(() => {
  const q = (medicineSearchQuery.value || '').toLowerCase().trim();
  if (!q) return [];
  return props.medicines
    .filter(
      (m) =>
        (m.name && m.name.toLowerCase().includes(q)) ||
        (m.code && m.code.toLowerCase().includes(q)) ||
        (m.generic_name && m.generic_name.toLowerCase().includes(q)) ||
        (m.kfa_code && m.kfa_code.toLowerCase().includes(q))
    )
    .slice(0, 20);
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

const onItemValueChange = (item) => {
  item.subtotal = calculateInvoiceItemSubtotal(item);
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

  medicineSearchQuery.value = '';
  showMedicineDropdown.value = false;

  if (noticeTimer) clearTimeout(noticeTimer);
  noticeTimer = setTimeout(() => {
    itemNotice.value = '';
  }, 4000);
};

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
  showSupplierDropdown.value = false;
  clearFieldError('supplierId', 'supplier_id');
};

const clearSupplier = () => {
  formData.supplierId = '';
  supplierSearchQuery.value = '';
  showSupplierDropdown.value = false;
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
    medicineSearchQuery.value = '';
    showMedicineDropdown.value = false;
    showSupplierDropdown.value = false;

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

const getItemError = (index, field) => getInvoiceItemError(errors.value, index, field);

const formatItemSubtotal = (item) => formatNumberID(calculateInvoiceItemSubtotal(item));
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

      <!-- CARD 1: FORM FAKTUR -->
      <section class="rounded-xl border border-line bg-surface">
        <header class="flex items-center gap-2.5 border-b border-line bg-canvas px-4 py-3">
          <FileText class="size-4 text-primary-strong" aria-hidden="true" />
          <div>
            <h3 class="text-sm font-semibold text-fg">FORM FAKTUR</h3>
            <p class="text-xs text-fg-muted">
              Informasi utama nomor faktur, tanggal, status pembayaran, dan supplier
            </p>
          </div>
        </header>

        <div class="grid grid-cols-1 gap-4 p-4 lg:grid-cols-2">
          <!-- Left Column -->
          <div class="flex flex-col gap-4">
            <BaseField
              id="form-invoice-date"
              v-slot="field"
              label="Tanggal Faktur"
              required
              :disabled="isSubmitting"
              :error="errors.invoiceDate || errors.invoice_date"
            >
              <BaseInput
                v-bind="field"
                v-model="formData.invoiceDate"
                type="date"
                :disabled="isSubmitting"
                @input="clearFieldError('invoiceDate', 'invoice_date')"
              />
            </BaseField>

            <BaseField
              id="form-invoice-number"
              v-slot="field"
              label="Nomor"
              required
              :disabled="isSubmitting"
              :error="errors.invoiceNumber || errors.invoice_number"
            >
              <BaseInput
                v-bind="field"
                v-model="formData.invoiceNumber"
                type="text"
                placeholder="Nomor faktur dari supplier..."
                :disabled="isSubmitting"
                @input="clearFieldError('invoiceNumber', 'invoice_number')"
              />
            </BaseField>

            <fieldset class="flex flex-col gap-1.5 border-0 p-0">
              <legend class="text-sm font-medium text-fg">
                Status Lunas <span class="text-danger" aria-hidden="true">*</span>
              </legend>
              <div class="flex flex-wrap items-center gap-4 pt-1">
                <label class="inline-flex cursor-pointer items-center gap-2 text-sm text-fg">
                  <input
                    v-model="formData.status"
                    type="radio"
                    name="payment_status"
                    value="Belum Lunas"
                    class="size-4 accent-primary"
                    :disabled="isSubmitting"
                  />
                  <span>Belum Lunas</span>
                </label>
                <label class="inline-flex cursor-pointer items-center gap-2 text-sm text-fg">
                  <input
                    v-model="formData.status"
                    type="radio"
                    name="payment_status"
                    value="Lunas"
                    class="size-4 accent-primary"
                    :disabled="isSubmitting"
                  />
                  <span>Lunas</span>
                </label>
              </div>
            </fieldset>

            <BaseField
              v-if="formData.status === 'Belum Lunas'"
              id="form-due-date"
              v-slot="field"
              label="Jatuh Tempo"
              required
              :disabled="isSubmitting"
              :error="errors.dueDate || errors.due_date"
            >
              <BaseInput
                v-bind="field"
                v-model="formData.dueDate"
                type="date"
                :disabled="isSubmitting"
                @input="clearFieldError('dueDate', 'due_date')"
              />
            </BaseField>
          </div>

          <!-- Right Column -->
          <div class="flex flex-col gap-4">
            <BaseField
              id="supplier-search-input"
              v-slot="field"
              label="Supplier"
              required
              :disabled="isSubmitting"
              :error="errors.supplierId || errors.supplier_id"
            >
              <div class="relative">
                <div class="flex items-center gap-2">
                  <BaseInput
                    v-bind="field"
                    v-model="supplierSearchQuery"
                    type="text"
                    placeholder="Cari atau pilih Supplier..."
                    :disabled="isSubmitting"
                    @focus="showSupplierDropdown = true"
                  />
                  <BaseButton
                    v-if="formData.supplierId || supplierSearchQuery"
                    variant="ghost"
                    size="icon"
                    title="Hapus Pilihan Supplier"
                    aria-label="Hapus Pilihan Supplier"
                    :disabled="isSubmitting"
                    @click="clearSupplier"
                  >
                    <template #icon><X class="size-4" aria-hidden="true" /></template>
                  </BaseButton>
                </div>

                <div
                  v-if="showSupplierDropdown"
                  role="listbox"
                  aria-label="Pilihan Supplier"
                  class="absolute right-0 left-0 z-30 mt-1 max-h-56 overflow-y-auto rounded-lg border border-line bg-surface p-1 shadow-lg"
                  @mousedown.prevent
                >
                  <button
                    v-for="sup in filteredSuppliers"
                    :key="sup.id"
                    type="button"
                    role="option"
                    :aria-selected="Number(sup.id) === Number(formData.supplierId)"
                    class="flex w-full cursor-pointer flex-col items-start rounded-md border-0 px-3 py-2 text-left text-sm transition-colors hover:bg-canvas"
                    :class="
                      Number(sup.id) === Number(formData.supplierId)
                        ? 'bg-primary-subtle text-primary-strong'
                        : 'bg-transparent text-fg'
                    "
                    @click="selectSupplier(sup)"
                  >
                    <span class="font-medium">{{ sup.name }}</span>
                    <span class="text-xs text-fg-muted">{{ sup.city || 'Alamat tidak tersedia' }}</span>
                  </button>
                  <p v-if="filteredSuppliers.length === 0" class="px-3 py-2 text-xs text-fg-muted">
                    Supplier tidak ditemukan
                  </p>
                </div>
              </div>
            </BaseField>

            <div class="flex flex-col gap-1.5">
              <label class="text-sm font-medium text-fg" for="form-supplier-phone">Telp</label>
              <input
                id="form-supplier-phone"
                type="text"
                readonly
                :value="selectedSupplier?.phone || '-'"
                placeholder="Telp"
                :class="[fieldControlClass(), 'bg-canvas text-fg-muted']"
              />
            </div>

            <div class="flex flex-col gap-1.5">
              <label class="text-sm font-medium text-fg" for="form-supplier-address">Alamat</label>
              <textarea
                id="form-supplier-address"
                rows="3"
                readonly
                :value="selectedSupplier?.city || selectedSupplier?.address || '-'"
                placeholder="Alamat Supplier"
                :class="[fieldControlClass(), 'bg-canvas text-fg-muted']"
              ></textarea>
            </div>
          </div>
        </div>
      </section>

      <!-- CARD 2: FORM DETAIL DATA FAKTUR (OBAT) -->
      <section class="rounded-xl border border-line bg-surface">
        <header class="flex items-center gap-2.5 border-b border-line bg-canvas px-4 py-3">
          <PackagePlus class="size-4 text-primary-strong" aria-hidden="true" />
          <div>
            <h3 class="text-sm font-semibold text-fg">FORM DETAIL DATA FAKTUR (OBAT)</h3>
            <p class="text-xs text-fg-muted">
              Cari obat dan lengkapi kuantitas, no batch, expired date, harga, diskon, dan margin
            </p>
          </div>
        </header>

        <div class="flex flex-col gap-4 p-4">
          <!-- Medicine Search -->
          <div class="relative">
            <div class="relative">
              <Search
                class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-fg-muted"
                aria-hidden="true"
              />
              <input
                v-model="medicineSearchQuery"
                type="text"
                aria-label="Cari Nama atau Kode Obat"
                placeholder="Masukkan Nama atau Kode Obat..."
                :disabled="isSubmitting"
                :class="fieldControlClass({ withIcon: true })"
                @focus="showMedicineDropdown = true"
              />
            </div>

            <div
              v-if="showMedicineDropdown && medicineSearchQuery.trim()"
              role="listbox"
              aria-label="Pilihan Obat"
              class="absolute right-0 left-0 z-30 mt-1 max-h-60 overflow-y-auto rounded-lg border border-line bg-surface p-1 shadow-lg"
              @mousedown.prevent
            >
              <button
                v-for="med in filteredMedicines"
                :key="med.id"
                type="button"
                role="option"
                class="flex w-full cursor-pointer flex-col gap-0.5 rounded-md border-0 bg-transparent px-3 py-2 text-left text-sm transition-colors hover:bg-canvas"
                @click="selectMedicineFromSearch(med)"
              >
                <div class="flex flex-wrap items-center justify-between gap-2">
                  <span class="font-medium text-fg">{{ med.name }}</span>
                  <BaseBadge v-if="med.code" tone="primary" size="sm">{{ med.code }}</BaseBadge>
                </div>
                <div class="flex flex-wrap items-center gap-3 text-xs text-fg-muted">
                  <span v-if="med.generic_name">({{ med.generic_name }})</span>
                  <span>Satuan: <strong class="text-fg">{{ med.unit || 'Box' }}</strong></span>
                  <span class="font-semibold text-primary-strong tabular-nums">{{ formatRupiah(med.price) }}</span>
                </div>
              </button>
              <p v-if="filteredMedicines.length === 0" class="px-3 py-2 text-xs text-fg-muted">
                Obat tidak ditemukan. Periksa kata kunci pencarian.
              </p>
            </div>
          </div>

          <BaseAlert v-if="itemNotice" tone="info">
            {{ itemNotice }}
          </BaseAlert>

          <p v-if="errors.items" role="alert" class="text-xs font-medium text-danger-strong">
            {{ errors.items }}
          </p>

          <!-- Items List -->
          <div v-if="formData.items.length > 0" class="flex flex-col gap-3">
            <div
              v-for="(item, idx) in formData.items"
              :key="item.id"
              class="rounded-xl border border-line bg-canvas p-4"
            >
              <div class="grid grid-cols-1 gap-4 lg:grid-cols-[minmax(0,1fr)_minmax(0,2.4fr)_auto]">
                <!-- Medicine Name & Badges -->
                <div class="flex flex-col gap-1.5">
                  <h4 class="text-sm font-semibold text-fg">
                    {{ item.medicineName || 'Pilih Obat' }}
                  </h4>
                  <div class="flex flex-wrap items-center gap-1.5">
                    <BaseBadge tone="neutral" size="sm">{{ item.unit || 'Box' }}</BaseBadge>
                    <BaseBadge v-if="item.medicineCode" tone="primary" size="sm">
                      {{ item.medicineCode }}
                    </BaseBadge>
                  </div>
                  <p v-if="getItemError(idx, 'medicineId')" role="alert" class="text-xs text-danger-strong">
                    {{ getItemError(idx, 'medicineId') }}
                  </p>
                </div>

                <!-- Item Details Subgrid -->
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                  <!-- No Batch -->
                  <div class="flex flex-col gap-1">
                    <label :for="`invoice-item-${idx}-batch`" class="text-xs font-medium text-fg-muted">No Batch</label>
                    <input
                      :id="`invoice-item-${idx}-batch`"
                      v-model="item.batchNumber"
                      type="text"
                      aria-label="Nomor Batch"
                      placeholder="No Batch"
                      :disabled="isSubmitting"
                      :aria-invalid="Boolean(getItemError(idx, 'batchNumber')) || undefined"
                      :aria-describedby="getItemError(idx, 'batchNumber') ? `invoice-item-${idx}-batch-error` : undefined"
                      :class="fieldControlClass({ invalid: Boolean(getItemError(idx, 'batchNumber')) })"
                    />
                    <span
                      v-if="getItemError(idx, 'batchNumber')"
                      :id="`invoice-item-${idx}-batch-error`"
                      class="text-xs text-danger-strong"
                    >
                      {{ getItemError(idx, 'batchNumber') }}
                    </span>
                  </div>

                  <!-- Harga Beli/@ -->
                  <div class="flex flex-col gap-1">
                    <label :for="`invoice-item-${idx}-price`" class="text-xs font-medium text-fg-muted">Harga Beli/@</label>
                    <div
                      class="flex items-center overflow-hidden rounded-lg border bg-surface"
                      :class="getItemError(idx, 'price') ? 'border-danger' : 'border-line-strong'"
                    >
                      <span class="border-r border-line bg-canvas px-2.5 py-2 text-xs font-semibold text-fg-muted">
                        Rp.
                      </span>
                      <input
                        :id="`invoice-item-${idx}-price`"
                        v-model.number="item.price"
                        type="number"
                        min="0"
                        step="any"
                        aria-label="Harga Beli Satuan"
                        placeholder="0"
                        :disabled="isSubmitting"
                        :aria-invalid="Boolean(getItemError(idx, 'price')) || undefined"
                        :aria-describedby="getItemError(idx, 'price') ? `invoice-item-${idx}-price-error` : undefined"
                        class="min-w-0 flex-1 border-0 bg-transparent px-3 py-2 font-sans text-sm text-fg tabular-nums focus:outline-none"
                        @input="onItemValueChange(item)"
                      />
                    </div>
                    <span
                      v-if="getItemError(idx, 'price')"
                      :id="`invoice-item-${idx}-price-error`"
                      class="text-xs text-danger-strong"
                    >
                      {{ getItemError(idx, 'price') }}
                    </span>
                  </div>

                  <!-- Expired Date -->
                  <div class="flex flex-col gap-1">
                    <label :for="`invoice-item-${idx}-expired`" class="text-xs font-medium text-fg-muted">Expired Date</label>
                    <input
                      :id="`invoice-item-${idx}-expired`"
                      v-model="item.expiredDate"
                      type="date"
                      aria-label="Tanggal Kedaluwarsa"
                      :disabled="isSubmitting"
                      :aria-invalid="Boolean(getItemError(idx, 'expiredDate')) || undefined"
                      :aria-describedby="getItemError(idx, 'expiredDate') ? `invoice-item-${idx}-expired-error` : undefined"
                      :class="fieldControlClass({ invalid: Boolean(getItemError(idx, 'expiredDate')) })"
                    />
                    <span
                      v-if="getItemError(idx, 'expiredDate')"
                      :id="`invoice-item-${idx}-expired-error`"
                      class="text-xs text-danger-strong"
                    >
                      {{ getItemError(idx, 'expiredDate') }}
                    </span>
                  </div>

                  <!-- Diskon -->
                  <div class="flex flex-col gap-1">
                    <label :for="`invoice-item-${idx}-discount`" class="text-xs font-medium text-fg-muted">Diskon</label>
                    <div class="flex items-center gap-1.5">
                      <input
                        :id="`invoice-item-${idx}-discount`"
                        v-model.number="item.discount"
                        type="number"
                        min="0"
                        step="any"
                        aria-label="Diskon Item"
                        placeholder="0"
                        :disabled="isSubmitting"
                        :aria-invalid="Boolean(getItemError(idx, 'discount')) || undefined"
                        :aria-describedby="getItemError(idx, 'discount') ? `invoice-item-${idx}-discount-error` : undefined"
                        :class="fieldControlClass({ invalid: Boolean(getItemError(idx, 'discount')) })"
                        @input="onItemValueChange(item)"
                      />
                      <select
                        v-model="item.discountType"
                        aria-label="Tipe Diskon"
                        :disabled="isSubmitting"
                        :class="[fieldControlClass(), 'w-20 shrink-0']"
                        @change="onItemValueChange(item)"
                      >
                        <option value="percentage">%</option>
                        <option value="nominal">Rp</option>
                      </select>
                    </div>
                    <span
                      v-if="getItemError(idx, 'discount')"
                      :id="`invoice-item-${idx}-discount-error`"
                      class="text-xs text-danger-strong"
                    >
                      {{ getItemError(idx, 'discount') }}
                    </span>
                  </div>

                  <!-- QTY -->
                  <div class="flex flex-col gap-1">
                    <label :for="`invoice-item-${idx}-quantity`" class="text-xs font-medium text-fg-muted">QTY</label>
                    <input
                      :id="`invoice-item-${idx}-quantity`"
                      v-model.number="item.quantity"
                      type="number"
                      min="1"
                      step="any"
                      aria-label="Jumlah Kuantitas"
                      placeholder="0"
                      required
                      :disabled="isSubmitting"
                      :aria-invalid="Boolean(getItemError(idx, 'quantity')) || undefined"
                      :aria-describedby="getItemError(idx, 'quantity') ? `invoice-item-${idx}-quantity-error` : undefined"
                      :class="fieldControlClass({ invalid: Boolean(getItemError(idx, 'quantity')) })"
                      @input="onItemValueChange(item)"
                    />
                    <span
                      v-if="getItemError(idx, 'quantity')"
                      :id="`invoice-item-${idx}-quantity-error`"
                      class="text-xs text-danger-strong"
                    >
                      {{ getItemError(idx, 'quantity') }}
                    </span>
                  </div>

                  <!-- Sub Total -->
                  <div class="flex flex-col gap-1">
                    <label :for="`invoice-item-${idx}-subtotal`" class="text-xs font-semibold text-fg">Sub Total</label>
                    <div class="flex items-center overflow-hidden rounded-lg border border-line bg-surface">
                      <span class="border-r border-line bg-canvas px-2.5 py-2 text-xs font-semibold text-fg-muted">
                        Rp.
                      </span>
                      <input
                        :id="`invoice-item-${idx}-subtotal`"
                        type="text"
                        readonly
                        aria-label="Subtotal Item"
                        :value="formatItemSubtotal(item)"
                        class="min-w-0 flex-1 border-0 bg-transparent px-3 py-2 font-sans text-sm font-bold text-fg tabular-nums focus:outline-none"
                      />
                    </div>
                  </div>

                  <!-- Repack -->
                  <div class="flex flex-col gap-1">
                    <label :for="`invoice-item-${idx}-repack`" class="text-xs font-medium text-fg-muted">Repack</label>
                    <select
                      :id="`invoice-item-${idx}-repack`"
                      v-model="item.isRepack"
                      aria-label="Pilihan Repack"
                      :disabled="isSubmitting"
                      :class="fieldControlClass()"
                    >
                      <option :value="false">Tidak</option>
                      <option :value="true">Ya</option>
                    </select>
                  </div>

                  <!-- Margin -->
                  <div class="flex flex-col gap-1">
                    <label :for="`invoice-item-${idx}-margin`" class="text-xs font-medium text-fg-muted">Margin</label>
                    <select
                      :id="`invoice-item-${idx}-margin`"
                      v-model.number="item.margin"
                      aria-label="Margin Keuntungan"
                      :disabled="isSubmitting"
                      :aria-invalid="Boolean(getItemError(idx, 'margin')) || undefined"
                      :aria-describedby="getItemError(idx, 'margin') ? `invoice-item-${idx}-margin-error` : undefined"
                      :class="fieldControlClass({ invalid: Boolean(getItemError(idx, 'margin')) })"
                    >
                      <option v-for="m in STANDARD_MARGINS" :key="m.value" :value="m.value">
                        {{ m.label }}
                      </option>
                    </select>
                    <span
                      v-if="getItemError(idx, 'margin')"
                      :id="`invoice-item-${idx}-margin-error`"
                      class="text-xs text-danger-strong"
                    >
                      {{ getItemError(idx, 'margin') }}
                    </span>
                  </div>
                </div>

                <!-- Delete Action -->
                <div class="flex items-start justify-end lg:justify-center">
                  <BaseButton
                    variant="ghost-danger"
                    size="icon"
                    title="Hapus Obat Ini"
                    :aria-label="`Hapus ${item.medicineName || 'Obat'}`"
                    :disabled="isSubmitting"
                    @click="removeItemRow(idx)"
                  >
                    <template #icon><Trash2 class="size-4" aria-hidden="true" /></template>
                  </BaseButton>
                </div>
              </div>
            </div>
          </div>

          <div
            v-else
            class="flex flex-col items-center justify-center gap-2 rounded-xl border border-dashed border-line-strong bg-canvas px-4 py-8 text-center"
          >
            <Package class="size-8 text-fg-muted" aria-hidden="true" />
            <p class="text-sm font-medium text-fg">Belum ada obat yang ditambahkan ke detail faktur.</p>
            <p class="text-xs text-fg-muted">Gunakan kolom pencarian di atas untuk menambahkan obat.</p>
          </div>

          <!-- Summary & Info -->
          <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
            <BaseAlert tone="info">
              <div class="flex items-start gap-2">
                <Info class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                <div class="flex flex-col gap-1 text-xs">
                  <strong class="text-sm">Petunjuk Pengisian Faktur</strong>
                  <ul class="list-disc space-y-0.5 pl-4">
                    <li>Pastikan seluruh data sesuai lembar faktur fisik dari Supplier.</li>
                    <li>Periksa nomor batch, tanggal kedaluwarsa, jumlah, harga beli, diskon, dan pajak.</li>
                    <li>Diskon dihitung otomatis sesuai persentase (%) atau nominal rupiah (Rp).</li>
                  </ul>
                </div>
              </div>
            </BaseAlert>

            <div class="flex flex-col gap-3 rounded-xl border border-line bg-canvas p-4">
              <div class="flex flex-wrap items-center gap-4 border-b border-line pb-3">
                <label class="inline-flex cursor-pointer items-center gap-2 text-sm font-medium text-fg">
                  <input
                    v-model="formData.taxType"
                    type="radio"
                    name="tax_type"
                    value="non_tax"
                    class="size-4 accent-primary"
                    :disabled="isSubmitting"
                  />
                  <span>NON PPN</span>
                </label>
                <label class="inline-flex cursor-pointer items-center gap-2 text-sm font-medium text-fg">
                  <input
                    v-model="formData.taxType"
                    type="radio"
                    name="tax_type"
                    value="ppn_11"
                    class="size-4 accent-primary"
                    :disabled="isSubmitting"
                  />
                  <span>PPN (11%)</span>
                </label>
              </div>

              <div class="flex flex-col gap-2 text-sm">
                <div class="flex items-center justify-between">
                  <span class="text-fg-muted">SUB TOTAL :</span>
                  <span aria-label="Subtotal Keseluruhan" class="font-medium text-fg tabular-nums">
                    Rp. {{ summaryTotals.subtotalGross.toLocaleString('id-ID') }}
                  </span>
                </div>
                <div class="flex items-center justify-between">
                  <span class="text-fg-muted">DISKON :</span>
                  <span aria-label="Total Diskon" class="font-medium text-fg tabular-nums">
                    Rp. {{ summaryTotals.totalDiscount.toLocaleString('id-ID') }}
                  </span>
                </div>
                <div class="flex items-center justify-between">
                  <span class="text-fg-muted">PPN 11% :</span>
                  <span aria-label="Nilai PPN" class="font-medium text-fg tabular-nums">
                    Rp. {{ summaryTotals.ppnAmount.toLocaleString('id-ID') }}
                  </span>
                </div>
                <div class="flex items-center justify-between border-t border-line pt-2 font-bold">
                  <span class="text-fg">TOTAL :</span>
                  <span aria-label="Total Faktur" class="text-base text-primary-strong tabular-nums">
                    Rp. {{ summaryTotals.totalAmount.toLocaleString('id-ID') }}
                  </span>
                </div>
                <div class="flex items-center justify-between text-xs font-semibold">
                  <span class="text-fg-muted">SISA TAGIHAN :</span>
                  <span
                    aria-label="Sisa Tagihan"
                    class="tabular-nums"
                    :class="summaryTotals.remainingBill === 0 ? 'text-success-strong' : 'text-danger-strong'"
                  >
                    Rp. {{ summaryTotals.remainingBill.toLocaleString('id-ID') }}
                  </span>
                </div>
              </div>
            </div>
          </div>
        </div>
      </section>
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
