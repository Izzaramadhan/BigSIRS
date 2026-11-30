<script setup>
import LogisticsSearchFilter from './LogisticsSearchFilter.vue'

defineProps({
  search: {
    type: String,
    default: '',
  },
  loading: {
    type: Boolean,
    default: false,
  },
})

const emit = defineEmits(['update:search', 'refresh'])
</script>

<template>
  <LogisticsSearchFilter
    :search="search"
    :loading="loading"
    label="Cari jalur masuk obat"
    placeholder="Cari nama atau objek jalur masuk obat…"
    @update:search="emit('update:search', $event)"
    @refresh="emit('refresh')"
  />
</template>
