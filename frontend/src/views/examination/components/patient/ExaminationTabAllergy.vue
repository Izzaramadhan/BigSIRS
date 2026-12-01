<script setup>
import { ref, watch } from 'vue'
import { Save } from 'lucide-vue-next'
import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseField from '@/components/ui/BaseField.vue'
import BaseTextarea from '@/components/ui/BaseTextarea.vue'

const props = defineProps({
  allergyNote: {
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

const emit = defineEmits(['save-allergy'])

const draftNote = ref(props.allergyNote)

watch(
  () => props.allergyNote,
  (val) => {
    draftNote.value = val || ''
  },
)

function handleSave() {
  if (props.disabled || props.saving) return
  emit('save-allergy', String(draftNote.value || '').trim())
}
</script>

<template>
  <form class="space-y-4 rounded-xl border border-line bg-surface p-5" @submit.prevent="handleSave">
    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-line pb-3">
      <h3 class="text-base font-bold text-fg">Catatan Alergi Pasien</h3>
      <span class="text-xs text-fg-muted">Peringatan klinis obat, makanan, dan reaksi alergi</span>
    </div>

    <BaseAlert v-if="String(draftNote || '').trim()" tone="danger">
      <span>Pasien memiliki catatan alergi aktif: <strong>{{ draftNote }}</strong></span>
    </BaseAlert>
    <BaseAlert v-else tone="info">
      <span>Belum ada catatan alergi tersimpan. Kosongkan atau isi jika ditemukan riwayat alergi.</span>
    </BaseAlert>

    <BaseField id="allergy-note-input" v-slot="field" label="Alergi / Reaksi Klinis">
      <BaseTextarea
        v-bind="field"
        v-model="draftNote"
        :rows="4"
        :disabled="disabled || saving"
        placeholder="Contoh: Alergi Amoksisilin (ruam), seafood..."
      />
    </BaseField>

    <div class="flex justify-end">
      <BaseButton type="button" variant="primary" :loading="saving" :disabled="disabled" @click="handleSave">
        <Save class="size-4" aria-hidden="true" />
        <span>Simpan Alergi</span>
      </BaseButton>
    </div>
  </form>
</template>
