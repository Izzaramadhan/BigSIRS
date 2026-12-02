import axios from '@/utils/axios'

function extractCollection(response) {
  const payload = response?.data?.data ?? response?.data ?? []
  return Array.isArray(payload) ? payload : payload.data ?? []
}

class LookupService {
  async getEmployees(params = {}) {
    const response = await axios.get('/lookups/employees', { params })
    return response.data // Keep this as is if they expect paginator for employees
  }
  async getDoctors(params = {}) {
    const response = await axios.get('/lookups/doctors', { params })
    return response.data
  }

  async getPolyclinics(params = {}) {
    const response = await axios.get('/lookups/polyclinics', { params })
    return response.data
  }

  async getIcd10Codes(params = {}) {
    const response = await axios.get('/lookups/icd10', { params })
    return response.data
  }

  async getIcd9Cms(params = {}) {
    const response = await axios.get('/lookups/icd9-cms', { params })
    return response.data
  }

  async getProcedures(params = {}) {
    const response = await axios.get('/lookups/procedures', { params })
    return response.data
  }

  async getProcedurePackages(params = {}) {
    const response = await axios.get('/lookups/procedure-packages', { params })
    return response.data
  }

  async getMedicines(params = {}) {
    const response = await axios.get('/lookups/medicines', { params })
    return response.data
  }

  async getMedicinePackages(params = {}) {
    const response = await axios.get('/lookups/medicine-packages', { params })
    return response.data
  }

  async getMedicationSignas(params = {}) {
    const response = await axios.get('/lookups/medication-signas', { params })
    return response.data
  }

  async getLaboratoryGroups(params = {}) {
    const response = await axios.get('/lookups/laboratory-groups', { params })
    return response.data
  }

  async getLaboratoryItems(params = {}) {
    const response = await axios.get('/lookups/laboratory-items', { params })
    return response.data
  }

  async getRadiologyItems(params = {}) {
    const response = await axios.get('/lookups/radiology-items', { params })
    return response.data
  }

  async getRooms(params = {}) {
    const response = await axios.get('/lookups/rooms', { params })
    return response.data
  }

  async getBeds(params = {}) {
    const response = await axios.get('/lookups/beds', { params })
    return response.data
  }

  async getDoctorsByPolyclinic(polyclinicId, params = {}) {
    const queryParams = {
      polyclinic_id: polyclinicId,
      is_active: true,
      per_page: 100,
      ...params
    }
    const response = await axios.get('/lookups/doctors', { params: queryParams })
    const collection = extractCollection(response)
    if (response?.data?.meta) {
      collection.meta = response.data.meta
    }
    return collection
  }

  async getReferralSources(params = {}) {
    const response = await axios.get('/lookups/referral-sources', { params })
    return extractCollection(response)
  }

  async getSpecializations(params = {}) {
    const response = await axios.get('/lookups/specializations', { params })
    return extractCollection(response)
  }
  
  async getProvinces(params = {}) {
    const response = await axios.get('/lookups/provinces', { params })
    return extractCollection(response)
  }

  async getRegencies(params = {}) {
    const response = await axios.get('/lookups/regencies', { params })
    return extractCollection(response)
  }

  async getDistricts(params = {}) {
    const response = await axios.get('/lookups/districts', { params })
    return extractCollection(response)
  }

  async getVillages(params = {}) {
    const response = await axios.get('/lookups/villages', { params })
    return extractCollection(response)
  }

  async getEducations(params = {}) {
    const response = await axios.get('/lookups/educations', { params })
    return extractCollection(response)
  }

  async getOccupations(params = {}) {
    const response = await axios.get('/lookups/occupations', { params })
    return extractCollection(response)
  }

  async getGuarantors(params = {}) {
    const response = await axios.get('/lookups/guarantors', { params })
    return extractCollection(response)
  }

  async getWarehouses(params = {}) {
    const response = await axios.get('/lookups/warehouses', { params })
    return extractCollection(response)
  }

  async getMedicineUnits(params = {}) {
    const response = await axios.get('/lookups/medicine-units', { params })
    return extractCollection(response)
  }

  async getMedicineCategories(params = {}) {
    const response = await axios.get('/lookups/medicine-categories', { params })
    return extractCollection(response)
  }

  async getMedicineClassifications(params = {}) {
    const response = await axios.get('/lookups/medicine-classifications', { params })
    return extractCollection(response)
  }

  async getMedicineRoutes(params = {}) {
    const response = await axios.get('/lookups/medicine-routes', { params })
    return extractCollection(response)
  }

  async getGenericMedicines(params = {}) {
    const response = await axios.get('/lookups/generic-medicines', { params })
    return extractCollection(response)
  }

  async createGenericMedicine(data) {
    const response = await axios.post('/master-data/generic-medicines', data)
    return response.data?.data ?? response.data
  }
}

export default new LookupService()
