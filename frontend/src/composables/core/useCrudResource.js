import { reactive, ref } from 'vue'
import { normalizeApiError } from '@/utils/http-error'

const isFilled = (value) => value !== '' && value !== null && value !== undefined
const isPlainObject = (value) => value !== null && typeof value === 'object' && !Array.isArray(value)

function toFiniteInt(value) {
  if (value === null || value === undefined || value === '' || typeof value === 'boolean') {
    return null
  }
  const num = Number(value)
  return Number.isInteger(num) ? num : null
}

function parseStrictPaginationMeta(meta, rows) {
  if (!isPlainObject(meta)) return null

  const page = toFiniteInt(meta.current_page)
  const perPage = toFiniteInt(meta.per_page)
  const lastPage = toFiniteInt(meta.last_page)
  const total = toFiniteInt(meta.total)

  if (
    page === null ||
    page < 1 ||
    perPage === null ||
    perPage < 1 ||
    lastPage === null ||
    lastPage < 1 ||
    total === null ||
    total < 0
  ) {
    return null
  }

  if (!Object.hasOwn(meta, 'from') || !Object.hasOwn(meta, 'to')) {
    return null
  }

  let from = 0
  let to = 0
  if (rows.length > 0) {
    const parsedFrom = toFiniteInt(meta.from)
    const parsedTo = toFiniteInt(meta.to)
    if (parsedFrom === null || parsedFrom < 1 || parsedTo === null || parsedTo < parsedFrom) {
      return null
    }
    from = parsedFrom
    to = parsedTo
  } else {
    if (meta.from !== null && toFiniteInt(meta.from) !== 0) return null
    if (meta.to !== null && toFiniteInt(meta.to) !== 0) return null
  }

  return { page, perPage, lastPage, total, from, to }
}

function resolvePaginatedPayload(response, { strictMeta, label, fallbackPerPage }) {
  if (strictMeta) {
    if (!isPlainObject(response) || !Array.isArray(response.data)) {
      const contractError = new Error(`Respons daftar ${label} tidak valid (wajib { data, meta }).`)
      contractError.response = { status: 502, data: { message: contractError.message } }
      throw contractError
    }

    const parsedMeta = parseStrictPaginationMeta(response.meta, response.data)
    if (!parsedMeta) {
      const contractError = new Error(
        `Respons daftar ${label} tidak valid (wajib { data, meta } lengkap dengan current_page, per_page, last_page, total, from, to).`,
      )
      contractError.response = { status: 502, data: { message: contractError.message } }
      throw contractError
    }

    return {
      rows: response.data,
      nextMeta: parsedMeta,
    }
  }

  const rows = response?.data ?? []
  return {
    rows,
    nextMeta: {
      page: response?.meta?.current_page ?? 1,
      perPage: response?.meta?.per_page ?? fallbackPerPage,
      total: response?.meta?.total ?? rows.length,
      lastPage: response?.meta?.last_page ?? 1,
      from: response?.meta?.from ?? 0,
      to: response?.meta?.to ?? 0,
    },
  }
}

/**
 * Validator kontrak daftar `{ data, meta }` berpaginasi untuk modul di luar `useCrudResource`.
 * Menolak array polos dan metadata tidak lengkap; tetap menerima halaman kosong Laravel (`from: null, to: null`).
 */
export function validatePaginatedResponse(response, label = 'data') {
  return resolvePaginatedPayload(response, { strictMeta: true, label })
}

/**
 * State & aksi standar untuk halaman CRUD (daftar + tambah/ubah/hapus).
 * Menggantikan ±45 composable `useXxx.js` yang berisi boilerplate identik.
 *
 * Perbedaan penting dari versi lama:
 * - `loadError` HANYA untuk gagal memuat daftar. Gagal simpan/hapus dikembalikan
 *   sebagai hasil, bukan ditulis ke state halaman — sehingga tabel tidak lagi
 *   "hilang" berganti error state saat validasi form gagal.
 * - Respons pencarian yang datang terlambat diabaikan (race condition).
 * - Setelah mutasi berhasil, daftar dimuat ulang otomatis.
 *
 * @param {ReturnType<import('@/services/core/createResourceService').createResourceService>} service
 * @param {object} [options]
 * @param {string} [options.label]   nama data untuk pesan fallback, mis. 'bed'
 * @param {number} [options.perPage]
 * @param {{ column: string, direction: 'asc'|'desc' }} [options.sort]
 * @param {Record<string, unknown>} [options.filters] filter awal selain `search`
 * @param {boolean} [options.strictMeta] wajibkan respons { data, meta } tanpa fallback lokal
 * @param {boolean} [options.clearOnError] kosongkan items & reset meta saat gagal memuat daftar
 * @param {boolean} [options.guardInFlight] tolak mutasi paralel saat saving=true
 * @param {(item: unknown) => unknown} [options.transformItem] pemeta item daftar
 * @param {(ctx: { page: number, perPage: number, sort: object, filters: object, overrides: object }) => Record<string, unknown>} [options.buildParams]
 */
