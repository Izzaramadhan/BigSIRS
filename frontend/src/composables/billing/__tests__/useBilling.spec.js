import { beforeEach, describe, expect, it, vi } from 'vitest'
import { useBilling } from '../useBilling'
import { billingService } from '@/services/billing/billing.service'
import { polyclinicService } from '@/services/master-data/polyclinic'

vi.mock('@/services/billing/billing.service', () => ({
  billingService: {
    list: vi.fn(),
    get: vi.fn(),
    getBillings: vi.fn(),
    getBilling: vi.fn(),
  },
}))

vi.mock('@/services/master-data/polyclinic', () => ({
  polyclinicService: {
    getPolyclinics: vi.fn(),
  },
}))

const sampleApiBills = [
  {
    id: 101,
    visit_id: 101,
    queue_number: '001',
    service_date: '2026-11-20',
    service_time: '09:15 WIB',
    patient_name: 'Siti Aminah',
    medical_record_number: '000901',
    gender: 'P',
    birth_date: '1990-01-01',
    polyclinic: 'Poli Penyakit Dalam',
    doctor: 'dr. Budi Santoso',
    guarantor_type: 'UMUM',
    guarantor_detail: 'UMUM',
    exam_status: 'Sedang Dilayani',
    pharmacy_status: 'Menunggu Obat',
    status: 'Belum Bayar',
    verified_subtotal: 150000,
    total_amount: 150000,
    recorded_discount: 0,
    paid_amount: 0,
    remaining_balance: 150000,
    unpriced_item_count: 1,
    item_count: 2,
    read_only_mode: true,
    payment_enabled: false,
  },
  {
    id: 102,
    visit_id: 102,
    queue_number: '002',
    service_date: '2026-11-20',
    service_time: '10:00 WIB',
    patient_name: 'Rudi Hartono',
    medical_record_number: '000902',
    gender: 'L',
    birth_date: '1985-02-02',
    polyclinic: 'Poliklinik Bedah',
    doctor: 'dr. Andi Wijaya',
    guarantor_type: 'BPJS Kesehatan',
    guarantor_detail: 'BPJS PBI',
    exam_status: 'Sudah Dilayani',
    pharmacy_status: 'Sudah Diterima',
    status: 'Lunas',
    verified_subtotal: 250000,
    total_amount: 250000,
    recorded_discount: 0,
    paid_amount: 250000,
    remaining_balance: 0,
    unpriced_item_count: 0,
    item_count: 1,
    read_only_mode: true,
    payment_enabled: false,
  },
]

function paginatedPayload(data = [], metaOverrides = {}) {
  return {
    data,
    meta: {
      current_page: 1,
      last_page: 2,
      per_page: 10,
      total: 12,
      from: data.length > 0 ? 1 : null,
      to: data.length > 0 ? data.length : null,
      read_only_mode: true,
      payment_enabled: false,
      ...metaOverrides,
    },
  }
}

