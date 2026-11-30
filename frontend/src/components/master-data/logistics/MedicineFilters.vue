<script setup>
import { onMounted, ref, watch } from 'vue'
import BaseSearchToolbar from '@/components/ui/BaseSearchToolbar.vue'
import { fieldControlClass } from '@/components/ui/fieldControlClass'
import { useDebouncedRef } from '@/composables/core/useDebouncedRef'
import lookupService from '@/services/core/lookup.service'

const props = defineProps({
  search: {
    type: String,
    default: '',
  },
  categoryId: {
    type: [String, Number],
    default: '',
  },
  classificationId: {
    type: [String, Number],
    default: '',
  },
  categories: {
    type: Array,
    default: () => [],
  },
  classifications: {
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
  'update:categoryId',
  'update:classificationId',
  'refresh',
])

const term = ref(props.search)
const debouncedTerm = useDebouncedRef(term, 400)
const loadedCategories = ref([])
const loadedClassifications = ref([])

watch(debouncedTerm, (value) => {
  const normalized = value.trim()
  if (normalized !== props.search) emit('update:search', normalized)
})

watch(
  () => props.search,
  (value) => {
    if (term.value.trim() !== value) term.value = value
  },
)

onMounted(async () => {
  const needsCategories = props.categories.length === 0
  const needsClassifications = props.classifications.length === 0
  if (!needsCategories && !needsClassifications) return

  const [catResult, clsResult] = await Promise.allSettled([
    needsCategories ? lookupService.getMedicineCategories() : Promise.resolve(props.categories),
    needsClassifications
      ? lookupService.getMedicineClassifications()
      : Promise.resolve(props.classifications),
  ])

  if (needsCategories && catResult.status === 'fulfilled') {
    loadedCategories.value = Array.isArray(catResult.value) ? catResult.value : []
  }
  if (needsClassifications && clsResult.status === 'fulfilled') {
    loadedClassifications.value = Array.isArray(clsResult.value) ? clsResult.value : []
  }
})
</script>

<template>
  <BaseSearchToolbar
    v-model="term"
    label="Cari obat"
    placeholder="Cari kode, nama, atau KFA obat…"
    :loading="loading"
    @refresh="emit('refresh')"
  >
    <template #filters>
      <select
        :value="String(categoryId ?? '')"
        aria-label="Filter kategori"
        :disabled="loading"
        :class="[fieldControlClass(), 'w-full min-w-0 sm:w-44']"
        @change="emit('update:categoryId', $event.target.value)"
      >
        <option value="">Semua Kategori</option>
        <option
          v-for="cat in categories.length ? categories : loadedCategories"
          :key="cat.id"
          :value="String(cat.id)"
        >
          {{ cat.name }}
        </option>
      </select>

      <select
        :value="String(classificationId ?? '')"
        aria-label="Filter klasifikasi"
        :disabled="loading"
        :class="[fieldControlClass(), 'w-full min-w-0 sm:w-44']"
        @change="emit('update:classificationId', $event.target.value)"
      >
        <option value="">Semua Klasifikasi</option>
        <option
          v-for="cls in classifications.length ? classifications : loadedClassifications"
          :key="cls.id"
          :value="String(cls.id)"
        >
          {{ cls.name }}
        </option>
      </select>
    </template>
  </BaseSearchToolbar>
</template>
