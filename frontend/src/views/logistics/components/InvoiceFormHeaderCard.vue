<script setup>
import { computed, ref } from 'vue';
import { FileText, X } from 'lucide-vue-next';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseField from '@/components/ui/BaseField.vue';
import BaseInput from '@/components/ui/BaseInput.vue';
import { fieldControlClass } from '@/components/ui/fieldControlClass';

const props = defineProps({
  invoiceDate: {
    type: String,
    default: ''
  },
  invoiceNumber: {
    type: String,
    default: ''
  },
  status: {
    type: String,
    default: 'Belum Lunas'
  },
  dueDate: {
    type: String,
    default: ''
  },
  supplierId: {
    type: [String, Number],
    default: ''
  },
  supplierQuery: {
    type: String,
    default: ''
  },
  suppliers: {
    type: Array,
    default: () => []
  },
  errors: {
    type: Object,
    default: () => ({})
  },
  disabled: {
    type: Boolean,
    default: false
  }
});

const emit = defineEmits([
  'update:invoiceDate',
  'update:invoiceNumber',
  'update:status',
  'update:dueDate',
  'update:supplierQuery',
  'select-supplier',
  'clear-supplier',
  'clear-error'
]);

const showSupplierDropdown = ref(false);

const selectedSupplier = computed(() => {
  if (!props.supplierId) return null;
  return props.suppliers.find((s) => Number(s.id) === Number(props.supplierId)) || null;
});

const filteredSuppliers = computed(() => {
  const q = (props.supplierQuery || '').toLowerCase().trim();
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

const handleSelectSupplier = (sup) => {
  showSupplierDropdown.value = false;
  emit('select-supplier', sup);
};

const handleClearSupplier = () => {
  showSupplierDropdown.value = false;
  emit('clear-supplier');
};
</script>

<template>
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
          :disabled="disabled"
          :error="errors.invoiceDate || errors.invoice_date"
        >
          <BaseInput
            v-bind="field"
            :model-value="invoiceDate"
            type="date"
            :disabled="disabled"
            @update:model-value="emit('update:invoiceDate', $event)"
            @input="emit('clear-error', 'invoiceDate', 'invoice_date')"
          />
        </BaseField>

        <BaseField
          id="form-invoice-number"
          v-slot="field"
          label="Nomor"
          required
          :disabled="disabled"
          :error="errors.invoiceNumber || errors.invoice_number"
        >
          <BaseInput
            v-bind="field"
            :model-value="invoiceNumber"
            type="text"
            placeholder="Nomor faktur dari supplier..."
            :disabled="disabled"
            @update:model-value="emit('update:invoiceNumber', $event)"
            @input="emit('clear-error', 'invoiceNumber', 'invoice_number')"
          />
        </BaseField>

        <fieldset class="flex flex-col gap-1.5 border-0 p-0">
          <legend class="text-sm font-medium text-fg">
            Status Lunas <span class="text-danger" aria-hidden="true">*</span>
          </legend>
          <div class="flex flex-wrap items-center gap-4 pt-1">
            <label class="inline-flex cursor-pointer items-center gap-2 text-sm text-fg">
              <input
                type="radio"
                name="payment_status"
                value="Belum Lunas"
                :checked="status === 'Belum Lunas'"
                class="size-4 accent-primary"
                :disabled="disabled"
                @change="emit('update:status', 'Belum Lunas')"
              />
              <span>Belum Lunas</span>
            </label>
            <label class="inline-flex cursor-pointer items-center gap-2 text-sm text-fg">
              <input
                type="radio"
                name="payment_status"
                value="Lunas"
                :checked="status === 'Lunas'"
                class="size-4 accent-primary"
                :disabled="disabled"
                @change="emit('update:status', 'Lunas')"
              />
              <span>Lunas</span>
            </label>
          </div>
        </fieldset>

        <BaseField
          v-if="status === 'Belum Lunas'"
          id="form-due-date"
          v-slot="field"
          label="Jatuh Tempo"
          required
          :disabled="disabled"
          :error="errors.dueDate || errors.due_date"
        >
          <BaseInput
            v-bind="field"
            :model-value="dueDate"
            type="date"
            :disabled="disabled"
            @update:model-value="emit('update:dueDate', $event)"
            @input="emit('clear-error', 'dueDate', 'due_date')"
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
          :disabled="disabled"
          :error="errors.supplierId || errors.supplier_id"
        >
          <div class="relative">
            <div class="flex items-center gap-2">
              <BaseInput
                v-bind="field"
                :model-value="supplierQuery"
                type="text"
                placeholder="Cari atau pilih Supplier..."
                :disabled="disabled"
                @update:model-value="emit('update:supplierQuery', $event)"
                @focus="showSupplierDropdown = true"
              />
              <BaseButton
                v-if="supplierId || supplierQuery"
                variant="ghost"
                size="icon"
                title="Hapus Pilihan Supplier"
                aria-label="Hapus Pilihan Supplier"
                :disabled="disabled"
                @click="handleClearSupplier"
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
                :aria-selected="Number(sup.id) === Number(supplierId)"
                class="flex w-full cursor-pointer flex-col items-start rounded-md border-0 px-3 py-2 text-left text-sm transition-colors hover:bg-canvas"
                :class="
                  Number(sup.id) === Number(supplierId)
                    ? 'bg-primary-subtle text-primary-strong'
                    : 'bg-transparent text-fg'
                "
                @click="handleSelectSupplier(sup)"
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
</template>
