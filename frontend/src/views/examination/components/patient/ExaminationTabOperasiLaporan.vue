<script setup>
import { computed } from 'vue'
import { Save } from 'lucide-vue-next'
import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseBadge from '@/components/ui/BaseBadge.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseField from '@/components/ui/BaseField.vue'
import BaseTextarea from '@/components/ui/BaseTextarea.vue'
import { hasUnsavedSurgeryReportDraft } from './surgeryReport.helpers'

const props = defineProps({
  surgeries: {
    type: Object,
    required: true,
  },
  canSave: {
    type: Boolean,
    default: false,
  },
  saving: {
    type: Boolean,
    default: false,
  },
  disabled: {
    type: Boolean,
    default: false,
  },
  persisted: {
    type: Boolean,
    default: false,
  },
  savedFindings: {
    type: String,
    default: '',
  },
  saveError: {
    type: String,
    default: '',
  },
})

const emit = defineEmits(['save-surgery-report', 'update:findings'])

const isDraft = computed(() => {
  if (!props.canSave) return true
  return hasUnsavedSurgeryReportDraft(props.surgeries?.report, props.savedFindings, props.persisted)
})

const statusLabel = computed(() => {
  if (!props.canSave) return 'Draf Sementara'
  if (props.persisted && !isDraft.value) return 'Tersimpan di Server'
  if (props.persisted && isDraft.value) return 'Draf Sementara (Belum Disimpan)'
  return 'Draf Sementara'
})
</script>

<template>
  <section class="overflow-hidden rounded-xl border border-line bg-surface">
    <header class="flex flex-wrap items-center justify-between gap-2 border-b border-line bg-canvas px-5 py-3">
      <h3 class="text-sm font-bold tracking-wide text-fg">LAPORAN OPERASI</h3>
      <BaseBadge :tone="canSave && persisted && !isDraft ? 'success' : 'warning'" role="status">
        {{ statusLabel }}
      </BaseBadge>
    </header>

    <div class="space-y-4 p-5">
      <BaseAlert v-if="!canSave" tone="warning">
        API penyimpanan Laporan Operasi ke server belum tersedia. Catatan hanya bersifat draf sementara dan belum tersimpan permanen jika halaman dimuat ulang.
      </BaseAlert>
      <BaseAlert v-else-if="saveError" tone="danger">{{ saveError }}</BaseAlert>

      <BaseField id="laporan-operasi-text" v-slot="field" label="Ringkasan Laporan Tindakan Operasi">
        <BaseTextarea
          v-bind="field"
          :rows="8"
          :disabled="saving || disabled"
          :model-value="surgeries?.report?.findings ?? ''"
          placeholder="Tuliskan ringkasan laporan tindakan operasi, prosedur, dan temuan klinis..."
          @update:model-value="emit('update:findings', $event)"
        />
      </BaseField>

      <div class="flex justify-center">
        <BaseButton
          variant="primary"
          :disabled="!canSave || saving || disabled"
          :loading="saving"
          :title="!canSave ? 'API simpan Laporan Operasi ke server belum tersedia' : 'Simpan Laporan Operasi ke server'"
          @click="emit('save-surgery-report')"
        >
          <Save class="size-4" aria-hidden="true" />
          <span>Simpan</span>
        </BaseButton>
      </div>
    </div>
  </section>
</template>
