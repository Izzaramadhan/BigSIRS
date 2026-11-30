import { createResourceService } from '@/services/core/createResourceService'

const resource = createResourceService('/master-data/medicine-categories')

export const medicineCategoriesService = {
  ...resource,
  getMedicineCategories: (params) => resource.list(params),
  getMedicineCategory: (id) => resource.get(id),
  createMedicineCategory: (data) => resource.create(data),
  updateMedicineCategory: (id, data) => resource.update(id, data),
  deleteMedicineCategory: (id) => resource.remove(id),
}
