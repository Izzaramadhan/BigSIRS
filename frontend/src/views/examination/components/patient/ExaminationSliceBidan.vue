<script setup>
import { computed } from 'vue'
import { Save } from 'lucide-vue-next'
import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseBadge from '@/components/ui/BaseBadge.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseField from '@/components/ui/BaseField.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseTextarea from '@/components/ui/BaseTextarea.vue'
import { fieldControlClass } from '@/components/ui/fieldControlClass'
import BidanAnamnesisSection from './BidanAnamnesisSection.vue'
import BidanObstetricSection from './BidanObstetricSection.vue'

const props = defineProps({
  bidan: {
    type: Object,
    required: true,
  },
  midwives: {
    type: Array,
    default: () => [],
  },
  physicalHistory: {
    type: Array,
    default: () => [],
  },
  canSave: {
    type: Boolean,
    default: false,
  },
  persisted: {
    type: Boolean,
    default: false,
  },
  saveError: {
    type: String,
    default: '',
  },
  saving: {
    type: Boolean,
    default: false,
  },
  disabled: {
    type: Boolean,
    default: false,
  },
})

const emit = defineEmits(['update-clinical', 'save'])

const statusLabel = computed(() => {
  if (!props.canSave) return 'Draf Sementara'
  return props.persisted ? 'Tersimpan di Server' : 'Draf Sementara'
})

function handleSave() {
  if (!props.canSave || props.disabled || props.saving) return
  emit('save')
}

function updateBidanField({ key, value }) {
  emit('update-clinical', { section: 'bidan', patch: { [key]: value } })
}

function syncPregnancyDatesFromHpht(hphtStr) {
  const sourceHpht = hphtStr || props.bidan.hpht
  if (!sourceHpht) return
  const hphtDate = new Date(`${sourceHpht}T00:00:00`)
  if (Number.isNaN(hphtDate.getTime())) return

  const hplDate = new Date(hphtDate)
  hplDate.setDate(hplDate.getDate() + 280)
  const patch = { hpl: hplDate.toISOString().split('T')[0] }

  const refStr = props.bidan.date || new Date().toISOString().split('T')[0]
  const refDate = new Date(`${refStr}T00:00:00`)
  const diffDays = Math.floor((refDate - hphtDate) / (1000 * 60 * 60 * 24))
  if (diffDays >= 0) {
    patch.gestational_weeks = String(Math.floor(diffDays / 7))
    patch.gestational_days = String(diffDays % 7)
  }

  emit('update-clinical', { section: 'bidan', patch })
}
</script>

<template>
  <form class="space-y-5" @submit.prevent="handleSave">
    <section class="overflow-hidden rounded-xl border border-line bg-surface">
      <header class="flex flex-wrap items-center justify-between gap-2 border-b border-line bg-canvas px-5 py-3">
        <div class="flex flex-wrap items-center gap-2">
          <h3 class="text-sm font-bold tracking-wide text-fg">ASESMEN AWAL PASIEN RAWAT JALAN OLEH BIDAN</h3>
          <BaseBadge tone="primary">Kebidanan &amp; Obstetri</BaseBadge>
        </div>
        <BaseBadge :tone="canSave && persisted ? 'success' : 'warning'" role="status">
          {{ statusLabel }}
        </BaseBadge>
      </header>

      <div class="space-y-4 p-5">
        <BaseAlert v-if="!canSave" tone="warning">
          API penyimpanan Asesmen Awal Bidan ke server belum tersedia. Isian hanya bersifat draf sementara dan belum tersimpan permanen jika halaman dimuat ulang.
        </BaseAlert>
        <BaseAlert v-else-if="saveError" tone="danger">{{ saveError }}</BaseAlert>
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:max-w-lg">
          <BaseField id="bidan-date" v-slot="field" label="Tanggal">
            <BaseInput
              v-bind="field"
              type="date"
              :model-value="bidan.date"
              @update:model-value="(val) => { updateBidanField({ key: 'date', value: val }); syncPregnancyDatesFromHpht() }"
            />
          </BaseField>
          <BaseField id="bidan-time" v-slot="field" label="Jam">
            <BaseInput
              v-bind="field"
              type="time"
              :model-value="bidan.time"
              @update:model-value="(val) => updateBidanField({ key: 'time', value: val })"
            />
          </BaseField>
        </div>

        <BaseField id="bidan-chief-complaint" v-slot="field" label="Keluhan Utama">
          <BaseTextarea
            v-bind="field"
            :rows="2"
            :model-value="bidan.chief_complaint"
            placeholder="Tuliskan keluhan utama pasien..."
            @update:model-value="(val) => updateBidanField({ key: 'chief_complaint', value: val })"
          />
        </BaseField>
      </div>
    </section>

    <BidanAnamnesisSection :bidan="bidan" @update-field="updateBidanField" />

    <BidanObstetricSection
      :bidan="bidan"
      :physical-history="physicalHistory"
      @update-field="updateBidanField"
      @hpht-change="syncPregnancyDatesFromHpht"
    />

    <section class="overflow-hidden rounded-xl border border-line bg-surface">
      <header class="border-b border-line bg-canvas px-5 py-3">
        <h3 class="text-sm font-bold tracking-wide text-fg">BIDAN PENANGGUNG JAWAB</h3>
      </header>

      <div class="p-5 sm:max-w-md">
        <label for="bidan-midwife" class="mb-1.5 block text-sm font-medium text-fg">Bidan</label>
        <select
          id="bidan-midwife"
          :value="bidan.midwife"
          :class="fieldControlClass()"
          @change="updateBidanField({ key: 'midwife', value: $event.target.value })"
        >
          <option value="">== Pilih Bidan ==</option>
          <option v-for="mw in midwives" :key="mw" :value="mw">{{ mw }}</option>
        </select>
      </div>
    </section>

    <div class="flex justify-center">
      <BaseButton
        type="button"
        variant="primary"
        :loading="saving"
        :disabled="!canSave || disabled"
        :title="!canSave ? 'API simpan Asesmen Awal Bidan ke server belum tersedia' : 'Simpan Asesmen Awal Bidan ke server'"
        @click="handleSave"
      >
        <Save class="size-4" aria-hidden="true" />
        <span>Simpan Asesmen Bidan</span>
      </BaseButton>
    </div>
  </form>
</template>
