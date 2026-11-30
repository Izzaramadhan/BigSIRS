import { useMasterDataModalCrud } from '@/composables/master-data/shared/useMasterDataModalCrud'

/**
 * Alias khusus radiologi ke composable CRUD modal master data bersama.
 */
export function useRadiologyCrudView(options) {
  return useMasterDataModalCrud(options)
}
