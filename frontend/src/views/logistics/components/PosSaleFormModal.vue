<script setup>
import { computed, reactive, ref, useId, watch } from 'vue';
import { ChevronDown, Save } from 'lucide-vue-next';
import BaseAlert from '@/components/ui/BaseAlert.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseField from '@/components/ui/BaseField.vue';
import BaseInput from '@/components/ui/BaseInput.vue';
import BaseModal from '@/components/ui/BaseModal.vue';
import {
  buildPosSaleHeaderPayload,
  extractDateOnly,
  getTodayDateISO,
  mapPosSaleFormApiErrors,
  normalizeCustomerOptions,
  validatePosSaleHeaderForm
} from './posSale.helpers';

const props = defineProps({
  isOpen: {
    type: Boolean,
    required: true
  },
  saleToEdit: {
    type: Object,
    default: null
  },
  customers: {
    type: Array,
    default: () => []
  },
  customersLoading: {
    type: Boolean,
    default: false
  },
  customersError: {
    type: String,
    default: ''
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

const emit = defineEmits(['close', 'submit', 'retry-customers']);

const formId = useId();
const errors = ref({});

const formData = reactive({
  date: getTodayDateISO(),
  customerId: '',
  customerName: ''
});

const normalizedCustomers = computed(() => normalizeCustomerOptions(props.customers));

const customerSearch = ref('');
const isCustomerDropdownOpen = ref(false);

const filteredCustomers = computed(() => {
  const q = customerSearch.value.trim().toLowerCase();
  if (!q) return normalizedCustomers.value;
  return normalizedCustomers.value.filter(
    (c) => c.name.toLowerCase().includes(q) || (c.code && c.code.toLowerCase().includes(q))
  );
});

const selectCustomer = (c) => {
  formData.customerId = c.id;
  formData.customerName = c.name;
  customerSearch.value = c.name;
  isCustomerDropdownOpen.value = false;
  if (errors.value.customerName) {
    errors.value.customerName = '';
  }
};

const handleCustomerInput = (e) => {
  const val = typeof e === 'string' ? e : e?.target?.value ?? '';
  customerSearch.value = val;
  formData.customerName = val;
  if (errors.value.customerName) {
    errors.value.customerName = '';
  }
  const match = normalizedCustomers.value.find(
    (c) => c.name.toLowerCase() === val.trim().toLowerCase()
  );
  formData.customerId = match ? match.id : '';
  isCustomerDropdownOpen.value = true;
};

const initForm = () => {
  errors.value = {};
  if (props.saleToEdit) {
    const rawDate = extractDateOnly(
      props.saleToEdit.date || props.saleToEdit.transaction_date || props.saleToEdit.transactionDate || ''
    );
    formData.date = rawDate || getTodayDateISO();
    formData.customerId = props.saleToEdit.customerId || props.saleToEdit.customer_id || '';
    formData.customerName =
      props.saleToEdit.pembeli || props.saleToEdit.customerName || props.saleToEdit.customer_name || '';
    customerSearch.value = formData.customerName;

    if (!formData.customerId && formData.customerName) {
      const match = normalizedCustomers.value.find((c) => c.name === formData.customerName);
      if (match) formData.customerId = match.id;
    }
  } else {
    formData.date = getTodayDateISO();
    formData.customerId = '';
    formData.customerName = '';
    customerSearch.value = '';
  }
};

watch(
  () => props.isOpen,
  (open) => {
    if (open) initForm();
  },
  { immediate: true }
);

watch(
  () => props.customers,
  () => {
    if (props.isOpen && !formData.customerId && formData.customerName) {
      const match = normalizedCustomers.value.find(
        (c) => c.name.toLowerCase() === formData.customerName.trim().toLowerCase()
      );
      if (match) {
        formData.customerId = match.id;
      }
    }
  }
);

watch(
  () => props.apiErrors,
  (newErrors) => {
    const mapped = mapPosSaleFormApiErrors(newErrors);
    if (Object.keys(mapped).length > 0) {
      errors.value = { ...errors.value, ...mapped };
    }
  },
  { deep: true }
);

const validate = () => {
  const nextErrors = validatePosSaleHeaderForm(formData);
  errors.value = nextErrors;
  return Object.keys(nextErrors).length === 0;
};

const handleSubmit = () => {
  if (props.isSubmitting) return;
  if (!validate()) return;
  emit('submit', buildPosSaleHeaderPayload(formData));
};

const handleClose = () => {
  if (props.isSubmitting) return;
  isCustomerDropdownOpen.value = false;
  emit('close');
};
</script>

<template>
  <BaseModal
    :open="isOpen"
    :title="saleToEdit ? 'Edit Penjualan Bebas' : 'Tambah Penjualan Bebas'"
    :description="
      saleToEdit
        ? 'Perbarui tanggal atau informasi pembeli transaksi.'
        : 'Buat transaksi penjualan bebas baru sebelum menambahkan item sediaan.'
    "
    size="md"
    :persistent="isSubmitting"
    @close="handleClose"
  >
    <form
      :id="formId"
      autocomplete="off"
      class="flex flex-col gap-4"
      novalidate
      @submit.prevent="handleSubmit"
    >
      <BaseAlert v-if="submitError" tone="danger" role="alert">
        {{ submitError }}
      </BaseAlert>

      <BaseField
        id="input-pos-sale-date"
        v-slot="field"
        label="Tanggal"
        required
        :disabled="isSubmitting"
        :error="errors.date"
      >
        <BaseInput
          v-bind="field"
          v-model="formData.date"
          type="date"
          required
          :disabled="isSubmitting"
          @input="errors.date = ''"
        />
      </BaseField>

      <BaseField
        id="input-pos-sale-customer"
        v-slot="field"
        label="Pembeli"
        required
        :disabled="isSubmitting"
        :error="errors.customerName"
      >
        <div class="relative flex flex-col gap-2">
          <div class="flex items-center gap-1.5">
            <div class="min-w-0 flex-1">
              <BaseInput
                v-bind="field"
                :model-value="customerSearch"
                type="text"
                placeholder="Ketik atau pilih nama pembeli..."
                autocomplete="off"
                :disabled="isSubmitting"
                @update:model-value="handleCustomerInput"
                @focus="!isSubmitting && (isCustomerDropdownOpen = true)"
              />
            </div>
            <BaseButton
              variant="secondary"
              size="icon"
              aria-label="Toggle daftar pembeli"
              :disabled="isSubmitting"
              @click="!isSubmitting && (isCustomerDropdownOpen = !isCustomerDropdownOpen)"
            >
              <template #icon><ChevronDown class="size-4" aria-hidden="true" /></template>
            </BaseButton>
          </div>

          <div
            v-if="isCustomerDropdownOpen"
            role="listbox"
            aria-label="Daftar pilihan pembeli"
            class="absolute top-11 right-0 left-0 z-30 max-h-52 overflow-y-auto rounded-lg border border-line bg-surface p-1 shadow-lg"
            @mousedown.prevent
          >
            <p v-if="customersLoading" class="px-3 py-2 text-xs text-fg-muted">
              Memuat daftar pembeli...
            </p>
            <p v-else-if="customersError" class="px-3 py-2 text-xs text-danger-strong">
              Gagal memuat daftar pembeli. Ketik manual atau coba lagi.
            </p>
            <p v-else-if="filteredCustomers.length === 0" class="px-3 py-2 text-xs text-fg-muted">
              <template v-if="customerSearch.trim()">
                Gunakan "{{ customerSearch }}" sebagai pembeli umum
              </template>
              <template v-else>
                Daftar pembeli kosong. Ketik nama pembeli.
              </template>
            </p>
            <template v-else>
              <button
                v-for="c in filteredCustomers"
                :key="c.id"
                type="button"
                role="option"
                :aria-selected="c.id === formData.customerId"
                class="flex w-full cursor-pointer items-center justify-between gap-2 rounded-md border-0 px-3 py-2 text-left text-sm transition-colors hover:bg-canvas"
                :class="
                  c.id === formData.customerId
                    ? 'bg-primary-subtle text-primary-strong'
                    : 'bg-transparent text-fg'
                "
                @click="selectCustomer(c)"
              >
                <span class="font-medium">{{ c.name }}</span>
                <span v-if="c.code" class="text-xs text-fg-muted">({{ c.code }})</span>
              </button>
            </template>
          </div>

          <BaseAlert v-if="customersError" tone="warning" role="alert">
            <span>{{ customersError }}</span>
            <template #action>
              <BaseButton
                variant="secondary"
                size="sm"
                :disabled="customersLoading || isSubmitting"
                @click="emit('retry-customers')"
              >
                {{ customersLoading ? 'Memuat...' : 'Coba Lagi' }}
              </BaseButton>
            </template>
          </BaseAlert>
        </div>
      </BaseField>
    </form>

    <template #footer>
      <BaseButton variant="secondary" :disabled="isSubmitting" @click="handleClose">
        Batal
      </BaseButton>
      <BaseButton
        type="submit"
        :form="formId"
        variant="primary"
        :loading="isSubmitting"
        :disabled="isSubmitting"
      >
        <template #icon><Save class="size-4" aria-hidden="true" /></template>
        {{ isSubmitting ? 'Menyimpan...' : 'Simpan' }}
      </BaseButton>
    </template>
  </BaseModal>
</template>
