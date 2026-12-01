import { computed, reactive, ref } from 'vue'
import { useCrudResource } from '@/composables/core/useCrudResource'
import patientService from '@/services/registration/patient.service'
import {
  buildPatientListParams,
  extractPatientFormErrors,
  extractValidPatientDetail,
  getStoredPrintedConsents,
  mapPatientListRow,
  saveStoredPrintedConsent,
  sortPatientListRows,
} from './patient.helpers'

/**
 * Composable CRUD dan daftar pasien Pendaftaran berbasis `useCrudResource` + validasi ketat `{ data, meta }`.
 */
export function usePatients() {
  const localSort = reactive({
    key: '',
    direction: 'asc',
  })

  const hiddenRowIds = ref(new Set())
  const printedConsents = ref(getStoredPrintedConsents())

  const crud = useCrudResource(patientService, {
    label: 'pasien',
    perPage: 10,
    strictMeta: true,
    clearOnError: true,
    guardInFlight: true,
    filters: {
      guarantor: 'all',
    },
    transformItem: (patient) => mapPatientListRow(patient, printedConsents.value),
    buildParams: ({ page, perPage, filters, overrides }) =>
      buildPatientListParams({
        page: overrides.page ?? page,
        perPage: overrides.per_page ?? perPage,
        guarantor: overrides.guarantor ?? filters.guarantor,
      }),
  })

  const rows = computed(() => {
    const visible = crud.items.value.filter((row) => !hiddenRowIds.value.has(row.id))
    return sortPatientListRows(visible, localSort.key, localSort.direction)
  })

  const fetchList = (options) => {
    hiddenRowIds.value = new Set()
    return crud.fetchItems(options)
  }

  const setGuarantorFilter = (guarantor) => {
    hiddenRowIds.value = new Set()
    return crud.setFilters({ guarantor: guarantor || 'all' })
  }

  const resetListFilter = () => {
    hiddenRowIds.value = new Set()
    return crud.setFilters({ guarantor: 'all' })
  }

  const setPerPage = (perPage) => {
    crud.meta.perPage = Number(perPage) || 10
    crud.meta.page = 1
    return fetchList()
  }

  const setPage = (page) => {
    if (page < 1 || page > crud.meta.lastPage || page === crud.meta.page) return
    crud.meta.page = page
    return fetchList()
  }

  const toggleSort = (key) => {
    if (localSort.key === key) {
      localSort.direction = localSort.direction === 'asc' ? 'desc' : 'asc'
    } else {
      localSort.key = key
      localSort.direction = 'asc'
    }
  }

  const markConsentPrinted = (patientOrId, admissionId = null) => {
    const targetId = typeof patientOrId === 'object' ? patientOrId?.id : patientOrId
    if (targetId) saveStoredPrintedConsent(targetId)
    if (admissionId) saveStoredPrintedConsent(admissionId)
    printedConsents.value = getStoredPrintedConsents()

    crud.items.value = crud.items.value.map((row) => {
      if (row.id === targetId || (admissionId && row.admission_id === admissionId)) {
        return { ...row, general_consent: 'Sudah diprint' }
      }
      return row
    })
  }

  const hideRow = (id) => {
    if (!id) return
    const next = new Set(hiddenRowIds.value)
    next.add(id)
    hiddenRowIds.value = next
    crud.meta.total = Math.max(0, crud.meta.total - 1)
  }

  const deactivatePatient = async (id, reason = '') => {
    if (!id) return { ok: false, error: extractPatientFormErrors(new Error('ID pasien tidak valid.')) }
    crud.saving.value = true
    try {
      const response = await patientService.remove(id, reason)
      await fetchList({ preserveRowsOnError: true, manageLoading: false })
      return { ok: true, data: response }
    } catch (error) {
      return {
        ok: false,
        error: extractPatientFormErrors(error, 'Gagal menonaktifkan data pasien.'),
      }
    } finally {
      crud.saving.value = false
    }
  }

  const fetchPatientDetail = async (id) => {
    const response = await patientService.get(id)
    return extractValidPatientDetail(response, 'Data detail pasien tidak valid.')
  }

  const createPatientRecord = async (payload) => {
    if (crud.saving.value) {
      return { ok: false, inFlight: true }
    }
    crud.saving.value = true
    try {
      const response = await patientService.create(payload)
      const created = extractValidPatientDetail(
        response,
        'Server tidak mengembalikan ID pasien yang sah.',
      )
      return { ok: true, data: created }
    } catch (error) {
      return {
        ok: false,
        inFlight: false,
        error: extractPatientFormErrors(error, 'Terjadi kesalahan sistem saat menghubungi server.'),
      }
    } finally {
      crud.saving.value = false
    }
  }

  const updatePatientRecord = async (id, payload) => {
    if (crud.saving.value) {
      return { ok: false, inFlight: true }
    }
    crud.saving.value = true
    try {
      const response = await patientService.update(id, payload)
      return { ok: true, data: response?.data ?? response }
    } catch (error) {
      return {
        ok: false,
        inFlight: false,
        error: extractPatientFormErrors(
          error,
          'Terjadi kesalahan sistem saat memperbarui data pasien.',
        ),
      }
    } finally {
      crud.saving.value = false
    }
  }

  return {
    ...crud,
    rows,
    sort: localSort,
    fetchList,
    setGuarantorFilter,
    resetListFilter,
    setPerPage,
    setPage,
    toggleSort,
    markConsentPrinted,
    hideRow,
    deactivatePatient,
    fetchPatientDetail,
    createPatientRecord,
    updatePatientRecord,
  }
}
