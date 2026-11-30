import { reactive } from 'vue'
import { useCrudResource } from '@/composables/core/useCrudResource'
import { medicinesService } from '@/services/master-data/medicines.service'

/**
 * Composable modul Master Data Obat berbasis useCrudResource.
 * Mendukung pencarian, filter kategori & klasifikasi, pengurutan kode/nama, dan paginasi.
 */
export function useMedicines() {
  const sort = reactive({
    column: 'name',
    direction: 'asc',
  })

  const crud = useCrudResource(medicinesService, {
    label: 'obat',
    sort,
    filters: {
      category_id: '',
      classification_id: '',
    },
  })

  function setSort(column) {
    if (sort.column === column) {
      sort.direction = sort.direction === 'asc' ? 'desc' : 'asc'
    } else {
      sort.column = column
      sort.direction = 'asc'
    }
    crud.meta.page = 1
    return crud.fetchItems()
  }

  function resetFilters() {
    return crud.setFilters({
      search: '',
      category_id: '',
      classification_id: '',
    })
  }

  return {
    ...crud,
    sort,
    setSort,
    resetFilters,
  }
}
