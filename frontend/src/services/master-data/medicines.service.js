import { createResourceService } from '@/services/core/createResourceService'

const resource = createResourceService('/master-data/medicines')

export const medicinesService = {
  ...resource,
  // Dipertahankan sebagai alias kompatibilitas untuk Pemeriksaan, form Paket Obat, dan pemanggil lama.
  getMedicines: (params) => resource.list(params),
}
