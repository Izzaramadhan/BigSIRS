import { reactive, ref } from 'vue'
import { validatePaginatedResponse } from '@/composables/core/useCrudResource'
import patientService from '@/services/registration/patient.service'
import {
  PATIENT_SEARCH_PER_PAGE,
  buildPatientSearchParams,
  classifyPatientApiError,
  isAbortOrCancelError,
  validatePatientSearchCriteria,
} from './patient.helpers'

/**
 * Composable pencarian cepat pasien pada halaman awal Pendaftaran.
 * Menjamin respons terlambat / setelah Reset diabaikan dan memvalidasi `{ data, meta }`.
 */
export function usePatientSearch(options = {}) {
  const defaultPerPage = Math.max(1, Number(options?.perPage) || PATIENT_SEARCH_PER_PAGE)

  const keyword = ref('')
  const birthDate = ref('')
  const results = ref([])
  const hasSearched = ref(false)
  const validationError = ref('')
  const error = ref('')
  const loading = ref(false)

  const meta = reactive({
    page: 1,
    perPage: defaultPerPage,
    lastPage: 1,
    total: 0,
    from: 0,
    to: 0,
  })

  let latestRequest = 0
  let activeController = null
  const activeLoadingIds = new Set()

  function clearResultsState(resetPerPage = false) {
    results.value = []
    hasSearched.value = false
    error.value = ''
    validationError.value = ''
    Object.assign(meta, {
      page: 1,
      perPage: resetPerPage ? defaultPerPage : meta.perPage || defaultPerPage,
      lastPage: 1,
      total: 0,
      from: 0,
      to: 0,
    })
  }

  function reset() {
    latestRequest += 1
    if (activeController) {
      activeController.abort()
      activeController = null
    }
    activeLoadingIds.clear()
    loading.value = false
    keyword.value = ''
    birthDate.value = ''
    clearResultsState(true)
  }

  async function search(targetPage = 1) {
    const check = validatePatientSearchCriteria({
      keyword: keyword.value,
      birthDate: birthDate.value,
    })

    if (!check.valid) {
      validationError.value = check.error
      error.value = ''
      return {
        ok: false,
        reason: 'validation_error',
        title: check.title,
        message: check.error,
      }
    }

    validationError.value = ''
    error.value = ''

    const requestId = ++latestRequest
    if (activeController) {
      activeController.abort()
    }
    const controller = typeof AbortController !== 'undefined' ? new AbortController() : null
    activeController = controller

    activeLoadingIds.add(requestId)
    loading.value = true

    const page = typeof targetPage === 'number' && targetPage >= 1 ? targetPage : 1
    const params = buildPatientSearchParams({
      page,
      perPage: meta.perPage,
      keyword: check.keyword,
      birthDate: check.birthDate,
    })

    try {
      const response = await patientService.list(
        params,
        controller ? { signal: controller.signal } : {},
      )
      if (requestId !== latestRequest || controller?.signal.aborted) {
        return { ok: false, stale: true, data: [] }
      }

      const { rows, nextMeta } = validatePaginatedResponse(response, 'pencarian pasien')
      if (requestId !== latestRequest || controller?.signal.aborted) {
        return { ok: false, stale: true, data: [] }
      }

      results.value = rows
      Object.assign(meta, nextMeta)
      hasSearched.value = true
      error.value = ''

      return { ok: true, data: rows, meta: { ...meta } }
    } catch (err) {
      if (requestId !== latestRequest || controller?.signal.aborted || isAbortOrCancelError(err)) {
        return { ok: false, stale: true, data: [] }
      }

      const message = classifyPatientApiError(err, 'Terjadi kesalahan saat memanggil server.')
      results.value = []
      Object.assign(meta, {
        page: 1,
        perPage: meta.perPage || defaultPerPage,
        lastPage: 1,
        total: 0,
        from: 0,
        to: 0,
      })
      if (err?.response?.status === 422) {
        validationError.value = message
      }
      error.value = message
      hasSearched.value = true

      return { ok: false, status: err?.response?.status ?? null, message }
    } finally {
      if (activeController === controller) {
        activeController = null
      }
      let clearedOwner = activeLoadingIds.delete(requestId)
      if (requestId === latestRequest) {
        for (const id of activeLoadingIds) {
          if (id < requestId) {
            activeLoadingIds.delete(id)
            clearedOwner = true
          }
        }
      }
      if (clearedOwner && activeLoadingIds.size === 0) {
        loading.value = false
      }
    }
  }

  function setPerPage(nextPerPage) {
    meta.perPage = Math.max(1, Number(nextPerPage) || defaultPerPage)
    meta.page = 1
    if (hasSearched.value) {
      return search(1)
    }
    return Promise.resolve({ ok: true, skipped: true })
  }

  return {
    keyword,
    birthDate,
    results,
    hasSearched,
    validationError,
    error,
    loading,
    meta,
    search,
    setPerPage,
    reset,
  }
}