describe('useBilling', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    billingService.list.mockResolvedValue(paginatedPayload(sampleApiBills))
    billingService.getBilling.mockResolvedValue({
      data: {
        ...sampleApiBills[0],
        items: [
          {
            id: 'TDK-1',
            jenis: 'TND',
            name: 'Konsultasi Dokter',
            qty: 1,
            price: 150000,
            discount: 0,
            subtotal: 150000,
            is_verified_price: true,
            pricing_status: 'verified',
            status: 'Belum Bayar',
          },
          {
            id: 'RSP-1',
            jenis: 'RSP',
            name: 'Amoxicillin 500mg',
            qty: 10,
            price: null,
            subtotal: null,
            is_verified_price: false,
            pricing_status: 'unpriced',
            status: 'Belum Bayar',
          },
        ],
      },
    })
    polyclinicService.getPolyclinics.mockResolvedValue({
      data: { data: [{ id: 1, name: 'Poli Penyakit Dalam' }, { id: 2, name: 'Poliklinik Bedah' }] },
    })
  })

  it('starts empty without mock catalogs or fake records before fetching server API', () => {
    const billing = useBilling()
    expect(billing.items.value).toEqual([])
    expect(billing.meta.total).toBe(0)
    expect(billing.readOnlyMode.value).toBe(true)
    expect(billing.paymentEnabled.value).toBe(false)
    expect(billing.mockBillingOrderCatalogs).toBeUndefined()
    expect(billing.mockDoctors).toBeUndefined()
  })

  it('validates strict { data, meta } pagination and server verified totals', async () => {
    const billing = useBilling()
    await billing.loadPolyclinics()
    const res = await billing.fetchBillings()

    expect(res.ok).toBe(true)
    expect(billing.loadError.value).toBe('')
    expect(billing.items.value).toHaveLength(2)
    expect(billing.meta.total).toBe(12)
    expect(billing.meta.lastPage).toBe(2)
    expect(billing.pageVerifiedSubtotal.value).toBe(400000)
    expect(billing.pageRemainingBalance.value).toBe(150000)
  })

  it('rejects partial meta ({ total: 20 }) and plain array instead of inventing single-page pagination', async () => {
    billingService.list.mockResolvedValueOnce({
      data: [{ id: 1, patient_name: 'Tanpa Meta Lengkap' }],
      meta: { total: 20 },
    })

    const billing = useBilling()
    const res = await billing.fetchBillings()

    expect(res.ok).toBe(false)
    expect(billing.items.value).toEqual([])
    expect(billing.loadError.value).toContain('{ data, meta }')

    billingService.list.mockResolvedValueOnce([{ id: 2, patient_name: 'Array Polos' }])
    const res2 = await billing.fetchBillings()
    expect(res2.ok).toBe(false)
    expect(billing.items.value).toEqual([])
  })

  it('accepts empty Laravel page with from: null and to: null cleanly', async () => {
    billingService.list.mockResolvedValueOnce(
      paginatedPayload([], { total: 0, last_page: 1, from: null, to: null }),
    )

    const billing = useBilling()
    const res = await billing.fetchBillings()

    expect(res.ok).toBe(true)
    expect(billing.loadError.value).toBe('')
    expect(billing.items.value).toEqual([])
    expect(billing.meta.total).toBe(0)
  })

  it('ignores stale out-of-order search/filter responses', async () => {
    let resolveSlow
    billingService.list
      .mockImplementationOnce(
        () =>
          new Promise((resolve) => {
            resolveSlow = resolve
          }),
      )
      .mockResolvedValueOnce(
        paginatedPayload([{ ...sampleApiBills[1], patient_name: 'Rudi Terbaru' }], {
          total: 1,
          last_page: 1,
        }),
      )

    const billing = useBilling()
    const first = billing.fetchBillings()
    const second = billing.applyFilters({ search: 'Rudi' })

    await second
    expect(billing.items.value.map((r) => r.patient_name)).toEqual(['Rudi Terbaru'])

    resolveSlow(paginatedPayload([{ ...sampleApiBills[0], patient_name: 'Respon Lambat' }]))
    await first
    expect(billing.items.value.map((r) => r.patient_name)).toEqual(['Rudi Terbaru'])
  })

  it('fetches itemized detail and preserves read-only guard on payment and claim verification actions', async () => {
    const billing = useBilling()
    await billing.fetchBillings()
    const detail = await billing.fetchBillingDetail(101)

    expect(detail.success).toBe(true)
    expect(detail.data.items[0].price).toBe(150000)
    expect(detail.data.items[1].price).toBeNull()

    expect(billing.processPayment(101, { amount: 150000 })).toEqual(
      expect.objectContaining({ success: false, disabled: true, readOnly: true }),
    )
    expect(billing.verifyBill(101)).toEqual(
      expect.objectContaining({ success: false, disabled: true, readOnly: true }),
    )
    expect(billing.settleRemainder(101)).toEqual(
      expect.objectContaining({ success: false, disabled: true, readOnly: true }),
    )
    expect(billing.items.value[0].status).toBe('Belum Bayar')
  })
})
