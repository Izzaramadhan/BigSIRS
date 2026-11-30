import { createResourceService } from '@/services/core/createResourceService'

const resource = createResourceService('/master-data/medicine-units')

export const medicineUnitsService = {
  ...resource,
  getMedicineUnits: (params) => resource.list(params),
  getMedicineUnit: (id) => resource.get(id),
  createMedicineUnit: (data) => resource.create(data),
  updateMedicineUnit: (id, data) => resource.update(id, data),
  deleteMedicineUnit: (id) => resource.remove(id),
}
