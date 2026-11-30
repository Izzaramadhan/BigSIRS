<script setup>
import ProcedureSearchToolbar from '@/components/master-data/procedures/ProcedureSearchToolbar.vue'
defineProps({
  filters: { type: Object, required: true },
  loading: { type: Boolean, default: false },
})
const emit = defineEmits(['filter', 'refresh'])
</script>

<template>
  <ProcedureSearchToolbar :search="filters.search || ''" :loading="loading"
    placeholder="Cari nama atau deskripsi kategori..." @filter="emit('filter', $event)" @refresh="emit('refresh')" />
</template>
