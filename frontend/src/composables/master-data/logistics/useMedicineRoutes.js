import { medicineRoutesService } from '@/services/master-data/medicineRoutes.service'
import { useSortableCrudResource } from './useSortableCrudResource'

/**
 * Composable Master Data Jalur Masuk Obat (Rute) berbasis useCrudResource.
 */
export function useMedicineRoutes() {
  return useSortableCrudResource(medicineRoutesService, {
    label: 'jalur masuk obat',
    sort: {
      column: 'name',
      direction: 'asc',
    },
  })
}
