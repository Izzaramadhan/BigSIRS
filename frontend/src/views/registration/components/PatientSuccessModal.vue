<script setup>
import { CircleCheck, FileText, Plus } from 'lucide-vue-next'
import BaseBadge from '@/components/ui/BaseBadge.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseModal from '@/components/ui/BaseModal.vue'
import { formatGuarantorLabel } from '@/composables/registration/patient.helpers'

defineProps({
  open: {
    type: Boolean,
    required: true,
  },
  patient: {
    type: Object,
    default: () => null,
  },
})

const emit = defineEmits(['close', 'go-admission', 'register-another', 'go-search'])
</script>

<template>
  <BaseModal
    :open="open"
    title="Pendaftaran Pasien Berhasil!"
    description="Data rekam medis baru telah tercatat dalam sistem"
    size="md"
    @close="emit('close')"
  >
    <div v-if="patient" class="flex flex-col gap-4">
      <div class="flex items-center justify-between gap-3 rounded-xl bg-primary-subtle px-4 py-3 text-primary-strong">
        <div class="flex items-center gap-2 text-xs font-semibold">
          <CircleCheck class="size-5 shrink-0" aria-hidden="true" />
          <span>Nomor Rekam Medis (No. RM)</span>
        </div>
        <span class="font-mono text-lg font-bold">{{ patient.medical_record_number }}</span>
      </div>

      <dl class="grid grid-cols-1 gap-3 rounded-xl border border-line bg-canvas p-4 text-sm sm:grid-cols-2">
        <div>
          <dt class="text-xs text-fg-muted">Nama Pasien:</dt>
          <dd class="mt-0.5 font-semibold text-fg">{{ patient.name }}</dd>
        </div>
        <div>
          <dt class="text-xs text-fg-muted">NIK:</dt>
          <dd class="mt-0.5 font-mono text-fg">{{ patient.nik }}</dd>
        </div>
        <div>
          <dt class="text-xs text-fg-muted">Jenis Kelamin:</dt>
          <dd class="mt-0.5 text-fg">
            {{ patient.gender === 'L' ? 'Laki-Laki' : 'Perempuan' }}
          </dd>
        </div>
        <div>
          <dt class="text-xs text-fg-muted">Jaminan:</dt>
          <dd class="mt-1">
            <BaseBadge tone="primary">
              {{ patient.guarantor ? formatGuarantorLabel(patient.guarantor) : '—' }}
            </BaseBadge>
          </dd>
        </div>
        <div class="sm:col-span-2">
          <dt class="text-xs text-fg-muted">Alamat:</dt>
          <dd class="mt-0.5 text-fg">{{ patient.address }}</dd>
        </div>
      </dl>
    </div>

    <template #footer>
      <BaseButton variant="secondary" @click="emit('go-search')">
        Kembali ke Pencarian Pasien
      </BaseButton>
      <BaseButton variant="secondary" @click="emit('register-another')">
        <template #icon><Plus class="size-4" aria-hidden="true" /></template>
        Daftarkan Pasien Baru Lainnya
      </BaseButton>
      <BaseButton variant="primary" @click="emit('go-admission')">
        <template #icon><FileText class="size-4" aria-hidden="true" /></template>
        Lanjut ke Admisi Rawat Jalan
      </BaseButton>
    </template>
  </BaseModal>
</template>
