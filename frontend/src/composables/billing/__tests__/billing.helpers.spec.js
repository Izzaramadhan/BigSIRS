import { describe, expect, it } from 'vitest'
import {
  buildBillingListParams,
  classifyBillingApiError,
  computeOrderLineTotal,
  extractValidBillingDetail,
  formatBillingTimeWithSeconds,
  formatGuarantorShort,
  getBillingPaymentTone,
  normalizeBillingRecord,
  summarizeBillingItems,
  verifiedBillingPriceOrNull,
} from '../billing.helpers'

describe('billing.helpers', () => {
  it('verifiedBillingPriceOrNull keeps non-negative integers and rejects null/empty/NaN', () => {
    expect(verifiedBillingPriceOrNull(null)).toBeNull()
    expect(verifiedBillingPriceOrNull('')).toBeNull()
    expect(verifiedBillingPriceOrNull(-500)).toBeNull()
    expect(verifiedBillingPriceOrNull(0)).toBe(0)
    expect(verifiedBillingPriceOrNull('150000.4')).toBe(150000)
  })

  it('builds billing query parameters omitting default "Semua ..." filter values', () => {
    expect(
      buildBillingListParams({
        page: 3,
        perPage: 25,
        search: '  INV-RJ-001 ',
        sortKey: 'waktu',
        sortDirection: 'desc',
        filters: {
          customStartDate: '2026-12-01',
          customEndDate: '2026-12-01',
          polyclinic: 'Semua Poliklinik',
          guarantor: 'BPJS Kesehatan',
          status: 'Belum Bayar',
        },
      }),
    ).toEqual({
      page: 3,
      per_page: 25,
      q: 'INV-RJ-001',
      date_from: '2026-12-01',
      date_to: '2026-12-01',
      guarantor: 'BPJS Kesehatan',
      status: 'Belum Bayar',
      sort_by: 'waktu',
      sort_direction: 'desc',
    })
  })

  it('computeOrderLineTotal and summarizeBillingItems separate verified amounts from unpriced items', () => {
    const items = [
      { id: '1', price: 100000, qty: 2, discount: 0, subtotal: 200000, pricing_status: 'verified' },
      { id: '2', price: null, qty: 1, subtotal: null, pricing_status: 'unpriced', is_verified_price: false },
    ]
    expect(computeOrderLineTotal(items[0])).toBe(200000)
    expect(computeOrderLineTotal(items[1])).toBeNull()
    expect(summarizeBillingItems(items)).toEqual({
      verifiedSubtotal: 200000,
      unpricedCount: 1,
      verifiedCount: 1,
      totalItems: 2,
    })
  })

  it('enforces read-only defaults on normalized billing records when payment_enabled is absent or false', () => {
    const row = normalizeBillingRecord({
      id: 21,
      visit_id: 21,
      verified_subtotal: 150000,
      recorded_discount: 10000,
      paid_amount: 50000,
    })
    expect(row.read_only_mode).toBe(true)
    expect(row.payment_enabled).toBe(false)
    expect(row.remaining_balance).toBe(90000)
  })

  it('validates detail payload and classifies network/403/404 errors', () => {
    expect(() => extractValidBillingDetail({})).toThrow('tidak ditemukan')
    expect(extractValidBillingDetail({ data: { visit_id: 88, patient_name: 'Budi' } }).patient_name).toBe('Budi')
    expect(classifyBillingApiError(new Error('Network Error'))).toContain('Gagal terhubung ke server backend')
    expect(classifyBillingApiError({ response: { status: 403, data: { message: 'Ditolak' } } })).toBe('Ditolak')
    expect(classifyBillingApiError({ response: { status: 404, data: {} } })).toContain('tidak ditemukan')
    expect(formatBillingTimeWithSeconds('08:30 WIB')).toBe('08:30:00')
    expect(formatGuarantorShort('Tunai Umum')).toBe('UMUM')
    expect(getBillingPaymentTone('Lunas')).toBe('success')
  })
})
