import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { useToast } from '@/composables/core/useToast'
import { billingService } from '@/services/billing/billing.service'
import { polyclinicService } from '@/services/master-data/polyclinic'
import BillingView from '../BillingView.vue'
import BillingOrderView from '../BillingOrderView.vue'

const mockPush = vi.fn()
const mockRoute = { params: { id: '2101' } }

vi.mock('vue-router', async (importOriginal) => {
  const actual = await importOriginal()
  return {
    ...actual,
    useRouter: () => ({ push: mockPush }),
    useRoute: () => mockRoute,
  }
})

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

const sampleBills = [
  {
    id: 2101,
    visit_id: 2101,
    invoice_number: 'INV-RJ-2101',
    visit_number: 'VIS-2101',
    queue_number: '001',
    service_date: '2026-11-05',
    service_time: '08:30 WIB',
    patient_name: 'Ahmad Pratama',
    medical_record_number: '000241',
    gender: 'L',
    birth_date: '1986-04-20',
    polyclinic: 'Poli Penyakit Dalam',
    doctor: 'dr. Budi Santoso',
    guarantor_type: 'UMUM',
    guarantor_detail: 'UMUM',
    exam_status: 'Sudah Dilayani',
    pharmacy_status: 'Tidak Ada Resep',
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
    id: 2102,
    visit_id: 2102,
    invoice_number: 'INV-RJ-2102',
    visit_number: 'VIS-2102',
    queue_number: '002',
    service_date: '2026-11-20',
    service_time: '09:45 WIB',
    patient_name: 'Siti Rahmawati',
    medical_record_number: '000242',
    gender: 'P',
    birth_date: '1992-08-15',
    polyclinic: 'Poliklinik Bedah',
    doctor: 'dr. Hendra',
    guarantor_type: 'BPJS Kesehatan',
    guarantor_detail: 'BPJS Kesehatan',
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

function paginatedResponse(data = [], metaOverrides = {}) {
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

describe('BillingView & BillingOrderView (Migrasi Design System & Fase Baca Saja)', () => {
  const toast = useToast()

  beforeEach(() => {
    vi.clearAllMocks()
    toast.clear()
    billingService.list.mockResolvedValue(paginatedResponse(sampleBills))
    billingService.getBilling.mockResolvedValue({
      data: {
        ...sampleBills[0],
        items: [
          {
            id: 'TDK-1',
            order_date: '2026-11-05',
            jenis: 'TND',
            name: 'Konsultasi Dokter Spesialis',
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
            order_date: '2026-11-05',
            jenis: 'RSP',
            name: 'Paracetamol 500mg',
            qty: 10,
            price: null,
            discount: 0,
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

  afterEach(() => {
    toast.clear()
  })

  it('BillingView renders strict paginated list, server page totals, unpriced warnings & read-only guard', async () => {
    const wrapper = mount(BillingView, { global: { stubs: { Teleport: true } } })
    await flushPromises()

    expect(wrapper.text()).toContain('Billing Rawat Jalan')
    expect(wrapper.text()).toContain('Mode Baca Saja')
    expect(wrapper.text()).toContain('Ahmad Pratama')
    expect(wrapper.text()).toContain('1 item belum bertarif')
    expect(wrapper.text()).toContain('Rp 400.000')
    expect(wrapper.text()).toContain('Menampilkan 1–2 dari 12 data')

    await wrapper.find('button[aria-label="Buka rincian tagihan Ahmad Pratama"]').trigger('click')
    expect(mockPush).toHaveBeenCalledWith({
      name: 'clinical.billing-order',
      params: { id: 2101 },
    })

    // Preview modal keeps payment & verification disabled on read-only phase
    await wrapper.find('button[aria-label="Pratinjau cepat Ahmad Pratama"]').trigger('click')
    expect(wrapper.text()).toContain('Rincian Tagihan Kunjungan')
    const verifyBtn = wrapper.findAll('button').find((b) => b.text().includes('Verifikasi Klaim'))
    const payBtn = wrapper.findAll('button').find((b) => b.text().includes('Pembayaran'))
    expect(verifyBtn.attributes('disabled')).toBeDefined()
    expect(payBtn.attributes('disabled')).toBeDefined()
  })

  it('BillingView rejects partial pagination metadata with retry UI and accepts Laravel empty page', async () => {
    billingService.list
      .mockResolvedValueOnce({ data: [{ id: 1, patient_name: 'Invalid Meta' }], meta: { total: 20 } })
      .mockResolvedValueOnce(paginatedResponse([], { total: 0, last_page: 1, from: null, to: null }))

    const wrapper = mount(BillingView, { global: { stubs: { Teleport: true } } })
    await flushPromises()

    expect(wrapper.text()).toContain('Gagal memuat data tagihan dari server.')
    expect(wrapper.text()).not.toContain('Invalid Meta')

    await wrapper.findAll('button').find((b) => b.text().includes('Coba Lagi')).trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('Belum ada data tagihan rawat jalan.')
  })

  it('BillingOrderView loads server items, displays padded Indo dates & unpriced badges, and enforces read-only tabs & actions', async () => {
    const wrapper = mount(BillingOrderView, { global: { stubs: { Teleport: true } } })
    await flushPromises()

    expect(billingService.getBilling).toHaveBeenCalledWith('2101')
    expect(wrapper.text()).toContain('Ahmad Pratama')
    expect(wrapper.text()).toContain('05 November 2026')
    expect(wrapper.text()).toContain('Konsultasi Dokter Spesialis')
    expect(wrapper.text()).toContain('Tarif Belum Tersedia')
    expect(wrapper.text()).toContain('1/2 item')
    expect(wrapper.text()).toContain('Rp 150.000')

    const payBtn = wrapper.findAll('button').find((b) => b.text().includes('Proses Pembayaran'))
    const verifyBtn = wrapper.findAll('button').find((b) => b.text().includes('Verifikasi Klaim'))
    expect(payBtn.attributes('disabled')).toBeDefined()
    expect(verifyBtn.attributes('disabled')).toBeDefined()

    // Switch to category tab without mocks
    await wrapper.findAll('[role="tab"]').find((t) => t.text().includes('Resep')).trigger('click')
    expect(wrapper.text()).toContain('Paracetamol 500mg')
    expect(wrapper.text()).toContain('1 Belum Bertarif')
    expect(wrapper.text()).toContain('Mode Baca Saja')

    // Empty category tab
    await wrapper.findAll('[role="tab"]').find((t) => t.text().includes('Laboratorium')).trigger('click')
    expect(wrapper.text()).toContain('Belum ada item laboratorium')
  })

  it('BillingOrderView displays error alert with Muat Ulang retry when API fails', async () => {
    billingService.getBilling
      .mockRejectedValueOnce({ response: { status: 404, data: { message: 'Kunjungan billing tidak ditemukan.' } } })
      .mockResolvedValueOnce({ data: { ...sampleBills[0], items: [] } })

    const wrapper = mount(BillingOrderView, { global: { stubs: { Teleport: true } } })
    await flushPromises()

    expect(wrapper.text()).toContain('Gagal Memuat Rincian Tagihan')
    expect(wrapper.text()).toContain('Kunjungan billing tidak ditemukan.')

    await wrapper.findAll('button').find((b) => b.text().includes('Muat Ulang')).trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('Ahmad Pratama')
  })
})
