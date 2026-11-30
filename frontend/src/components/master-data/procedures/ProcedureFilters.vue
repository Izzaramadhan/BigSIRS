<script setup>
import { Download } from 'lucide-vue-next';
import BaseButton from '@/components/ui/BaseButton.vue';
import { fieldControlClass } from '@/components/ui/fieldControlClass';
import ProcedureSearchToolbar from '@/components/master-data/procedures/ProcedureSearchToolbar.vue';

defineProps({
  filters: {
    type: Object,
    required: true
  },
  loading: {
    type: Boolean,
    default: false
  },
  categories: {
    type: Array,
    default: () => []
  },
  categoriesLoading: {
    type: Boolean,
    default: false
  },
  tariffTypes: {
    type: Array,
    default: () => []
  },
  tariffTypesLoading: {
    type: Boolean,
    default: false
  },
  exporting: {
    type: Boolean,
    default: false
  }
});

const emit = defineEmits(['filter', 'refresh', 'export']);

</script>

<template>
  <ProcedureSearchToolbar :search="filters.search || ''" placeholder="Cari nama, kode atau ICD-9..."
    :loading="loading || categoriesLoading || tariffTypesLoading" :refresh-disabled="exporting"
    @filter="emit('filter', $event)" @refresh="emit('refresh')">
    <template #before-refresh>
      <div class="w-48 max-w-full">
        <select 
                :value="filters.category_id || ''" 
                @change="emit('filter', { 
                  key: 'category_id', 
                  value: $event.target.value ? Number($event.target.value) : '' 
                })"
                :class="fieldControlClass()"
                :disabled="loading || categoriesLoading || exporting"
                aria-label="Filter Kategori Tindakan"
              >
                <option value="">{{ categoriesLoading ? 'Memuat kategori...' : 'Semua Kategori' }}</option>
                <option 
                  v-for="cat in categories" 
                  :key="cat.value ?? cat.id" 
                  :value="cat.value ?? cat.id"
                >
                  {{ cat.label ?? cat.name }}
                </option>
              </select>
      </div>
      <div class="w-48 max-w-full">
        <select 
                :value="filters.tariff_type_id || ''" 
                @change="emit('filter', { 
                  key: 'tariff_type_id', 
                  value: $event.target.value ? Number($event.target.value) : '' 
                })"
                :class="fieldControlClass()"
                :disabled="loading || tariffTypesLoading || exporting"
                aria-label="Filter Jenis Tarif"
              >
                <option value="">{{ tariffTypesLoading ? 'Memuat jenis tarif...' : 'Semua Jenis Tarif' }}</option>
                <option 
                  v-for="tt in tariffTypes" 
                  :key="tt.value ?? tt.id" 
                  :value="tt.value ?? tt.id"
                >
                  {{ tt.label ?? tt.name }}
                </option>
              </select>
      </div>
    </template>
    <template #after-refresh>
      <BaseButton variant="secondary" :loading="exporting"
        :disabled="loading || categoriesLoading || tariffTypesLoading"
        title="Download data tindakan dalam format Excel" aria-label="Download data tindakan dalam format Excel" @click="emit('export')">
        <template #icon><Download class="size-4" aria-hidden="true" /></template>
        {{ exporting ? 'Mengunduh...' : 'Download Excel' }}
      </BaseButton>
    </template>
  </ProcedureSearchToolbar>
</template>
