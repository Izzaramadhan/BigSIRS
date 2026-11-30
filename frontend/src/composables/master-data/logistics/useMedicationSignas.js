import { medicationSignasService } from '@/services/master-data/medicationSignas.service'
import { useSortableCrudResource } from './useSortableCrudResource'

/**
 * Composable Master Data Signa Obat berbasis useCrudResource.
 */
export function useMedicationSignas() {
  return useSortableCrudResource(medicationSignasService, {
    label: 'signa obat',
    sort: {
      column: 'name',
      direction: 'asc',
    },
  })
}
