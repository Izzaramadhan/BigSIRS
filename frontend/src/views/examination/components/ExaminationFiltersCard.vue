<script setup>
import { RotateCcw, Search } from 'lucide-vue-next'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseSearchInput from '@/components/ui/BaseSearchInput.vue'
import { fieldControlClass } from '@/components/ui/fieldControlClass'

defineProps({
  search: {
    type: String,
    default: '',
  },
  customStartDate: {
    type: String,
    default: '',
  },
  customEndDate: {
    type: String,
    default: '',
  },
  polyclinic: {
    type: String,
    default: 'Semua Poliklinik',
  },
  polyclinicOptions: {
    type: Array,
    default: () => [],
  },
  loading: {
    type: Boolean,
    default: false,
  },
})

const emit = defineEmits([
  'update:search',
  'update:customStartDate',
  'update:customEndDate',
  'update:polyclinic',
  'apply',
  'reset',
])
</script>

<template>
  <form
    class="grid grid-cols-1 gap-4 border-b border-line bg-canvas/50 px-5 py-4 md:grid-cols-2 lg:grid-cols-12"
    @submit.prevent="emit('apply')"
  >
    <div class="lg:col-span-4">
      <label for="exam-filter-search" class="mb-1.5 block text-xs font-semibold text-fg">
        Cari Pasien / No. RM / Antrian
      </label>
      <BaseSearchInput
        id="exam-filter-search"
        :model-value="search"
        label="Cari pasien, No. RM, atau No. Antrian"
        placeholder="Nama pasien, No. RM, atau A-001..."
        @update:model-value="emit('update:search', $event)"
      />
    </div>

    <div class="lg:col-span-4">
      <span class="mb-1.5 block text-xs font-semibold text-fg">Periode Kunjungan</span>
      <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
        <BaseInput
          id="exam-filter-start-date"
          type="date"
          aria-label="Tanggal mulai"
          :model-value="customStartDate"
          @update:model-value="emit('update:customStartDate', $event)"
        />
        <BaseInput
          id="exam-filter-end-date"
          type="date"
          aria-label="Tanggal selesai"
          :model-value="customEndDate"
          @update:model-value="emit('update:customEndDate', $event)"
        />
      </div>
    </div>

    <div class="lg:col-span-2">
      <label for="exam-filter-polyclinic" class="mb-1.5 block text-xs font-semibold text-fg">
        Klinik Tujuan
      </label>
      <select
        id="exam-filter-polyclinic"
        :value="polyclinic"
        aria-label="Filter Klinik Tujuan"
        :disabled="loading"
        :class="fieldControlClass()"
        @change="emit('update:polyclinic', $event.target.value)"
      >
        <option value="Semua Poliklinik">Semua Poliklinik</option>
        <option v-for="clinic in polyclinicOptions" :key="clinic" :value="clinic">
          {{ clinic }}
        </option>
      </select>
    </div>

    <div class="flex flex-wrap items-end gap-2 lg:col-span-2">
      <BaseButton type="submit" variant="primary" :loading="loading" class="flex-1 sm:flex-none">
        <Search class="size-4" aria-hidden="true" />
        <span>Tampilkan</span>
      </BaseButton>
      <BaseButton
        type="button"
        variant="secondary"
        :disabled="loading"
        aria-label="Reset filter"
        @click="emit('reset')"
      >
        <RotateCcw class="size-4" aria-hidden="true" />
        <span>Reset</span>
      </BaseButton>
    </div>
  </form>
</template>
