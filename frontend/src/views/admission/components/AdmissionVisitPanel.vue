<script setup>
import { Stethoscope } from 'lucide-vue-next'
import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseField from '@/components/ui/BaseField.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseTextarea from '@/components/ui/BaseTextarea.vue'
import { fieldControlClass } from '@/components/ui/fieldControlClass'
import {
  ADMISSION_CASE_TYPE_OPTIONS,
  ADMISSION_VISIT_TYPE_OPTIONS,
} from '@/composables/admission/admission.helpers'

defineProps({
  form: {
    type: Object,
    required: true,
  },
  errors: {
    type: Object,
    default: () => ({}),
  },
  polyclinics: {
    type: Array,
    default: () => [],
  },
  doctors: {
    type: Array,
    default: () => [],
  },
  doctorState: {
    type: String,
    default: 'idle',
  },
  doctorPlaceholder: {
    type: String,
    default: 'Pilih Dokter',
  },
  idPrefix: {
    type: String,
    default: 'admission',
  },
  canChangeClinic: {
    type: Boolean,
    default: true,
  },
  cannotChangeReason: {
    type: String,
    default: '',
  },
  showReasonField: {
    type: Boolean,
    default: false,
  },
  disabled: {
    type: Boolean,
    default: false,
  },
})

const emit = defineEmits(['update-field', 'clinic-change', 'datetime-change', 'retry-doctors'])

function handleDateTimeInput(val) {
  emit('update-field', 'admission_datetime', val)
  emit('datetime-change', val)
}
</script>

