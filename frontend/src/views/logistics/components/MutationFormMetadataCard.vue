<script setup>
import { Layers } from 'lucide-vue-next';
import BaseField from '@/components/ui/BaseField.vue';
import BaseInput from '@/components/ui/BaseInput.vue';
import BaseTextarea from '@/components/ui/BaseTextarea.vue';
import { fieldControlClass } from '@/components/ui/fieldControlClass';

defineProps({
  date: {
    type: String,
    default: ''
  },
  notes: {
    type: String,
    default: ''
  },
  sourceWarehouseId: {
    type: [Number, String],
    default: ''
  },
  targetWarehouseId: {
    type: [Number, String],
    default: ''
  },
  warehouses: {
    type: Array,
    default: () => []
  },
  fieldErrors: {
    type: Object,
    default: () => ({})
  },
  isSubmitting: {
    type: Boolean,
    default: false
  }
});

const emit = defineEmits([
  'update:date',
  'update:notes',
  'source-warehouse-change',
  'update:targetWarehouseId'
]);
</script>

<template>
  <section class="rounded-xl border border-line bg-surface">
    <header class="flex items-center gap-2 border-b border-line bg-canvas px-4 py-3">
      <Layers class="size-4 text-primary-strong" aria-hidden="true" />
      <h3 class="text-sm font-semibold text-fg">Data Mutasi</h3>
    </header>

    <div class="grid grid-cols-1 gap-4 p-4 md:grid-cols-2">
      <div class="flex flex-col gap-4">
        <BaseField
          id="form-mutation-date"
          v-slot="field"
          label="Tanggal Mutasi"
          required
          :error="fieldErrors.date"
        >
          <BaseInput
            v-bind="field"
            :model-value="date"
            type="datetime-local"
            :disabled="isSubmitting"
            @update:model-value="emit('update:date', $event)"
          />
        </BaseField>

        <BaseField
          id="form-notes"
          v-slot="field"
          label="Catatan"
          :error="fieldErrors.notes"
        >
          <BaseTextarea
            v-bind="field"
            :model-value="notes"
            :rows="3"
            placeholder="Masukkan catatan keperluan mutasi"
            :disabled="isSubmitting"
            @update:model-value="emit('update:notes', $event)"
          />
        </BaseField>
      </div>

      <div class="flex flex-col gap-4">
        <BaseField
          id="form-source-wh"
          v-slot="field"
          label="Gudang Asal"
          required
          :error="fieldErrors.sourceWarehouseId"
        >
          <select
            :id="field.id"
            :value="sourceWarehouseId"
            :disabled="isSubmitting"
            :aria-invalid="field.invalid || undefined"
            :aria-describedby="field['aria-describedby']"
            :aria-labelledby="field['aria-labelledby']"
            :class="fieldControlClass({ invalid: field.invalid })"
            @change="emit('source-warehouse-change', $event)"
          >
            <option value="" disabled>Pilih Gudang Asal</option>
            <option v-for="wh in warehouses" :key="wh.id" :value="wh.id">
              {{ wh.name }}
            </option>
          </select>
        </BaseField>

        <BaseField
          id="form-target-wh"
          v-slot="field"
          label="Gudang Tujuan"
          required
          :error="fieldErrors.targetWarehouseId"
        >
          <select
            :id="field.id"
            :value="targetWarehouseId"
            :disabled="isSubmitting"
            :aria-invalid="field.invalid || undefined"
            :aria-describedby="field['aria-describedby']"
            :aria-labelledby="field['aria-labelledby']"
            :class="fieldControlClass({ invalid: field.invalid })"
            @change="emit('update:targetWarehouseId', $event.target.value ? Number($event.target.value) : '')"
          >
            <option value="" disabled>Pilih Gudang Tujuan</option>
            <option
              v-for="wh in warehouses"
              :key="wh.id"
              :value="wh.id"
              :disabled="wh.id === Number(sourceWarehouseId)"
            >
              {{ wh.name }} {{ wh.id === Number(sourceWarehouseId) ? '(Gudang Asal)' : '' }}
            </option>
          </select>
        </BaseField>
      </div>
    </div>
  </section>
</template>
