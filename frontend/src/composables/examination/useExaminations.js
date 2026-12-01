import { reactive, ref } from 'vue'
import { useCrudResource } from '@/composables/core/useCrudResource'
import examinationService from '@/services/examination/examination.service'
import { polyclinicService } from '@/services/master-data/polyclinic'
import {
  buildExaminationListParams,
  classifyExaminationApiError,
  extractNamedLookupOptions,
  normalizeExaminationListItem,
} from './examination.helpers'

function todayIsoDate() {
  const now = new Date()
  const year = now.getFullYear()
  const month = String(now.getMonth() + 1).padStart(2, '0')
  const day = String(now.getDate()).padStart(2, '0')
  return `${year}-${month}-${day}`
}

/**
 * Composable daftar antrian & aksi status Pemeriksaan Rawat Jalan.
 * Menggunakan validasi kontrak ketat `{ data, meta }` dan zero mock data.
 */
export function useExaminations() {
  const today = todayIsoDate()

  const sort = reactive({
    column: '',
    direction: 'asc',
  })

  const polyclinicOptions = ref([])
  const updatingId = ref(null)

  const crud = useCrudResource(examinationService, {
    label: 'pemeriksaan',
    perPage: 10,
    strictMeta: true,
    clearOnError: true,
    guardInFlight: true,
    filters: {
      customStartDate: today,
      customEndDate: today,
      polyclinic: 'Semua Poliklinik',
      doctor: 'Semua Dokter Pemeriksa',
      status: 'Semua Status',
      guarantor: 'Semua Penjamin',
    },
    transformItem: normalizeExaminationListItem,
    buildParams: ({ page, perPage, filters, overrides }) =>
      buildExaminationListParams({
        page: overrides.page ?? page,
        perPage: overrides.per_page ?? perPage,
        search: overrides.q ?? filters.search,
        sortColumn: overrides.sort_by ?? sort.column,
        sortDirection: overrides.sort_direction ?? sort.direction,
        filters,
      }),
  })

  const loadPolyclinicOptions = async () => {
    try {
      const response = await polyclinicService.getPolyclinics({ is_active: true, per_page: 100 })
      const payload = response?.data ?? response
      polyclinicOptions.value = extractNamedLookupOptions(payload, [])
    } catch {
      polyclinicOptions.value = []
    }
  }

  const fetchExaminations = (options) => crud.fetchItems(options)

  const setPage = (page) => {
    if (page < 1 || page > crud.meta.lastPage || page === crud.meta.page) return Promise.resolve()
    crud.meta.page = page
    return fetchExaminations()
  }

  const setPerPage = (perPage) => {
    crud.meta.perPage = Number(perPage) || 10
    crud.meta.page = 1
    return fetchExaminations()
  }

  const setSort = (column) => {
    if (sort.column === column) {
      sort.direction = sort.direction === 'asc' ? 'desc' : 'asc'
    } else {
      sort.column = column
      sort.direction = 'asc'
    }
    crud.meta.page = 1
    return fetchExaminations()
  }

  const applyFilters = (patch = {}) => crud.setFilters(patch)

  const resetFilters = () => {
    const defaultDate = todayIsoDate()
    sort.column = ''
    sort.direction = 'asc'
    return crud.setFilters({
      search: '',
      customStartDate: defaultDate,
      customEndDate: defaultDate,
      polyclinic: 'Semua Poliklinik',
      doctor: 'Semua Dokter Pemeriksa',
      status: 'Semua Status',
      guarantor: 'Semua Penjamin',
    })
  }

  const updateExaminationStatus = async (id, status) => {
    if (!id) {
      return { ok: false, error: 'ID kunjungan tidak valid.' }
    }
    if (updatingId.value !== null) {
      return { ok: false, inFlight: true, error: 'Permintaan sebelumnya masih diproses.' }
    }

    updatingId.value = id
    try {
      const res = await examinationService.updateStatus(id, status)
      const updated = res?.data && typeof res.data === 'object' ? res.data : res
      crud.items.value = crud.items.value.map((item) =>
        item.id === id ? { ...item, status: updated?.status || status } : item,
      )
      return { ok: true, data: updated }
    } catch (error) {
      return {
        ok: false,
        error: classifyExaminationApiError(error, 'Gagal memperbarui status pemeriksaan.'),
      }
    } finally {
      updatingId.value = null
    }
  }

  const startExamination = (id) => updateExaminationStatus(id, 'Sedang Diperiksa')

  return {
    items: crud.items,
    meta: crud.meta,
    filters: crud.filters,
    sort,
    loading: crud.loading,
    loadError: crud.loadError,
    refreshError: crud.refreshError,
    saving: crud.saving,
    updatingId,
    polyclinicOptions,
    loadPolyclinicOptions,
    fetchExaminations,
    setPage,
    setPerPage,
    setSort,
    setFilters: crud.setFilters,
    applyFilters,
    resetFilters,
    updateExaminationStatus,
    startExamination,
  }
}
