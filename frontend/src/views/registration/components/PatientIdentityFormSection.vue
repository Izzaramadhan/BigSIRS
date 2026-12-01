<script setup>
import { RefreshCw } from 'lucide-vue-next'
import BaseBadge from '@/components/ui/BaseBadge.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseField from '@/components/ui/BaseField.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseTextarea from '@/components/ui/BaseTextarea.vue'
import { fieldControlClass } from '@/components/ui/fieldControlClass'
import {
  PATIENT_GENDER_OPTIONS,
  PATIENT_NATIONALITY_OPTIONS,
} from '@/composables/registration/patient.helpers'

const props = defineProps({
  form: {
    type: Object,
    required: true,
  },
  errors: {
    type: Object,
    default: () => ({}),
  },
  educations: {
    type: Array,
    default: () => [],
  },
  loadingEducations: {
    type: Boolean,
    default: false,
  },
  mode: {
    type: String,
    default: 'create',
    validator: (v) => ['create', 'edit'].includes(v),
  },
  computedAge: {
    type: String,
    default: '',
  },
  isFetchingIHS: {
    type: Boolean,
    default: false,
  },
  disabled: {
    type: Boolean,
    default: false,
  },
})

const emit = defineEmits(['update-field', 'refresh-ihs', 'education-change'])

const isEdit = props.mode === 'edit'

const IDS = isEdit
  ? {
      nik: 'edit-nik',
      ihs: 'edit-ihs',
      name: 'edit-name',
      birthPlace: 'edit-birth-place',
      birthDate: 'edit-birth-date',
      address: 'edit-address',
      postalCode: 'edit-postal-code',
      phone: 'edit-phone',
      education: 'edit-education',
      genderGroup: 'edit_gender',
      nationalityGroup: 'edit_nationality',
    }
  : {
      nik: 'nik',
      ihs: 'ihs',
      name: 'name',
      birthPlace: 'birth_place',
      birthDate: 'birth_date',
      address: 'address',
      postalCode: 'postal_code',
      phone: 'phone',
      education: 'education',
      genderGroup: 'gender',
      nationalityGroup: 'nationality',
    }

function updateField(key, value) {
  emit('update-field', key, value)
}
</script>