export function useCrudResource(service, options = {}) {
  const {
    label = 'data',
    perPage = 10,
    sort = { column: 'created_at', direction: 'desc' },
    filters: initialFilters = {},
    strictMeta = false,
    clearOnError = false,
    guardInFlight = false,
    transformItem = null,
    buildParams = null,
  } = options

  const items = ref([])
  const meta = reactive({ page: 1, perPage, total: 0, lastPage: 1, from: 0, to: 0 })
  const filters = reactive({ search: '', ...initialFilters })
  const loading = ref(false)
  const loadError = ref('')
  const refreshError = ref('')
  const saving = ref(false)

  let latestRequest = 0
  const activeLoadingIds = new Set()

  async function fetchItems(fetchOptions = {}) {
    const manageLoading = fetchOptions.manageLoading ?? true
    const preserveRowsOnError =
      fetchOptions.preserveRowsOnError ?? fetchOptions.preserveExistingOnError ?? false
    const overrides = fetchOptions.params || {}

    const requestId = ++latestRequest
    if (manageLoading) {
      activeLoadingIds.add(requestId)
      loading.value = true
    }
    if (!preserveRowsOnError) loadError.value = ''

    const params = buildParams
      ? buildParams({ page: meta.page, perPage: meta.perPage, sort, filters, overrides })
      : Object.fromEntries(
          Object.entries({
            page: meta.page,
            per_page: meta.perPage,
            sort: sort.column,
            direction: sort.direction,
            ...filters,
            ...overrides,
          }).filter(([, value]) => isFilled(value)),
        )

    try {
      const response = await service.list(params)
      if (requestId !== latestRequest) return { ok: false, stale: true, data: [] }

      const { rows, nextMeta } = resolvePaginatedPayload(response, {
        strictMeta,
        label,
        fallbackPerPage: meta.perPage || perPage,
      })

      items.value = transformItem ? rows.map(transformItem) : rows
      Object.assign(meta, nextMeta)
      loadError.value = ''
      refreshError.value = ''
      return { ok: true, data: items.value, meta: { ...meta } }
    } catch (error) {
      if (requestId !== latestRequest) return { ok: false, stale: true, data: [] }
      const normalized = normalizeApiError(error, `Data ${label} gagal dimuat.`)
      if (preserveRowsOnError) {
        refreshError.value = normalized.message
      } else {
        loadError.value = normalized.message
        if (clearOnError || strictMeta) {
          items.value = []
          Object.assign(meta, { total: 0, lastPage: 1, from: 0, to: 0 })
        }
      }
      return { ok: false, error: normalized }
    } finally {
      let clearedLoadingOwner = activeLoadingIds.delete(requestId)
      if (requestId === latestRequest) {
        for (const id of activeLoadingIds) {
          if (id < requestId) {
            activeLoadingIds.delete(id)
            clearedLoadingOwner = true
          }
        }
      }
      if (clearedLoadingOwner && activeLoadingIds.size === 0) {
        loading.value = false
      }
    }
  }

  function setPage(page) {
    if (page < 1 || page > meta.lastPage || page === meta.page) return
    meta.page = page
    return fetchItems()
  }

  /** Ubah filter dan kembali ke halaman 1. */
  function setFilters(patch) {
    Object.assign(filters, patch)
    meta.page = 1
    return fetchItems()
  }

  async function mutate(request, fallbackMessage, mutateOptions = {}) {
    if (guardInFlight && saving.value) {
      return {
        ok: false,
        inFlight: true,
        error: {
          status: 0,
          message: 'Permintaan sebelumnya masih diproses.',
          fieldErrors: {},
          isValidation: false,
        },
      }
    }

    saving.value = true
    try {
      const data = await request()
      if (typeof mutateOptions.beforeRefresh === 'function') {
        mutateOptions.beforeRefresh(data)
      }
      const refreshRes = await fetchItems({
        preserveRowsOnError: true,
        manageLoading: false,
        params: mutateOptions.refreshParams || {},
      })
      const refreshFailed = refreshRes?.ok === false && !refreshRes?.stale
      return {
        ok: true,
        data,
        refreshFailed,
        refreshMessage: refreshFailed ? refreshRes.error?.message || '' : '',
      }
    } catch (error) {
      return { ok: false, error: normalizeApiError(error, fallbackMessage) }
    } finally {
      saving.value = false
    }
  }

  const create = (payload, mutateOptions) =>
    mutate(() => service.create(payload), `Data ${label} gagal ditambahkan.`, mutateOptions)

  const update = (id, payload, mutateOptions) =>
    mutate(() => service.update(id, payload), `Data ${label} gagal diperbarui.`, mutateOptions)

  const remove = (id, mutateOptions) =>
    mutate(async () => {
      const result = await service.remove(id)
      // Menghapus item terakhir di sebuah halaman → mundur satu halaman.
      if (items.value.length === 1 && meta.page > 1) meta.page -= 1
      return result
    }, `Data ${label} gagal dihapus.`, mutateOptions)

  return {
    items,
    meta,
    filters,
    loading,
    loadError,
    refreshError,
    saving,
    fetchItems,
    setPage,
    setFilters,
    create,
    update,
    remove,
  }
}
