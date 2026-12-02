import { reactive, ref } from 'vue'
import lookupService from '@/services/core/lookup.service'
import {
  DEFAULT_SIGNA_OPTIONS,
  DEFAULT_USAGE_RULE_OPTIONS,
  DEFAULT_WAREHOUSE_OPTIONS,
  extractNamedLookupOptions,
  normalizeDoctorsCatalog,
  normalizeEmployeesRoles,
  normalizeIcd10Catalog,
  normalizeIcd9Catalog,
  normalizeLaboratoryCatalog,
  normalizeMedicinePackagesCatalog,
  normalizeMedicinesCatalog,
  normalizeProcedurePackagesCatalog,
  normalizeProceduresCatalog,
  normalizeRadiologyCatalog,
  normalizeSurgeryCatalog,
} from './examination.helpers'

const CATALOG_KEYS = [
  'doctors',
  'employees',
  'icd10',
  'icd9',
  'procedures',
  'procedurePackages',
  'medicines',
  'medicinePackages',
  'warehouses',
  'signas',
  'medicineRoutes',
  'labGroups',
  'labItems',
  'radiologyItems',
  'specializations',
  'rooms',
  'beds',
]

export function useExaminationCatalogs() {
  const loadingCatalogs = ref(false)
  const catalogErrors = ref([])

  const catalogs = reactive({
    doctors: [],
    midwives: [],
    paramedics: [],
    labStaff: [],
    icd10: [],
    icd9: [],
    procedures: [],
    procedurePackages: [],
    medicines: [],
    medicinePackages: [],
    warehouses: [...DEFAULT_WAREHOUSE_OPTIONS],
    signas: [...DEFAULT_SIGNA_OPTIONS],
    usageRules: [...DEFAULT_USAGE_RULE_OPTIONS],
    labCatalog: [],
    radiologyUmum: [],
    radiologyKoas: [],
    surgery: {
      specialties: [],
      classes: [],
      roomsByClass: {},
    },
  })

  const loadCatalogs = async () => {
    loadingCatalogs.value = true
    const results = await Promise.allSettled([
      lookupService.getDoctors({ is_active: true, per_page: 100 }),
      lookupService.getEmployees({ is_active: true, per_page: 100 }),
      lookupService.getIcd10Codes({ is_active: true, per_page: 100 }),
      lookupService.getIcd9Cms({ is_active: true, per_page: 100 }),
      lookupService.getProcedures({ is_visible: true, per_page: 100 }),
      lookupService.getProcedurePackages({ is_active: true, per_page: 100 }),
      lookupService.getMedicines({ per_page: 100 }),
      lookupService.getMedicinePackages({ is_active: true, per_page: 100 }),
      lookupService.getWarehouses({ per_page: 100 }),
      lookupService.getMedicationSignas({ per_page: 100 }),
      lookupService.getMedicineRoutes({ per_page: 100 }),
      lookupService.getLaboratoryGroups({ is_active: true, per_page: 100 }),
      lookupService.getLaboratoryItems({ is_active: true, per_page: 100 }),
      lookupService.getRadiologyItems({ is_active: true, per_page: 100 }),
      lookupService.getSpecializations({ is_active: true, per_page: 100 }),
      lookupService.getRooms({ per_page: 100 }),
      lookupService.getBeds({ per_page: 100 }),
    ])

    const failed = []
    results.forEach((res, idx) => {
      if (res.status === 'rejected') {
        failed.push(CATALOG_KEYS[idx])
      }
    })
    catalogErrors.value = failed

    const val = (idx) => (results[idx].status === 'fulfilled' ? results[idx].value : null)

    if (val(0) !== null) {
      catalogs.doctors = normalizeDoctorsCatalog(val(0))
    } else {
      catalogs.doctors = []
    }

    if (val(1) !== null) {
      const roles = normalizeEmployeesRoles(val(1))
      catalogs.midwives = roles.midwives
      catalogs.paramedics = roles.paramedics
      catalogs.labStaff = roles.labStaff
    } else {
      catalogs.midwives = []
      catalogs.paramedics = []
      catalogs.labStaff = []
    }

    catalogs.icd10 = val(2) !== null ? normalizeIcd10Catalog(val(2)) : []
    catalogs.icd9 = val(3) !== null ? normalizeIcd9Catalog(val(3)) : []
    catalogs.procedures = val(4) !== null ? normalizeProceduresCatalog(val(4)) : []
    catalogs.procedurePackages = val(5) !== null ? normalizeProcedurePackagesCatalog(val(5)) : []
    catalogs.medicines = val(6) !== null ? normalizeMedicinesCatalog(val(6)) : []
    catalogs.medicinePackages = val(7) !== null ? normalizeMedicinePackagesCatalog(val(7)) : []

    catalogs.warehouses = extractNamedLookupOptions(val(8), DEFAULT_WAREHOUSE_OPTIONS)
    catalogs.signas = extractNamedLookupOptions(val(9), DEFAULT_SIGNA_OPTIONS)
    catalogs.usageRules = extractNamedLookupOptions(val(10), DEFAULT_USAGE_RULE_OPTIONS)

    catalogs.labCatalog =
      val(11) !== null || val(12) !== null
        ? normalizeLaboratoryCatalog(val(11), val(12))
        : []

    if (val(13) !== null) {
      const rad = normalizeRadiologyCatalog(val(13))
      catalogs.radiologyUmum = rad.umum
      catalogs.radiologyKoas = rad.koas
    } else {
      catalogs.radiologyUmum = []
      catalogs.radiologyKoas = []
    }

    catalogs.surgery = normalizeSurgeryCatalog({
      specializationsRes: val(14),
      roomsRes: val(15),
      bedsRes: val(16),
    })

    loadingCatalogs.value = false
    return {
      ok: failed.length === 0,
      failed,
    }
  }

  return {
    catalogs,
    loadingCatalogs,
    catalogErrors,
    loadCatalogs,
  }
}
