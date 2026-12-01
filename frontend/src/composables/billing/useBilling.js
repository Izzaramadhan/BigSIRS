import { computed, reactive, ref } from 'vue'
import { useCrudResource } from '@/composables/core/useCrudResource'
import { billingService } from '@/services/billing/billing.service'
import { polyclinicService } from '@/services/master-data/polyclinic'
import {
  BILLING_READ_ONLY_MESSAGE,
  buildBillingListParams,
  classifyBillingApiError,
  extractValidBillingDetail,
  normalizeBillingRecord,
  normalizePolyclinicLookup,
} from './billing.helpers'

/**
 * Composable Billing Rawat Jalan dengan validasi ketat kontrak `{ data, meta }`,
 * penghitungan total terverifikasi dari server, dan pengaman aksi mutasi fase baca saja.
 */
export function useBilling() {
  const sort = reactive({
    key: '',
    direction: 'asc',
  })

  const polyclinics = ref([])
  const polyclinicsError = ref('')
  const serverReadOnlyMode = ref(true)
  const serverPaymentEnabled = ref(false)

  const crud = useCrudResource(billingService, {
    label: 'billing',
    perPage: 10,
    strictMeta: true,
    clearOnError: true,
    guardInFlight: true,
    filters: {
      customStartDate: '',
      customEndDate: '',
      polyclinic: 'Semua Poliklinik',
      guarantor: 'Semua Jenis Penjamin',
      status: 'Semua',
    },
    transformItem: normalizeBillingRecord,
    buildParams: ({ page, perPage, filters, overrides }) =>
      buildBillingListParams({
        page: overrides.page ?? page,
        perPage: overrides.per_page ?? perPage,
        search: overrides.q ?? filters.search,
        sortKey: overrides.sort_by ?? sort.key,
        sortDirection: overrides.sort_direction ?? sort.direction,
        filters,
      }),
  })

  const loadPolyclinics = async () => {
    polyclinicsError.value = ''
    try {
      const response = await polyclinicService.getPolyclinics({ is_active: true, per_page: 100 })
      const payload = response?.data ?? response
      polyclinics.value = normalizePolyclinicLookup(payload)
    } catch (err) {
      polyclinicsError.value = classifyBillingApiError(err, 'Gagal memuat daftar poliklinik.')
      polyclinics.value = []
    }
  }

  const fetchBillings = async (options) => {
    const result = await crud.fetchItems(options)
    if (result?.ok) {
      const rows = crud.items.value
      const anyPaymentEnabled = rows.some((row) => row.payment_enabled === true)
      serverPaymentEnabled.value = anyPaymentEnabled
      serverReadOnlyMode.value = !anyPaymentEnabled
    }
    return result
  }

  const pageVerifiedSubtotal = computed(() =>
    crud.items.value.reduce((acc, item) => acc + (Number(item.verified_subtotal ?? item.total_amount) || 0), 0),
  )

  const pageRemainingBalance = computed(() =>
    crud.items.value.reduce((acc, item) => acc + (Number(item.remaining_balance) || 0), 0),
  )

  const applyFilters = (patch = {}) =>
    crud.setFilters({
      search: crud.filters.search,
      customStartDate: crud.filters.customStartDate,
      customEndDate: crud.filters.customEndDate,
      polyclinic: crud.filters.polyclinic,
      guarantor: crud.filters.guarantor,
      status: crud.filters.status,
      ...patch,
    })

  const resetFilters = () => {
    sort.key = ''
    sort.direction = 'asc'
    return crud.setFilters({
      search: '',
      customStartDate: '',
      customEndDate: '',
      polyclinic: 'Semua Poliklinik',
      guarantor: 'Semua Jenis Penjamin',
      status: 'Semua',
    })
  }

  const setSort = (key) => {
    if (sort.key === key) {
      if (sort.direction === 'asc') {
        sort.direction = 'desc'
      } else {
        sort.key = ''
        sort.direction = 'asc'
      }
    } else {
      sort.key = key
      sort.direction = 'asc'
    }
    crud.meta.page = 1
    return fetchBillings()
  }

  const setPage = (page) => {
    if (page < 1 || page > crud.meta.lastPage || page === crud.meta.page) return Promise.resolve()
    crud.meta.page = page
    return fetchBillings()
  }

  const setPerPage = (perPage) => {
    crud.meta.perPage = Number(perPage) || 10
    crud.meta.page = 1
    return fetchBillings()
  }

  const fetchBillingDetail = async (visitId) => {
    if (!visitId) {
      return { success: false, status: 400, message: 'Identifier kunjungan (visit_id) tidak valid.' }
    }
    try {
      const response = await billingService.getBilling(visitId)
      const detail = extractValidBillingDetail(response)
      return { success: true, data: detail }
    } catch (err) {
      return {
        success: false,
        status: err?.response?.status ?? null,
        message: classifyBillingApiError(err, 'Gagal memuat rincian tagihan kunjungan.'),
      }
    }
  }

  const blockedReadOnlyResult = () => ({
    success: false,
    disabled: true,
    readOnly: true,
    message: BILLING_READ_ONLY_MESSAGE,
  })

  return {
    items: crud.items,
    billingList: crud.items,
    meta: crud.meta,
    filters: crud.filters,
    sort,
    loading: crud.loading,
    loadError: crud.loadError,
    refreshError: crud.refreshError,
    polyclinics,
    polyclinicsError,
    readOnlyMode: serverReadOnlyMode,
    paymentEnabled: serverPaymentEnabled,
    pageVerifiedSubtotal,
    pageRemainingBalance,
    loadPolyclinics,
    fetchBillings,
    fetchBillingDetail,
    applyFilters,
    resetFilters,
    setSort,
    setPage,
    setPerPage,
    processPayment: blockedReadOnlyResult,
    verifyBill: blockedReadOnlyResult,
    settleRemainder: blockedReadOnlyResult,
    notifyClinic: blockedReadOnlyResult,
    saveBillOrders: blockedReadOnlyResult,
  }
}
