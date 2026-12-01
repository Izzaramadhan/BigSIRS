<script setup>
import { onBeforeUnmount, ref } from 'vue'
import { Search, ShieldCheck, Users } from 'lucide-vue-next'
import BaseBadge from '@/components/ui/BaseBadge.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseField from '@/components/ui/BaseField.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import { ADMISSION_SATUSEHAT_CONSENT_OPTIONS } from '@/composables/admission/admission.helpers'

defineProps({
  form: {
    type: Object,
    required: true,
  },
  errors: {
    type: Object,
    default: () => ({}),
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

const emit = defineEmits(['update-field'])

const duKoasQuery = ref('')
const isSearchingDuKoas = ref(false)
let duKoasTimer = null

onBeforeUnmount(() => {
  clearTimeout(duKoasTimer)
})

function handleDuKoasSearch() {
  const code = duKoasQuery.value.trim()
  if (!code) return
  isSearchingDuKoas.value = true
  clearTimeout(duKoasTimer)
  duKoasTimer = setTimeout(() => {
    emit('update-field', 'kode_booking', code)
    isSearchingDuKoas.value = false
  }, 300)
}
</script>

<template>
  <div class="flex flex-col gap-5">
    <section class="overflow-hidden rounded-xl border border-line bg-surface">
      <header class="flex items-center gap-3 border-b border-line px-5 py-4">
        <div
          class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-primary-subtle text-primary-strong"
          aria-hidden="true"
        >
          <Users class="size-5" />
        </div>
        <div>
          <h2 class="text-base font-bold text-fg">Data Keluarga Terdekat Pasien</h2>
          <p class="text-xs text-fg-muted">
            Kontak penanggung jawab / keluarga terdekat untuk kebutuhan darurat atau administrasi
          </p>
        </div>
      </header>

      <div class="grid grid-cols-1 gap-4 p-5 md:grid-cols-2">
        <BaseField
          :id="`${idPrefix}-family-name`"
          v-slot="field"
          label="Nama Keluarga / Penanggung Jawab"
          :error="errors.family_name"
        >
          <BaseInput
            v-bind="field"
            :model-value="form.family_name"
            :disabled="disabled"
            placeholder="Nama lengkap keluarga terdekat"
            @update:model-value="emit('update-field', 'family_name', $event)"
          />
        </BaseField>

        <BaseField
          :id="`${idPrefix}-family-relationship`"
          v-slot="field"
          label="Hubungan dengan Pasien"
          :error="errors.family_relationship"
        >
          <BaseInput
            v-bind="field"
            :model-value="form.family_relationship"
            :disabled="disabled"
            placeholder="Contoh: Orang Tua / Suami / Istri / Anak"
            @update:model-value="emit('update-field', 'family_relationship', $event)"
          />
        </BaseField>

        <BaseField
          :id="`${idPrefix}-family-phone`"
          v-slot="field"
          label="No. HP / Telepon Keluarga"
          :error="errors.family_phone"
        >
          <BaseInput
            v-bind="field"
            :model-value="form.family_phone"
            :disabled="disabled"
            placeholder="Nomor telepon yang dapat dihubungi"
            @update:model-value="emit('update-field', 'family_phone', $event)"
          />
        </BaseField>

        <BaseField
          :id="`${idPrefix}-family-address`"
          v-slot="field"
          label="Alamat Keluarga"
          :error="errors.family_address"
        >
          <BaseInput
            v-bind="field"
            :model-value="form.family_address"
            :disabled="disabled"
            placeholder="Alamat tempat tinggal keluarga"
            @update:model-value="emit('update-field', 'family_address', $event)"
          />
        </BaseField>
      </div>
    </section>

    <section class="overflow-hidden rounded-xl border border-line bg-surface">
      <header class="flex items-center gap-3 border-b border-line px-5 py-4">
        <div
          class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-primary-subtle text-primary-strong"
          aria-hidden="true"
        >
          <ShieldCheck class="size-5" />
        </div>
        <div>
          <h2 class="text-base font-bold text-fg">Integrasi SATUSEHAT &amp; DU KOAS</h2>
          <p class="text-xs text-fg-muted">
            Persetujuan akses rekam medis elektronik SATUSEHAT serta referensi kode booking antrean
          </p>
        </div>
      </header>

      <div class="flex flex-col gap-5 p-5">
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
          <div class="flex items-center justify-between rounded-lg border border-line bg-canvas px-4 py-3 text-sm">
            <span class="font-medium text-fg">Platform SATUSEHAT (Kemenkes)</span>
            <BaseBadge tone="neutral">Belum Terkonfigurasi</BaseBadge>
          </div>

          <div class="flex items-center justify-between rounded-lg border border-line bg-canvas px-4 py-3 text-sm">
            <span class="font-medium text-fg">Booking DU KOAS</span>
            <BaseBadge tone="neutral">Tidak Aktif</BaseBadge>
          </div>
        </div>

        <fieldset class="flex flex-col gap-2">
          <legend class="text-sm font-medium text-fg">
            Persetujuan Akses Data SATUSEHAT Pasien
          </legend>
          <div class="flex flex-col gap-2 sm:flex-row sm:flex-wrap sm:gap-5">
            <label
              v-for="opt in ADMISSION_SATUSEHAT_CONSENT_OPTIONS"
              :key="opt.value"
              class="flex cursor-pointer items-center gap-2 text-sm text-fg"
            >
              <input
                type="radio"
                name="satusehat_consent"
                :value="opt.value"
                :checked="form.satusehat_consent === opt.value"
                :disabled="disabled"
                @change="emit('update-field', 'satusehat_consent', opt.value)"
              />
              <span>{{ opt.label }}</span>
            </label>
          </div>
        </fieldset>

        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
          <BaseField id="dukoas-search" v-slot="field" label="Cari Kode Booking DU KOAS">
            <div class="flex items-center gap-2">
              <BaseInput
                v-bind="field"
                v-model="duKoasQuery"
                :disabled="disabled"
                placeholder="Masukkan kode booking antrean..."
              />
              <BaseButton
                variant="secondary"
                class="btn-action-cari"
                :loading="isSearchingDuKoas"
                :disabled="disabled"
                @click="handleDuKoasSearch"
              >
                <template #icon><Search class="size-4" aria-hidden="true" /></template>
                Cari
              </BaseButton>
            </div>
          </BaseField>

          <BaseField
            id="dukoas-booking-code"
            v-slot="field"
            label="Kode Booking Terpasang"
            :error="errors.kode_booking"
          >
            <BaseInput
              v-bind="field"
              :model-value="form.kode_booking"
              :disabled="disabled"
              placeholder="Kode booking (jika ada)"
              @update:model-value="emit('update-field', 'kode_booking', $event)"
            />
          </BaseField>
        </div>
      </div>
    </section>
  </div>
</template>