<template>
  <section class="overflow-hidden rounded-xl border border-line bg-surface">
    <header class="flex items-center gap-3 border-b border-line px-5 py-4">
      <div
        class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-primary-subtle text-primary-strong"
        aria-hidden="true"
      >
        <Stethoscope class="size-5" />
      </div>
      <div>
        <h2 class="text-base font-bold text-fg">Data Visit Pasien</h2>
        <p class="text-xs text-fg-muted">
          Poliklinik tujuan, dokter pemeriksa terjadwal, waktu admisi, dan klasifikasi kasus
        </p>
      </div>
    </header>

    <div class="flex flex-col gap-4 p-5">
      <BaseAlert
        v-if="!canChangeClinic"
        tone="warning"
        class="clinic-restriction-banner"
      >
        <div class="font-semibold">Pembatasan Perubahan Pelayanan</div>
        <div class="text-xs">
          {{
            cannotChangeReason ||
            'Pasien sedang dalam proses pemeriksaan klinis di poliklinik. Perubahan poliklinik dibatasi.'
          }}
        </div>
      </BaseAlert>

      <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
        <BaseField
          :id="`${idPrefix}-clinic`"
          v-slot="field"
          label="Poliklinik Tujuan"
          required
          :error="errors.polyclinic_id || errors.polyclinic"
        >
          <select
            :id="field.id"
            :value="form.polyclinic_id"
            :disabled="disabled || !canChangeClinic"
            :aria-invalid="field.invalid || undefined"
            :aria-describedby="field['aria-describedby']"
            :class="fieldControlClass({ invalid: field.invalid })"
            @change="emit('clinic-change', $event.target.value)"
          >
            <option value="" disabled>Pilih Poliklinik</option>
            <option
              v-for="poly in polyclinics"
              :key="poly.id"
              :value="String(poly.id)"
            >
              {{ poly.name }}
            </option>
          </select>
        </BaseField>

        <BaseField
          :id="`${idPrefix}-doctor`"
          v-slot="field"
          label="Dokter Pemeriksa"
          required
          :error="errors.doctor_id || errors.doctor"
        >
          <select
            :id="field.id"
            :value="form.doctor_id"
            :disabled="disabled || !form.polyclinic_id || doctorState !== 'ready'"
            :aria-invalid="field.invalid || undefined"
            :aria-describedby="field['aria-describedby']"
            :class="fieldControlClass({ invalid: field.invalid })"
            @change="emit('update-field', 'doctor_id', $event.target.value)"
          >
            <option value="" disabled>
              {{ !form.polyclinic_id ? 'Pilih Poliklinik terlebih dahulu' : doctorPlaceholder }}
            </option>
            <option
              v-for="doc in doctors"
              :key="doc.id"
              :value="String(doc.id)"
            >
              {{ doc.name }}
            </option>
          </select>
        </BaseField>
      </div>

      <BaseAlert
        v-if="doctorState === 'condition_a'"
        tone="warning"
        data-testid="doctor-notice-condition-a"
      >
        Belum ada dokter yang terdaftar untuk poliklinik ini. Periksa Master Dokter dan Jadwal Dokter.
      </BaseAlert>

      <BaseAlert
        v-else-if="doctorState === 'condition_b'"
        tone="info"
        data-testid="doctor-notice-condition-b"
      >
        Tidak ada dokter yang tersedia pada tanggal atau waktu pelayanan ini. Silakan pilih jadwal lain.
      </BaseAlert>

      <BaseAlert
        v-else-if="doctorState === 'condition_c'"
        tone="danger"
        data-testid="doctor-notice-condition-c"
      >
        <span>Gagal memuat data dokter. Silakan coba kembali.</span>
        <template #action>
          <BaseButton
            variant="secondary"
            size="sm"
            class="btn-retry-doctor"
            @click="emit('retry-doctors')"
          >
            Coba Lagi
          </BaseButton>
        </template>
      </BaseAlert>

      <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
        <BaseField
          :id="`${idPrefix}-datetime`"
          v-slot="field"
          label="Tanggal &amp; Waktu Admisi"
          required
          :error="errors.admission_datetime"
        >
          <BaseInput
            v-bind="field"
            :model-value="form.admission_datetime"
            :disabled="disabled"
            placeholder="DD-MM-YYYY HH:mm:ss"
            @update:model-value="handleDateTimeInput"
          />
        </BaseField>

        <BaseField
          :id="`${idPrefix}-visit-type`"
          v-slot="field"
          label="Jenis Pelayanan"
          :error="errors.visit_type"
        >
          <select
            :id="field.id"
            :value="form.visit_type"
            disabled
            :class="fieldControlClass({ invalid: field.invalid })"
          >
            <option
              v-for="vt in ADMISSION_VISIT_TYPE_OPTIONS"
              :key="vt.value"
              :value="vt.value"
            >
              {{ vt.label }}
            </option>
          </select>
        </BaseField>

        <BaseField
          :id="`${idPrefix}-case-type`"
          v-slot="field"
          label="Jenis Kasus"
          :error="errors.case_type"
        >
          <select
            :id="field.id"
            :value="form.case_type"
            :disabled="disabled"
            :aria-invalid="field.invalid || undefined"
            :aria-describedby="field['aria-describedby']"
            :class="fieldControlClass({ invalid: field.invalid })"
            @change="emit('update-field', 'case_type', $event.target.value)"
          >
            <option
              v-for="opt in ADMISSION_CASE_TYPE_OPTIONS"
              :key="opt.value"
              :value="opt.value"
            >
              {{ opt.label }}
            </option>
          </select>
        </BaseField>
      </div>

      <BaseField
        :id="`${idPrefix}-notes`"
        v-slot="field"
        label="Catatan Kunjungan"
        :error="errors.notes"
      >
        <BaseTextarea
          v-bind="field"
          :model-value="form.notes"
          :rows="2"
          :disabled="disabled"
          placeholder="Catatan khusus atau keluhan awal kunjungan (opsional)..."
          @update:model-value="emit('update-field', 'notes', $event)"
        />
      </BaseField>

      <BaseField
        v-if="showReasonField"
        :id="`${idPrefix}-reason`"
        v-slot="field"
        label="Alasan Perubahan Data Admisi"
        :error="errors.reason"
      >
        <BaseInput
          v-bind="field"
          :model-value="form.reason"
          :disabled="disabled"
          placeholder="Catatan alasan koreksi penjamin / dokter / jadwal (opsional)"
          @update:model-value="emit('update-field', 'reason', $event)"
        />
      </BaseField>
    </div>
  </section>
</template>
