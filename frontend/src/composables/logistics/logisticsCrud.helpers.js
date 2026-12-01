import { normalizeApiError } from '@/utils/http-error'

/**
 * Ambil daftar referensi non-paginasi dari respons `{ data: [...] }` atau array lookup.
 * Endpoint tabel berpaginasi tidak memakai helper ini karena wajib `{ data, meta }`.
 */
export function extractLookupArray(res) {
  if (Array.isArray(res)) return res
  if (Array.isArray(res?.data)) return res.data
  return []
}

/**
 * Adapter paginasi snake_case (current_page, per_page, last_page) yang terikat
 * langsung ke `crud.meta` tanpa menduplikasi state.
 */
export function createLaravelMetaBridge(meta) {
  const pagination = {}
  Object.defineProperties(pagination, {
    current_page: {
      enumerable: true,
      get: () => meta.page,
      set: (value) => {
        meta.page = Number(value) || 1
      },
    },
    per_page: {
      enumerable: true,
      get: () => meta.perPage,
      set: (value) => {
        meta.perPage = Number(value) || 10
      },
    },
    last_page: {
      enumerable: true,
      get: () => meta.lastPage,
      set: (value) => {
        meta.lastPage = Number(value) || 1
      },
    },
    total: {
      enumerable: true,
      get: () => meta.total,
      set: (value) => {
        meta.total = Number(value) || 0
      },
    },
    from: {
      enumerable: true,
      get: () => meta.from,
      set: (value) => {
        meta.from = Number(value) || 0
      },
    },
    to: {
      enumerable: true,
      get: () => meta.to,
      set: (value) => {
        meta.to = Number(value) || 0
      },
    },
  })
  return pagination
}

export function toLaravelPaginationInfo(meta) {
  return {
    current_page: meta.page,
    per_page: meta.perPage,
    last_page: meta.lastPage,
    total: meta.total,
    from: meta.from,
    to: meta.to,
  }
}

/**
 * Konversi hasil `{ ok, data, error }` dari `useCrudResource` ke format
 * `{ success, data, status, message, fieldErrors, isValidation }` modul logistik.
 */
export function toCrudActionResult(result, transformData = null, extra = {}) {
  if (result?.ok) {
    const rawData = result.data?.data ?? result.data
    const data = typeof transformData === 'function' ? transformData(rawData) : rawData
    return {
      success: true,
      data,
      refreshFailed: Boolean(result.refreshFailed),
      refreshMessage: result.refreshMessage || '',
      ...extra,
    }
  }

  const normalized = result?.error || {}
  return {
    success: false,
    inFlight: Boolean(result?.inFlight),
    status: normalized.status ?? 0,
    message: normalized.message || '',
    errors: normalized.fieldErrors || {},
    fieldErrors: normalized.fieldErrors || {},
    isValidation: Boolean(normalized.isValidation),
    error: normalized,
    ...extra,
  }
}

/**
 * Eksekutor aksi mutasi khusus (di luar REST CRUD standar) dengan pengunci
 * `savingRef` agar tidak terjadi double-submit.
 */
export async function runGuardedMutation(savingRef, request, fallbackMessage) {
  if (savingRef.value) {
    return {
      success: false,
      inFlight: true,
      status: 0,
      message: 'Permintaan sebelumnya masih diproses.',
      fieldErrors: {},
      isValidation: false,
    }
  }

  savingRef.value = true
  try {
    const data = await request()
    return { success: true, data }
  } catch (err) {
    const normalized = normalizeApiError(
      err,
      err?.response?.status === 422 ? 'Validasi formulir gagal.' : fallbackMessage,
    )
    return {
      success: false,
      inFlight: false,
      status: normalized.status,
      message: normalized.message,
      errors: normalized.fieldErrors,
      fieldErrors: normalized.fieldErrors,
      isValidation: normalized.isValidation,
      error: normalized,
    }
  } finally {
    savingRef.value = false
  }
}

/** Unduh blob CSV dengan membersihkan object URL setelah klik terpicu. */
export function downloadCsvBlob(blob, filename) {
  const url = window.URL.createObjectURL(new Blob([blob], { type: 'text/csv' }))
  const link = document.createElement('a')
  link.href = url
  link.setAttribute('download', filename)
  document.body.appendChild(link)
  link.click()
  document.body.removeChild(link)
  window.URL.revokeObjectURL(url)
}
