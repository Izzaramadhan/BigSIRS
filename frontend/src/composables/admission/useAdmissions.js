import { computed, reactive, ref } from 'vue'
import { useCrudResource } from '@/composables/core/useCrudResource'
import admissionService from '@/services/admission/admission.service'
import {
  buildAdmissionListParams,
  extractAdmissionFormErrors,
  extractValidAdmissionRecord,
  getStoredPrintedConsents,
  normalizeAdmissionRecord,
  saveStoredPrintedConsent,
  sortAdmissionListRows,
} from './admission.helpers'

/**
 * Composable CRUD dan daftar kunjungan Admisi berbasis `useCrudResource` + validasi ketat `{ data, meta }`.
 */
export function useAdmissions() {
  const localSort = reactive({
    key: '',
    direction: 'asc',
  })

  const hiddenRowIds = ref(new Set())
  const printedConsents = ref(getStoredPrintedConsents())

  const crud = useCrudResource(admissionService, {
    label: 'admisi',
    perPage: 10,
    strictMeta: true,
    clearOnError: true,
    guardInFlight: true,
    filters: {
      guarantor: 'all',
    },
    transformItem: (adm) => normalizeAdmissionRecord(adm, printedConsents.value),
    buildParams: ({ page, perPage, filters, overrides }) =>
      buildAdmissionListParams({
        page: overrides.page ?? page,
        perPage: overrides.per_page ?? perPage,
        guarantor: overrides.guarantor ?? filters.guarantor,
      }),
  })

  const rows = computed(() => {
    const visible = crud.items.value.filter((row) => !hiddenRowIds.value.has(row.id))
    return sortAdmissionListRows(visible, localSort.key, localSort.direction)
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

  const markConsentPrinted = (admissionId, patientId = null) => {
    if (admissionId) saveStoredPrintedConsent(admissionId)
    if (patientId) saveStoredPrintedConsent(patientId)
    printedConsents.value = getStoredPrintedConsents()

    crud.items.value = crud.items.value.map((row) => {
      if (row.id === admissionId || (patientId && row.patient_id === patientId)) {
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

  const fetchAdmissionDetail = async (id) => {
    const response = await admissionService.get(id)
    return extractValidAdmissionRecord(response, 'Data detail admisi tidak valid.')
  }

  const createAdmissionRecord = async (payload, { refresh = true } = {}) => {
    if (crud.saving.value) {
      return {
        ok: false,
        inFlight: true,
        error: extractAdmissionFormErrors(new Error('Permintaan sebelumnya masih diproses.')),
      }
    }

    crud.saving.value = true
    try {
      const response = await admissionService.create(payload)
      let refreshFailed = false
      let refreshMessage = ''
      if (refresh) {
        const refreshRes = await fetchList({ preserveRowsOnError: true, manageLoading: false })
        refreshFailed = refreshRes?.ok === false && !refreshRes?.stale
        refreshMessage = refreshFailed ? refreshRes.error?.message || '' : ''
      }
      return {
        ok: true,
        data: response?.data ?? response,
        refreshFailed,
        refreshMessage,
      }
    } catch (error) {
      return {
        ok: false,
        inFlight: false,
        error: extractAdmissionFormErrors(
          error,
          'Terjadi kesalahan sistem saat mendaftarkan admisi.',
        ),
      }
    } finally {
      crud.saving.value = false
    }
  }

  const updateAdmissionRecord = async (id, payload, { refresh = false } = {}) => {
    if (crud.saving.value) {
      return {
        ok: false,
        inFlight: true,
        error: extractAdmissionFormErrors(new Error('Permintaan sebelumnya masih diproses.')),
      }
    }

    crud.saving.value = true
    try {
      const response = await admissionService.update(id, payload)
      if (refresh) {
        await fetchList({ preserveRowsOnError: true, manageLoading: false })
      }
      return {
        ok: true,
        data: response?.data ?? response,
      }
    } catch (error) {
      return {
        ok: false,
        inFlight: false,
        error: extractAdmissionFormErrors(
          error,
          'Terjadi kesalahan sistem saat memperbarui data admisi.',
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
    fetchAdmissionDetail,
    createAdmissionRecord,
    updateAdmissionRecord,
  }
}
