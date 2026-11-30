import { createResourceService } from '@/services/core/createResourceService'

const resource = createResourceService('/master-data/medicine-routes')

export const medicineRoutesService = {
  ...resource,
  getMedicineRoutes: (params) => resource.list(params),
  getMedicineRoute: (id) => resource.get(id),
  createMedicineRoute: (data) => resource.create(data),
  updateMedicineRoute: (id, data) => resource.update(id, data),
  deleteMedicineRoute: (id) => resource.remove(id),
}
