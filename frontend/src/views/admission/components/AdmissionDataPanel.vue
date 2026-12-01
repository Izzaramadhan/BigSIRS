<script setup>
import { computed, ref } from 'vue'
import { CreditCard } from 'lucide-vue-next'
import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseField from '@/components/ui/BaseField.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import { fieldControlClass } from '@/components/ui/fieldControlClass'
import { isBpjsGuarantor, isDatangSendiriReferral } from '@/composables/admission/admission.helpers'
import { findMatchingGuarantor, isSelfPayGuarantor } from '@/composables/shared/useGuarantorOptions'

const props = defineProps({
  form: {
    type: Object,
    required: true,
  },
  errors: {
    type: Object,
    default: () => ({}),
  },
  guarantors: {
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
  referralSources: {
    type: Array,
    default: () => [],
  },
  idPrefix: {
    type: String,
    default: 'admission',
  },
  disabled: {
    type: Boolean,
    default: false,
  },
})

const emit = defineEmits(['update-field', 'retry-guarantors'])

const bpjsCheckMessage = ref('')
const bpjsCheckTone = ref('warning')

const selectedGuarantor = computed(() =>
  findMatchingGuarantor(props.guarantors, { id: props.form.guarantor_id }),
)

const isSelfPay = computed(() => {
  if (!props.form.guarantor_id) return true
  if (!selectedGuarantor.value) return false
  return isSelfPayGuarantor(selectedGuarantor.value)
})

const isBpjs = computed(() => isBpjsGuarantor(selectedGuarantor.value))

const selectedReferral = computed(() =>
  props.referralSources.find((r) => String(r.id) === String(props.form.referral_source_id)) || null,
)

const isReferralNameDisabled = computed(() => {
  if (!props.form.referral_source_id) return true
  return isDatangSendiriReferral(selectedReferral.value)
})

function handleGuarantorChange(event) {
  const nextVal = event.target.value
  bpjsCheckMessage.value = ''
  emit('update-field', 'guarantor_id', nextVal)
}

function handleReferralChange(event) {
  const nextId = event.target.value
  emit('update-field', 'referral_source_id', nextId)
  const matched = props.referralSources.find((r) => String(r.id) === String(nextId))
  if (!nextId || isDatangSendiriReferral(matched)) {
    emit('update-field', 'referral_name', '')
  }
}

function handleCheckBpjsCard() {
  const clean = String(props.form.insurance_number || '').trim()
  if (clean.length < 8) {
    bpjsCheckTone.value = 'warning'
    bpjsCheckMessage.value =
      'No.Kartu Tidak Sesuai — masukkan minimal 8 digit nomor kepesertaan BPJS/JKN.'
    return
  }
  bpjsCheckTone.value = 'info'
  bpjsCheckMessage.value =
    'Format nomor kartu terbaca valid (8+ digit). Bridging BPJS VClaim belum terhubung pada sesi ini.'
}
</script>

<template>
  <section class="overflow-hidden rounded-xl border border-line bg-surface">
    <header class="flex items-center gap-3 border-b border-line px-5 py-4">
      <div
        class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-primary-subtle text-primary-strong"
        aria-hidden="true"
      >
        <CreditCard class="size-5" />
      </div>
      <div>
        <h2 class="text-base font-bold text-fg">Data Admisi Pasien</h2>
        <p class="text-xs text-fg-muted">
          Penjamin pembayaran, nomor kepesertaan asuransi, dan informasi asal rujukan
        </p>
      </div>
    </header>

    <div class="flex flex-col gap-4 p-5">
      <BaseAlert v-if="guarantorsError" tone="danger">
        <span>{{ guarantorsError }}</span>
        <template #action>
          <BaseButton variant="secondary" size="sm" @click="emit('retry-guarantors')">
            Muat Ulang
          </BaseButton>
        </template>
      </BaseAlert>

      <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
        <BaseField
          :id="`${idPrefix}-guarantor`"
          v-slot="field"
          label="Jenis Asuransi / Penjamin"
          required
          :error="errors.guarantor_id || errors.guarantor"
        >
          <select
            :id="field.id"
            :value="form.guarantor_id"
            :disabled="disabled || guarantorsLoading"
            :aria-invalid="field.invalid || undefined"
            :aria-describedby="field['aria-describedby']"
            :class="fieldControlClass({ invalid: field.invalid })"
            @change="handleGuarantorChange"
          >
            <option value="" disabled>
              {{ guarantorsLoading ? 'Memuat daftar penjamin...' : 'Pilih Jenis Asuransi' }}
            </option>
            <option
              v-for="g in guarantors"
              :key="g.id"
              :value="String(g.numericId ?? g.id)"
            >
              {{ g.label || g.name }}
            </option>
          </select>
        </BaseField>

        <BaseField
          :id="`${idPrefix}-insurance-number`"
          v-slot="field"
          label="No. Kartu / Polis Asuransi"
          :hint="isSelfPay ? 'Tidak diperlukan untuk penjamin UMUM / Mandiri' : ''"
          :error="errors.insurance_number"
        >
          <div class="flex items-center gap-2">
            <BaseInput
              v-bind="field"
              :model-value="form.insurance_number"
              :disabled="disabled || isSelfPay"
              placeholder="Nomor kartu asuransi / BPJS"
              @update:model-value="
                (val) => {
                  bpjsCheckMessage = ''
                  emit('update-field', 'insurance_number', val)
                }
              "
            />
            <BaseButton
              v-if="isBpjs"
              variant="secondary"
              size="md"
              class="btn-action-cek"
              :disabled="disabled"
              @click="handleCheckBpjsCard"
            >
              Cek
            </BaseButton>
          </div>
        </BaseField>
      </div>

      <BaseAlert
        v-if="bpjsCheckMessage"
        :tone="bpjsCheckTone"
        class="bpjs-warning-box"
      >
        {{ bpjsCheckMessage }}
      </BaseAlert>

      <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
        <BaseField
          :id="`${idPrefix}-referral-source`"
          v-slot="field"
          label="Asal Rujukan"
          :error="errors.referral_source_id"
        >
          <select
            :id="field.id"
            :value="form.referral_source_id"
            :disabled="disabled"
            :aria-invalid="field.invalid || undefined"
            :aria-describedby="field['aria-describedby']"
            :class="fieldControlClass({ invalid: field.invalid })"
            @change="handleReferralChange"
          >
            <option value="">Datang Sendiri</option>
            <option
              v-for="refItem in referralSources"
              :key="refItem.id"
              :value="String(refItem.id)"
            >
              {{ refItem.name }}
            </option>
          </select>
        </BaseField>

        <BaseField
          :id="`${idPrefix}-referral-name`"
          v-slot="field"
          label="Nama Asal Rujukan / Perujuk"
          :error="errors.referral_name"
        >
          <BaseInput
            v-bind="field"
            :model-value="form.referral_name"
            :disabled="disabled || isReferralNameDisabled"
            placeholder="Nama faskes atau dokter perujuk"
            @update:model-value="emit('update-field', 'referral_name', $event)"
          />
        </BaseField>
      </div>
    </div>
  </section>
</template>
