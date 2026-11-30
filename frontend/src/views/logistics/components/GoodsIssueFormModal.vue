<script setup>
import { computed, reactive, ref, useId, watch } from 'vue';
import BaseAlert from '@/components/ui/BaseAlert.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseField from '@/components/ui/BaseField.vue';
import BaseInput from '@/components/ui/BaseInput.vue';
import BaseModal from '@/components/ui/BaseModal.vue';
import BaseTextarea from '@/components/ui/BaseTextarea.vue';
import SearchableSelect from '@/components/common/SearchableSelect.vue';
import {
  buildGoodsIssuePayload,
  extractDateOnly,
  getTodayDateISO,
  mapGoodsIssueApiErrors,
  normalizeOfficerOptions,
  validateGoodsIssueForm
} from './goodsIssue.helpers';

const props = defineProps({
  isOpen: {
    type: Boolean,
    required: true
  },
  issueToEdit: {
    type: Object,
    default: null
  },
  officers: {
    type: Array,
    default: () => []
  },
  officersLoading: {
    type: Boolean,
    default: false
  },
  officersError: {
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

const emit = defineEmits(['close', 'submit', 'retry-officers']);

const formId = useId();
const formData = reactive({
  date: getTodayDateISO(),
  officerId: '',
  officerName: '',
  notes: ''
});

const selectedOfficerKey = ref('');
const customOfficerOption = ref(null);
const clientFieldErrors = ref({});
const serverFieldErrors = ref({});

const fieldErrors = computed(() => ({
  ...serverFieldErrors.value,
  ...clientFieldErrors.value
}));

const apiOfficerOptions = computed(() => normalizeOfficerOptions(props.officers));

const computedOfficerOptions = computed(() => {
  if (!customOfficerOption.value) return apiOfficerOptions.value;
  const exists = apiOfficerOptions.value.some(
    (opt) =>
      opt.value === customOfficerOption.value.value ||
      opt.name.toLowerCase() === customOfficerOption.value.name.toLowerCase()
  );
  return exists ? apiOfficerOptions.value : [...apiOfficerOptions.value, customOfficerOption.value];
});

const clearFieldError = (field) => {
  if (clientFieldErrors.value[field]) {
    const next = { ...clientFieldErrors.value };
    delete next[field];
    clientFieldErrors.value = next;
  }
  if (serverFieldErrors.value[field]) {
    const next = { ...serverFieldErrors.value };
    delete next[field];
    serverFieldErrors.value = next;
  }
};

const syncOfficerSelectionFromIssue = (issue) => {
  const rawOfficerId = issue?.officer_id ?? issue?.officerId ?? '';
  const rawOfficerName = String(issue?.officer_name ?? issue?.officerName ?? '').trim();

  let matched = null;
  if (rawOfficerId !== '' && rawOfficerId !== null) {
    matched = apiOfficerOptions.value.find((opt) => String(opt.id) === String(rawOfficerId)) || null;
  }
  if (!matched && rawOfficerName) {
    matched =
      apiOfficerOptions.value.find(
        (opt) => opt.name.toLowerCase() === rawOfficerName.toLowerCase()
      ) || null;
  }

  if (matched) {
    customOfficerOption.value = null;
    selectedOfficerKey.value = matched.value;
    formData.officerId = matched.id;
    formData.officerName = matched.name;
  } else if (rawOfficerName) {
    const customVal = rawOfficerId ? String(rawOfficerId) : `custom:${rawOfficerName}`;
    customOfficerOption.value = {
      id: rawOfficerId || '',
      value: customVal,
      name: rawOfficerName,
      nip: '',
      label: rawOfficerName
    };
    selectedOfficerKey.value = customVal;
    formData.officerId = rawOfficerId || '';
    formData.officerName = rawOfficerName;
  } else {
    customOfficerOption.value = null;
    selectedOfficerKey.value = '';
    formData.officerId = '';
    formData.officerName = '';
  }
};

const initForm = () => {
  clientFieldErrors.value = {};
  serverFieldErrors.value = {};

  if (props.issueToEdit) {
    formData.date =
      extractDateOnly(
        props.issueToEdit.issue_date || props.issueToEdit.issueDate || props.issueToEdit.date
      ) || getTodayDateISO();
    syncOfficerSelectionFromIssue(props.issueToEdit);
    formData.notes =
      props.issueToEdit.notes ||
      (props.issueToEdit.purpose && props.issueToEdit.purpose !== 'Kebutuhan Internal'
        ? props.issueToEdit.purpose
        : '') ||
      '';
  } else {
    formData.date = getTodayDateISO();
    customOfficerOption.value = null;
    selectedOfficerKey.value = '';
    formData.officerId = '';
    formData.officerName = '';
    formData.notes = '';
  }
};

watch(
  () => props.isOpen,
  (open) => {
    if (open) {
      initForm();
    }
  },
  { immediate: true }
);

watch(
  () => props.issueToEdit,
  () => {
    if (props.isOpen) {
      initForm();
    }
  }
);

watch(
  () => props.apiErrors,
  (val) => {
    serverFieldErrors.value = mapGoodsIssueApiErrors(val);
  },
  { deep: true, immediate: true }
);

watch(
  () => formData.date,
  () => clearFieldError('date')
);

watch(
  () => formData.notes,
  () => clearFieldError('notes')
);

watch(selectedOfficerKey, (newVal) => {
  if (!newVal) {
    formData.officerId = '';
    formData.officerName = '';
    return;
  }
  const match = computedOfficerOptions.value.find(
    (opt) => String(opt.value) === String(newVal) || String(opt.id) === String(newVal)
  );
  if (match) {
    formData.officerId = typeof match.id === 'number' ? match.id : '';
    formData.officerName = match.name;
    clearFieldError('officer');
  }
});

const handleOfficerSelect = (opt) => {
  if (!opt) {
    formData.officerId = '';
    formData.officerName = '';
    selectedOfficerKey.value = '';
    return;
  }
  formData.officerId = typeof opt.id === 'number' ? opt.id : '';
  formData.officerName = opt.name || opt.label || '';
  selectedOfficerKey.value = String(opt.value ?? opt.id);
  clearFieldError('officer');
};

const handleCreateOfficer = (rawName) => {
  const trimmed = String(rawName || '').trim();
  if (!trimmed) return;
  const customVal = `custom:${trimmed}`;
  customOfficerOption.value = {
    id: '',
    value: customVal,
    name: trimmed,
    nip: '',
    label: trimmed
  };
  selectedOfficerKey.value = customVal;
  formData.officerId = '';
  formData.officerName = trimmed;
  clearFieldError('officer');
};

const handleReset = () => {
  if (props.isSubmitting) return;
  initForm();
};

const handleSubmit = () => {
  if (props.isSubmitting) return;

  const errs = validateGoodsIssueForm(formData);
  clientFieldErrors.value = errs;
  if (Object.keys(errs).length > 0) return;

  const payload = buildGoodsIssuePayload(formData, props.officers);
  emit('submit', payload);
};

const handleClose = () => {
  if (props.isSubmitting) return;
  emit('close');
};
</script>

<template>
  <BaseModal
    :open="isOpen"
    :title="issueToEdit ? 'Edit Pengeluaran' : 'Tambah Pengeluaran'"
    description="Tentukan tanggal, petugas otorisasi, dan keperluan pengeluaran barang."
    size="md"
    :persistent="isSubmitting"
    @close="handleClose"
  >
    <form :id="formId" class="flex flex-col gap-4" @submit.prevent="handleSubmit">
      <BaseAlert v-if="submitError" tone="danger" role="alert">
        {{ submitError }}
      </BaseAlert>

      <BaseAlert v-if="officersError" tone="warning">
        <div class="flex flex-col gap-0.5">
          <span>{{ officersError }}</span>
        </div>
        <template #action>
          <BaseButton
            variant="secondary"
            size="sm"
            :disabled="officersLoading || isSubmitting"
            @click="emit('retry-officers')"
          >
            Muat Ulang Petugas
          </BaseButton>
        </template>
      </BaseAlert>

      <BaseField
        id="form-input-date"
        v-slot="field"
        label="Tanggal"
        required
        :disabled="isSubmitting"
        :error="fieldErrors.date"
      >
        <BaseInput
          v-bind="field"
          v-model="formData.date"
          type="date"
          :disabled="isSubmitting"
        />
      </BaseField>

      <BaseField
        id="form-input-officer"
        v-slot="field"
        label="Petugas"
        required
        :disabled="isSubmitting"
        :error="fieldErrors.officer"
      >
        <SearchableSelect
          :id="field.id"
          v-model="selectedOfficerKey"
          :options="computedOfficerOptions"
          placeholder="Pilih atau cari nama petugas..."
          search-placeholder="Ketik nama petugas atau NIP..."
          empty-text="Data petugas tidak ditemukan."
          :loading="officersLoading"
          :disabled="isSubmitting"
          :clearable="true"
          :creatable="true"
          create-prompt="Gunakan “{name}” sebagai petugas"
          :is-invalid="field.invalid"
          :aria-describedby="field['aria-describedby']"
          :aria-labelledby="field['aria-labelledby']"
          @select="handleOfficerSelect"
          @create="handleCreateOfficer"
        />
      </BaseField>

      <BaseField
        id="form-input-notes"
        v-slot="field"
        label="Keperluan"
        :disabled="isSubmitting"
        :error="fieldErrors.notes"
        :hint="`${formData.notes ? formData.notes.length : 0} / 1000 karakter`"
      >
        <BaseTextarea
          v-bind="field"
          v-model="formData.notes"
          :rows="3"
          maxlength="1000"
          :disabled="isSubmitting"
          placeholder="Masukkan keperluan atau catatan pengeluaran..."
        />
      </BaseField>
    </form>

    <template #footer>
      <BaseButton variant="secondary" :disabled="isSubmitting" @click="handleClose">
        Batal
      </BaseButton>
      <BaseButton
        v-if="!issueToEdit"
        variant="secondary"
        :disabled="isSubmitting"
        @click="handleReset"
      >
        Reset
      </BaseButton>
      <BaseButton
        type="submit"
        :form="formId"
        :loading="isSubmitting"
        :disabled="isSubmitting"
      >
        {{ isSubmitting ? 'Menyimpan...' : 'Simpan' }}
      </BaseButton>
    </template>
  </BaseModal>
</template>
