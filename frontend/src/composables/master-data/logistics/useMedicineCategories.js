import { medicineCategoriesService } from '@/services/master-data/medicineCategories.service'
import { useSortableCrudResource } from './useSortableCrudResource'

/**
 * Composable Master Data Kategori Obat berbasis useCrudResource.
 */
export function useMedicineCategories() {
  return useSortableCrudResource(medicineCategoriesService, {
    label: 'kategori obat',
    sort: {
      column: 'name',
      direction: 'asc',
    },
  })
}
