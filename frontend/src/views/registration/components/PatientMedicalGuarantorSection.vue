<script setup>
import { Check } from 'lucide-vue-next'
import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseBadge from '@/components/ui/BaseBadge.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseField from '@/components/ui/BaseField.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import { fieldControlClass } from '@/components/ui/fieldControlClass'
import {
  PATIENT_BLOOD_TYPE_OPTIONS,
  PATIENT_MARITAL_STATUS_OPTIONS,
  PATIENT_RELIGION_OPTIONS,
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
  occupations: {
    type: Array,
    default: () => [],
  },
  loadingOccupations: {
    type: Boolean,
    default: false,
  },
  guarantorOptions: {
    type: Array,
    default: () => [],
  },
  guarantorsLoading: {
    type: Boolean,
    default: false,
  },
  guarantorsError: {
    type: String,
    default: '',
  },
  guarantorsEmpty: {
    type: Boolean,
    default: false,
  },
  isSelfPaySelected: {
    type: Boolean,
    default: false,
  },
  isBpjsOrInsurance: {
    type: Boolean,
    default: false,
  },
  bpjsCheckError: {
    type: String,
    default: '',
  },
  mode: {
    type: String,
    default: 'create',
    validator: (v) => ['create', 'edit'].includes(v),
  },
  disabled: {
    type: Boolean,
    default: false,
  },
})

const emit = defineEmits([
  'update-field',
  'occupation-change',
  'guarantor-change',
  'retry-guarantors',
  'check-bpjs',
  'clear-bpjs-error',
])

const isEdit = props.mode === 'edit'

