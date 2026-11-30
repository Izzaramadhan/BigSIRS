import { reactive } from 'vue'
import { useCrudResource } from '@/composables/core/useCrudResource'

/**
 * Pembungkus standar useCrudResource untuk modul master data logistik
 * dengan state pengurutan kolom (sort + direction) dan reset filter.
 *
 * @param {ReturnType<import('@/services/core/createResourceService').createResourceService>} service
 * @param {object} options
 * @param {string} options.label
 * @param {{ column: string, direction: 'asc'|'desc' }} [options.sort]
 * @param {Record<string, unknown>} [options.filters]
 * @param {number} [options.perPage]
 */
export function useSortableCrudResource(service, options = {}) {
  const {
    label = 'data',
    perPage = 10,
    sort: initialSort = { column: 'name', direction: 'asc' },
    filters: initialFilters = {},
  } = options

  const sort = reactive({
    column: initialSort.column,
    direction: initialSort.direction,
  })

  const crud = useCrudResource(service, {
    label,
    perPage,
    sort,
    filters: initialFilters,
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
    const cleanFilters = { search: '' }
    for (const [key, defaultValue] of Object.entries(initialFilters)) {
      cleanFilters[key] = defaultValue
    }
    return crud.setFilters(cleanFilters)
  }

  return {
    ...crud,
    sort,
    setSort,
    resetFilters,
  }
}
