import { medicineUnitsService } from '@/services/master-data/medicineUnits.service'
import { useSortableCrudResource } from './useSortableCrudResource'

/**
 * Composable Master Data Satuan Obat berbasis useCrudResource.
 */
export function useMedicineUnits() {
  return useSortableCrudResource(medicineUnitsService, {
    label: 'satuan obat',
    sort: {
      column: 'name',
      direction: 'asc',
    },
  })
}
