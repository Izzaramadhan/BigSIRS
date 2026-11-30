import { createResourceService } from '@/services/core/createResourceService'

const resource = createResourceService('/master-data/medication-signas')

export const medicationSignasService = {
  ...resource,
  getMedicationSignas: (params) => resource.list(params),
  getMedicationSigna: (id) => resource.get(id),
  createMedicationSigna: (data) => resource.create(data),
  updateMedicationSigna: (id, data) => resource.update(id, data),
  deleteMedicationSigna: (id) => resource.remove(id),
}
