<script setup>
import { Users } from 'lucide-vue-next'
import BaseField from '@/components/ui/BaseField.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseTextarea from '@/components/ui/BaseTextarea.vue'
import { fieldControlClass } from '@/components/ui/fieldControlClass'
import { EMERGENCY_RELATIONSHIP_OPTIONS } from '@/composables/registration/patient.helpers'

const props = defineProps({
  emergencyContact: {
    type: Object,
    required: true,
  },
  errors: {
    type: Object,
    default: () => ({}),
  },
  relationshipMode: {
    type: String,
    default: 'select',
    validator: (v) => ['select', 'text'].includes(v),
  },
  disabled: {
    type: Boolean,
    default: false,
  },
})

const emit = defineEmits(['update-emergency-field'])

function updateContact(fieldKey, value) {
  emit('update-emergency-field', fieldKey, value)
}
</script>

<template>
  <section class="rounded-xl border border-line bg-canvas p-4">
    <div class="mb-4 flex items-center gap-2.5">
      <div
        class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-primary-subtle text-primary-strong"
        aria-hidden="true"
      >
        <Users class="size-4" />
      </div>
      <div>
        <h4 class="text-sm font-semibold text-fg">Keluarga Terdekat</h4>
        <p class="text-xs text-fg-muted">Kontak penanggung jawab atau keluarga darurat pasien</p>
      </div>
    </div>

    <div class="flex flex-col gap-3">
      <BaseField
        id="emergency_name"
        v-slot="field"
        label="Nama Keluarga Terdekat"
        :error="errors.emergency_contact_name"
      >
        <BaseInput
          v-bind="field"
          :model-value="emergencyContact.name"
          placeholder="Nama Keluarga Terdekat"
          :disabled="disabled"
          @update:model-value="updateContact('name', $event)"
        />
      </BaseField>

      <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
        <BaseField
          id="emergency_relation"
          v-slot="field"
          label="Hubungan Keluarga"
          :error="errors.emergency_contact_relationship"
        >
          <select
            v-if="props.relationshipMode === 'select'"
            :id="field.id"
            :value="emergencyContact.relationship"
            :disabled="disabled"
            :aria-invalid="field.invalid || undefined"
            :aria-describedby="field['aria-describedby']"
            :aria-labelledby="field['aria-labelledby']"
            :class="fieldControlClass({ invalid: field.invalid })"
            @change="updateContact('relationship', $event.target.value)"
          >
            <option value="">-- silahkan pilih --</option>
            <option v-for="rel in EMERGENCY_RELATIONSHIP_OPTIONS" :key="rel" :value="rel">
              {{ rel }}
            </option>
          </select>
          <BaseInput
            v-else
            v-bind="field"
            :model-value="emergencyContact.relationship"
            placeholder="Hubungan Keluarga Terdekat"
            :disabled="disabled"
            @update:model-value="updateContact('relationship', $event)"
          />
        </BaseField>

        <BaseField
          id="emergency_phone"
          v-slot="field"
          label="No. HP Keluarga Terdekat"
          :error="errors.emergency_contact_phone"
        >
          <BaseInput
            v-bind="field"
            :model-value="emergencyContact.phone"
            placeholder="No. HP Keluarga Terdekat"
            :disabled="disabled"
            @update:model-value="updateContact('phone', $event)"
          />
        </BaseField>
      </div>

      <BaseField
        id="emergency_address"
        v-slot="field"
        label="Alamat Keluarga Terdekat"
        :error="errors.emergency_contact_address"
      >
        <BaseTextarea
          v-bind="field"
          :model-value="emergencyContact.address"
          :rows="2"
          placeholder="Alamat Keluarga Terdekat"
          :disabled="disabled"
          @update:model-value="updateContact('address', $event)"
        />
      </BaseField>
    </div>
  </section>
</template>
