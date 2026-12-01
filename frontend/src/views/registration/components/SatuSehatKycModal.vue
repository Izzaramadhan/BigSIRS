<script setup>
import { onBeforeUnmount, ref, watch } from 'vue'
import { Check, ShieldCheck } from 'lucide-vue-next'
import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseField from '@/components/ui/BaseField.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseModal from '@/components/ui/BaseModal.vue'

const props = defineProps({
  isOpen: {
    type: Boolean,
    required: true,
  },
  initialNik: {
    type: String,
    default: '',
  },
})

const emit = defineEmits(['close', 'verified'])

const nik = ref('')
const patientName = ref('')
const isVerifying = ref(false)
const verificationResult = ref(null)
const kycError = ref('')
let verifyTimer = null

watch(
  () => props.isOpen,
  (open) => {
    if (open) {
      nik.value = props.initialNik || ''
      patientName.value = ''
      verificationResult.value = null
      kycError.value = ''
    } else if (verifyTimer) {
      clearTimeout(verifyTimer)
      verifyTimer = null
      isVerifying.value = false
    }
  },
)

onBeforeUnmount(() => {
  if (verifyTimer) {
    clearTimeout(verifyTimer)
    verifyTimer = null
  }
})

function handleVerify() {
  const cleanNik = nik.value.trim()
  if (!/^\d{16}$/.test(cleanNik)) {
    kycError.value = 'NIK harus terdiri dari 16 digit angka untuk verifikasi SatuSehat KYC.'
    return
  }

  kycError.value = ''
  isVerifying.value = true
  verifyTimer = setTimeout(() => {
    isVerifying.value = false
    verifyTimer = null
    verificationResult.value = {
      ihs_number: `P${cleanNik.slice(-9)}`,
      nik: cleanNik,
      name: patientName.value.trim() || 'Pasien Terverifikasi KYC',
      verified_at:
        new Date().toLocaleTimeString('id-ID', {
          hour: '2-digit',
          minute: '2-digit',
        }) + ' WIB',
    }
    emit('verified', verificationResult.value)
  }, 350)
}
</script>

<template>
  <BaseModal
    :open="isOpen"
    title="Verifikasi SatuSehat KYC"
    description="Simulasi verifikasi identitas pasien (Frontend Demo)"
    size="sm"
    :persistent="isVerifying"
    @close="emit('close')"
  >
    <form id="kyc-verify-form" autocomplete="off" class="flex flex-col gap-4" @submit.prevent="handleVerify">
      <div class="flex items-center gap-2 text-xs font-medium text-primary-strong">
        <ShieldCheck class="size-4 shrink-0" aria-hidden="true" />
        <span>Pastikan 16 digit NIK sesuai dengan KTP pasien.</span>
      </div>

      <BaseField id="kyc-nik" v-slot="field" label="NIK (16 Digit)" required :error="kycError">
        <BaseInput
          v-bind="field"
          v-model="nik"
          maxlength="16"
          class="font-mono"
          placeholder="Contoh: 3471011205860001"
          @input="kycError = ''"
        />
      </BaseField>

      <BaseField id="kyc-name" v-slot="field" label="Nama Lengkap Sesuai KTP (Opsional)">
        <BaseInput v-bind="field" v-model="patientName" placeholder="Nama lengkap pasien" />
      </BaseField>

      <BaseAlert v-if="verificationResult" tone="info">
        <div class="flex flex-col gap-1.5">
          <div class="flex items-center gap-1.5 font-semibold">
            <Check class="size-4" aria-hidden="true" />
            <span>Terverifikasi SatuSehat KYC</span>
          </div>
          <dl class="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1 text-xs">
            <dt class="text-fg-muted">No. IHS:</dt>
            <dd class="font-mono font-semibold">{{ verificationResult.ihs_number }}</dd>
            <dt class="text-fg-muted">NIK:</dt>
            <dd class="font-mono">{{ verificationResult.nik }}</dd>
            <dt class="text-fg-muted">Waktu:</dt>
            <dd>{{ verificationResult.verified_at }}</dd>
          </dl>
        </div>
      </BaseAlert>
    </form>

    <template #footer>
      <BaseButton variant="secondary" :disabled="isVerifying" @click="emit('close')">
        Tutup
      </BaseButton>
      <BaseButton type="submit" form="kyc-verify-form" variant="primary" :loading="isVerifying">
        {{ isVerifying ? 'Memverifikasi...' : 'Verifikasi KYC' }}
      </BaseButton>
    </template>
  </BaseModal>
</template>
