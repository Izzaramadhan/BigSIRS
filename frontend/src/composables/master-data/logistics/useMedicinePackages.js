import { medicinePackagesService } from '@/services/master-data/medicinePackages.service'
import { useSortableCrudResource } from './useSortableCrudResource'

/**
 * Composable Master Data Paket Obat berbasis useCrudResource.
 */
export function useMedicinePackages() {
  return useSortableCrudResource(medicinePackagesService, {
    label: 'paket obat',
    sort: {
      column: 'name',
      direction: 'asc',
    },
  })
}