<template>
  <section class="flex flex-col gap-4">
    <div class="flex items-center gap-2.5 border-b border-line pb-2.5">
      <span
        class="flex size-6 items-center justify-center rounded-full bg-primary text-xs font-bold text-white"
      >
        1
      </span>
      <h3 class="text-sm font-semibold text-fg">Data Identitas &amp; Kependudukan</h3>
    </div>

    <div class="flex flex-col gap-1">
      <div class="flex items-center justify-between">
        <span class="text-xs text-fg-muted">Identitas Kependudukan</span>
        <span
          v-if="!isEdit"
          class="font-mono text-xs"
          :class="form.nik.length === 16 ? 'font-bold text-primary-strong' : 'text-fg-muted'"
        >
          {{ form.nik.length }}/16 Digit
        </span>
      </div>
      <BaseField
        :id="IDS.nik"
        v-slot="field"
        :label="isEdit ? 'NIK/No. KTP' : 'NIK/No. KTP/KIA'"
        :required="!isEdit"
        :error="errors.nik"
      >
        <BaseInput
          v-bind="field"
          :model-value="form.nik"
          maxlength="16"
          placeholder="NIK/No. KTP/KIA"
          :disabled="disabled"
          @update:model-value="updateField('nik', $event)"
        />
      </BaseField>
    </div>

    <BaseField :id="IDS.ihs" v-slot="field" label="No. IHS" :error="errors.ihs_number">
      <div class="flex items-center gap-2">
        <BaseInput
          v-bind="field"
          :model-value="form.ihs_number"
          placeholder="No. IHS"
          :disabled="disabled"
          @update:model-value="updateField('ihs_number', $event)"
        />
        <BaseButton
          variant="secondary"
          :loading="isFetchingIHS"
          :disabled="disabled"
          title="Tarik Nomor IHS dari Kemenkes SatuSehat"
          @click="emit('refresh-ihs')"
        >
          <template #icon><RefreshCw class="size-4" aria-hidden="true" /></template>
          Refresh
        </BaseButton>
      </div>
    </BaseField>

    <BaseField :id="IDS.name" v-slot="field" label="Nama Lengkap" required :error="errors.name">
      <BaseInput
        v-bind="field"
        :model-value="form.name"
        placeholder="Nama Lengkap"
        :disabled="disabled"
        @update:model-value="updateField('name', $event)"
      />
    </BaseField>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
      <BaseField
        :id="IDS.birthPlace"
        v-slot="field"
        label="Tempat Lahir"
        required
        :error="errors.birth_place"
      >
        <BaseInput
          v-bind="field"
          :model-value="form.birth_place"
          placeholder="Tempat Lahir"
          :disabled="disabled"
          @update:model-value="updateField('birth_place', $event)"
        />
      </BaseField>

      <div class="flex flex-col gap-1.5">
        <BaseField
          :id="IDS.birthDate"
          v-slot="field"
          label="Tanggal Lahir"
          required
          :error="errors.birth_date"
        >
          <BaseInput
            v-bind="field"
            :model-value="form.birth_date"
            type="date"
            :disabled="disabled"
            @update:model-value="updateField('birth_date', $event)"
          />
        </BaseField>
        <div v-if="computedAge">
          <BaseBadge tone="primary">{{ computedAge }}</BaseBadge>
        </div>
      </div>
    </div>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
      <BaseField :id="`${IDS.genderGroup}-field`" v-slot="field" label="Jenis Kelamin" required :error="errors.gender">
        <div
          :id="field.id"
          role="radiogroup"
          :aria-labelledby="field['aria-labelledby']"
          :aria-describedby="field['aria-describedby']"
          :aria-invalid="field.invalid || undefined"
          class="grid grid-cols-2 gap-2"
        >
          <label
            v-for="opt in PATIENT_GENDER_OPTIONS"
            :key="opt.value"
            class="flex cursor-pointer items-center gap-2 rounded-lg border px-3 py-2 text-xs font-semibold transition-colors"
            :class="
              form.gender === opt.value
                ? 'border-primary bg-primary-subtle text-primary-strong'
                : 'border-line-strong bg-surface text-fg hover:bg-canvas'
            "
          >
            <input
              type="radio"
              :name="IDS.genderGroup"
              :value="opt.value"
              :checked="form.gender === opt.value"
              :disabled="disabled"
              @change="updateField('gender', opt.value)"
            />
            <span>{{ opt.label }}</span>
          </label>
        </div>
      </BaseField>

      <BaseField :id="`${IDS.nationalityGroup}-field`" v-slot="field" label="Kebangsaan" :error="errors.nationality">
        <div
          :id="field.id"
          role="radiogroup"
          :aria-labelledby="field['aria-labelledby']"
          class="grid grid-cols-2 gap-2"
        >
          <label
            v-for="opt in PATIENT_NATIONALITY_OPTIONS"
            :key="opt.value"
            class="flex cursor-pointer items-center gap-2 rounded-lg border px-3 py-2 text-xs font-semibold transition-colors"
            :class="
              form.nationality === opt.value
                ? 'border-primary bg-primary-subtle text-primary-strong'
                : 'border-line-strong bg-surface text-fg hover:bg-canvas'
            "
          >
            <input
              type="radio"
              :name="IDS.nationalityGroup"
              :value="opt.value"
              :checked="form.nationality === opt.value"
              :disabled="disabled"
              @change="updateField('nationality', opt.value)"
            />
            <span>{{ opt.label }}</span>
          </label>
        </div>
      </BaseField>
    </div>

    <BaseField :id="IDS.address" v-slot="field" label="Alamat" required :error="errors.address">
      <BaseTextarea
        v-bind="field"
        :model-value="form.address"
        :rows="isEdit ? 2 : 3"
        :placeholder="isEdit ? 'Alamat Lengkap' : 'Alamat (Desa/Jalan)'"
        :disabled="disabled"
        @update:model-value="updateField('address', $event)"
      />
    </BaseField>

    <slot name="region" />

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
      <BaseField :id="IDS.postalCode" v-slot="field" label="Kode Pos" :error="errors.postal_code">
        <BaseInput
          v-bind="field"
          :model-value="form.postal_code"
          maxlength="5"
          placeholder="Kode Pos"
          :disabled="disabled"
          @update:model-value="updateField('postal_code', $event)"
        />
      </BaseField>

      <BaseField :id="IDS.phone" v-slot="field" label="No. HP" required :error="errors.phone">
        <BaseInput
          v-bind="field"
          :model-value="form.phone"
          :placeholder="isEdit ? '08xxxxxxxxxx' : 'No HP'"
          :disabled="disabled"
          @update:model-value="updateField('phone', $event)"
        />
      </BaseField>
    </div>

    <BaseField :id="IDS.education" v-slot="field" label="Tingkat Pendidikan" :error="errors.education_id">
      <select
        :id="field.id"
        :value="form.education_id"
        :disabled="disabled || loadingEducations"
        :aria-invalid="field.invalid || undefined"
        :aria-describedby="field['aria-describedby']"
        :aria-labelledby="field['aria-labelledby']"
        :class="fieldControlClass({ invalid: field.invalid })"
        @change="emit('education-change', $event.target.value)"
      >
        <option value="">
          {{ loadingEducations ? 'Memuat Master Pendidikan...' : '-- silahkan pilih --' }}
        </option>
        <option v-for="edu in educations" :key="edu.id" :value="isEdit ? Number(edu.id) : edu.id">
          {{ edu.name || edu.pendidikan }}
        </option>
      </select>
    </BaseField>
  </section>
</template>
