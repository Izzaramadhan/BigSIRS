import { createResourceService } from '@/services/core/createResourceService'

const resource = createResourceService('/master-data/medicine-packages')

export const medicinePackagesService = {
  ...resource,
  getMedicinePackages: (params) => resource.list(params),
  getMedicinePackage: (id) => resource.get(id),
  createMedicinePackage: (data) => resource.create(data),
  updateMedicinePackage: (id, data) => resource.update(id, data),
  deleteMedicinePackage: (id) => resource.remove(id),
}