const IDS = isEdit
  ? {
      occupation: 'edit-occupation',
      guarantor: 'edit-guarantor',
      insuranceNumber: 'edit-insurance-no',
      hakKelas: 'edit-hak-kelas',
      allergyName: 'edit_allergy',
      fastTrackName: 'edit_fast_track',
      bloodName: 'edit_blood',
      religionName: 'edit_religion',
      maritalName: 'edit_marital',
    }
  : {
      occupation: 'occupation',
      guarantor: 'guarantor',
      insuranceNumber: 'insurance_number',
      hakKelas: 'hak_kelas',
      allergyName: 'has_allergy',
      fastTrackName: 'is_fast_track',
      bloodName: 'blood_type',
      religionName: 'religion',
      maritalName: 'marital_status',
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
        2
      </span>
      <h3 class="text-sm font-semibold text-fg">Data Medis, Sosial &amp; Jaminan</h3>
    </div>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
      <div class="flex flex-col gap-2">
        <BaseField id="patient-allergy-field" v-slot="field" label="Alergi" :error="errors.has_allergy">
          <div :id="field.id" role="radiogroup" :aria-labelledby="field['aria-labelledby']" class="grid grid-cols-2 gap-2">
            <label
              class="flex cursor-pointer items-center gap-2 rounded-lg border px-3 py-2 text-xs font-semibold transition-colors"
              :class="
                form.has_allergy === 'tidak'
                  ? 'border-primary bg-primary-subtle text-primary-strong'
                  : 'border-line-strong bg-surface text-fg hover:bg-canvas'
              "
            >
              <input
                type="radio"
                :name="IDS.allergyName"
                value="tidak"
                :checked="form.has_allergy === 'tidak'"
                :disabled="disabled"
                @change="updateField('has_allergy', 'tidak')"
              />
              <span>Tidak Ada</span>
            </label>
            <label
              class="flex cursor-pointer items-center gap-2 rounded-lg border px-3 py-2 text-xs font-bold transition-colors"
              :class="
                form.has_allergy === 'ada'
                  ? 'border-danger bg-danger-subtle text-danger-strong'
                  : 'border-line-strong bg-surface text-danger-strong hover:bg-canvas'
              "
            >
              <input
                type="radio"
                :name="IDS.allergyName"
                value="ada"
                :checked="form.has_allergy === 'ada'"
                :disabled="disabled"
                @change="updateField('has_allergy', 'ada')"
              />
              <span>Ada</span>
            </label>
          </div>
        </BaseField>

        <BaseField
          v-if="form.has_allergy === 'ada'"
          id="patient-allergy-notes"
          v-slot="field"
          label="Catatan Alergi"
          :error="errors.allergy_notes"
        >
          <BaseInput
            v-bind="field"
            :model-value="form.allergy_notes"
            placeholder="Sebutkan jenis alergi (obat, makanan, dll)..."
            :disabled="disabled"
            @update:model-value="updateField('allergy_notes', $event)"
          />
        </BaseField>
      </div>

      <div class="flex flex-col gap-2">
        <div class="flex items-center justify-between">
          <span class="text-xs text-fg-muted">Prioritas Layanan</span>
          <BaseBadge v-if="form.is_fast_track === 'ya'" tone="warning">Prioritas Layanan</BaseBadge>
        </div>
        <BaseField id="patient-fast-track-field" v-slot="field" label="Pasien Fast Track" :error="errors.is_fast_track">
          <div :id="field.id" role="radiogroup" :aria-labelledby="field['aria-labelledby']" class="grid grid-cols-2 gap-2">
            <label
              class="flex cursor-pointer items-center gap-2 rounded-lg border px-3 py-2 text-xs font-semibold transition-colors"
              :class="
                form.is_fast_track === 'tidak'
                  ? 'border-primary bg-primary-subtle text-primary-strong'
                  : 'border-line-strong bg-surface text-fg hover:bg-canvas'
              "
            >
              <input
                type="radio"
                :name="IDS.fastTrackName"
                value="tidak"
                :checked="form.is_fast_track === 'tidak'"
                :disabled="disabled"
                @change="updateField('is_fast_track', 'tidak')"
              />
              <span>Tidak</span>
            </label>
            <label
              class="flex cursor-pointer items-center gap-2 rounded-lg border px-3 py-2 text-xs font-bold transition-colors"
              :class="
                form.is_fast_track === 'ya'
                  ? 'border-warning bg-warning-subtle text-warning-strong'
                  : 'border-line-strong bg-surface text-warning-strong hover:bg-canvas'
              "
            >
              <input
                type="radio"
                :name="IDS.fastTrackName"
                value="ya"
                :checked="form.is_fast_track === 'ya'"
                :disabled="disabled"
                @change="updateField('is_fast_track', 'ya')"
              />
              <span>Ya</span>
            </label>
          </div>
        </BaseField>
      </div>
    </div>

    <BaseField id="patient-blood-type-field" v-slot="field" label="Golongan Darah" :error="errors.blood_type">
      <div :id="field.id" role="radiogroup" :aria-labelledby="field['aria-labelledby']" class="flex flex-wrap gap-2">
        <label
          v-for="bt in PATIENT_BLOOD_TYPE_OPTIONS"
          :key="bt.value"
          class="flex cursor-pointer items-center gap-1.5 rounded-lg border px-3 py-1.5 text-xs font-medium transition-colors"
          :class="
            form.blood_type === bt.value
              ? 'border-primary bg-primary-subtle text-primary-strong'
              : 'border-line-strong bg-surface text-fg hover:bg-canvas'
          "
        >
          <input
            type="radio"
            :name="IDS.bloodName"
            :value="bt.value"
            :checked="form.blood_type === bt.value"
            :disabled="disabled"
            @change="updateField('blood_type', bt.value)"
          />
          <span>{{ bt.label }}</span>
        </label>
      </div>
    </BaseField>

    <BaseField id="patient-religion-field" v-slot="field" label="Agama" :error="errors.religion">
      <div :id="field.id" role="radiogroup" :aria-labelledby="field['aria-labelledby']" class="grid grid-cols-2 gap-2 sm:grid-cols-4">
        <label
          v-for="rel in PATIENT_RELIGION_OPTIONS"
          :key="rel"
          class="flex cursor-pointer items-center gap-1.5 rounded-lg border px-2.5 py-1.5 text-xs font-medium transition-colors"
          :class="
            form.religion === rel
              ? 'border-primary bg-primary-subtle text-primary-strong'
              : 'border-line-strong bg-surface text-fg hover:bg-canvas'
          "
        >
          <input
            type="radio"
            :name="IDS.religionName"
            :value="rel"
            :checked="form.religion === rel"
            :disabled="disabled"
            @change="updateField('religion', rel)"
          />
          <span>{{ rel }}</span>
        </label>
      </div>
    </BaseField>

    <BaseField id="patient-marital-field" v-slot="field" label="Status Perkawinan" :error="errors.marital_status">
      <div :id="field.id" role="radiogroup" :aria-labelledby="field['aria-labelledby']" class="grid grid-cols-2 gap-2 sm:grid-cols-3">
        <label
          v-for="st in PATIENT_MARITAL_STATUS_OPTIONS"
          :key="st"
          class="flex cursor-pointer items-center gap-1.5 rounded-lg border px-2.5 py-1.5 text-xs font-medium transition-colors"
          :class="
            form.marital_status === st
              ? 'border-primary bg-primary-subtle text-primary-strong'
              : 'border-line-strong bg-surface text-fg hover:bg-canvas'
          "
        >
          <input
            type="radio"
            :name="IDS.maritalName"
            :value="st"
            :checked="form.marital_status === st"
            :disabled="disabled"
            @change="updateField('marital_status', st)"
          />
          <span>{{ st }}</span>
        </label>
      </div>
    </BaseField>

    <BaseField :id="IDS.occupation" v-slot="field" label="Pekerjaan" :error="errors.occupation_id">
      <select
        :id="field.id"
        :value="form.occupation_id"
        :disabled="disabled || loadingOccupations"
        :aria-invalid="field.invalid || undefined"
        :aria-describedby="field['aria-describedby']"
        :aria-labelledby="field['aria-labelledby']"
        :class="fieldControlClass({ invalid: field.invalid })"
        @change="emit('occupation-change', $event.target.value)"
      >
        <option value="">
          {{ loadingOccupations ? 'Memuat Master Pekerjaan...' : '-- silahkan pilih --' }}
        </option>
        <option v-for="occ in occupations" :key="occ.id" :value="isEdit ? Number(occ.id) : occ.id">
          {{ occ.name || occ.pekerjaan }}
        </option>
      </select>
    </BaseField>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
      <div class="flex flex-col gap-2">
        <BaseField
          :id="IDS.guarantor"
          v-slot="field"
          label="Jenis Jaminan"
          required
          :error="errors.guarantor_id || errors.guarantor"
        >
          <select
            :id="field.id"
            :value="form.guarantor_id"
            :disabled="disabled || (guarantorsLoading && guarantorOptions.length === 0)"
            :aria-invalid="field.invalid || undefined"
            :aria-describedby="field['aria-describedby']"
            :aria-labelledby="field['aria-labelledby']"
            :class="fieldControlClass({ invalid: field.invalid })"
            @change="emit('guarantor-change', $event.target.value)"
          >
            <option value="">
              {{ guarantorsLoading ? 'Memuat daftar penjamin...' : '-- silahkan pilih --' }}
            </option>
            <option v-for="g in guarantorOptions" :key="g.id" :value="g.id">
              {{ g.label || g.name || g.jenis_asuransi }}
            </option>
          </select>
        </BaseField>

        <p v-if="guarantorsLoading" class="text-xs text-fg-muted">Memuat data penjamin...</p>
        <BaseAlert v-else-if="guarantorsError" tone="danger">
          <span>{{ guarantorsError }}</span>
          <template #action>
            <BaseButton variant="secondary" size="sm" @click="emit('retry-guarantors')">
              Coba Lagi
            </BaseButton>
          </template>
        </BaseAlert>
        <p v-else-if="guarantorsEmpty && guarantorOptions.length === 0" class="text-xs text-fg-muted">
          Belum ada data penjamin aktif di Master Data.
        </p>
      </div>

      <div class="flex flex-col gap-2">
        <BaseField
          :id="IDS.insuranceNumber"
          v-slot="field"
          label="No. Jaminan"
          :required="!isEdit && isBpjsOrInsurance"
          :error="errors.insurance_number"
        >
          <div class="flex items-center gap-2">
            <BaseInput
              v-bind="field"
              :model-value="form.insurance_number"
              :disabled="disabled || isSelfPaySelected"
              :placeholder="
                isSelfPaySelected
                  ? isEdit
                    ? 'No jaminan'
                    : 'Tidak diperlukan untuk pasien UMUM'
                  : isEdit
                    ? 'Nomor Kartu Jaminan / BPJS'
                    : 'No jaminan'
              "
              @update:model-value="
                updateField('insurance_number', $event);
                emit('clear-bpjs-error');
              "
            />
            <BaseButton
              v-if="!isEdit && isBpjsOrInsurance"
              variant="secondary"
              :disabled="disabled"
              title="Klik untuk mengecek kartu dan mengisi hak kelas"
              @click="emit('check-bpjs')"
            >
              <template #icon><Check class="size-4" aria-hidden="true" /></template>
              Cek
            </BaseButton>
          </div>
        </BaseField>

        <BaseAlert v-if="bpjsCheckError" tone="danger">{{ bpjsCheckError }}</BaseAlert>
      </div>
    </div>

    <div v-if="!isEdit && isBpjsOrInsurance" class="grid grid-cols-1 gap-4 sm:grid-cols-2">
      <div class="hidden sm:block" />
      <BaseField
        :id="IDS.hakKelas"
        v-slot="field"
        label="Hak Kelas"
        required
        :error="errors.hak_kelas"
        hint="*) Klik tombol Cek untuk mengisi hak kelas"
      >
        <BaseInput
          v-bind="field"
          :model-value="form.hak_kelas"
          placeholder="Hak Kelas"
          :disabled="disabled"
          @update:model-value="updateField('hak_kelas', $event)"
        />
      </BaseField>
    </div>
  </section>
</template>
