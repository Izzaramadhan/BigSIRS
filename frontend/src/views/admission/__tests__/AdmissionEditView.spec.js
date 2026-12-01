import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { useToast } from '@/composables/core/useToast'
import admissionService from '@/services/admission/admission.service'
import lookupService from '@/services/core/lookup.service'
import { polyclinicService } from '@/services/master-data/polyclinic'
import patientService from '@/services/registration/patient.service'
import AdmissionEditView from '../AdmissionEditView.vue'

const mockPush = vi.fn()
let mockRoute = { params: { id: '44' }, query: {} }

vi.mock('vue-router', async (importOriginal) => {
  const actual = await importOriginal()
  return {
    ...actual,
    useRouter: () => ({ push: mockPush }),
    useRoute: () => mockRoute,
  }
})

vi.mock('@/services/admission/admission.service', () => ({
  default: {
    get: vi.fn(),
    update: vi.fn(),
  },
}))

vi.mock('@/services/registration/patient.service', () => ({
  default: {
    get: vi.fn(),
  },
}))

vi.mock('@/services/core/lookup.service', () => ({
  default: {
    getGuarantors: vi.fn(),
    getReferralSources: vi.fn(),
    getDoctorsByPolyclinic: vi.fn(),
  },
}))

vi.mock('@/services/master-data/polyclinic', () => ({
  polyclinicService: {
    getPolyclinics: vi.fn(),
  },
}))

const mockGuarantors = [
  { id: 2, name: 'UMUM', type: 'self_pay', is_active: true },
  { id: 3, name: 'BPJS Kesehatan', type: 'bpjs', is_active: true },
]

const mockPolyclinics = [
  { id: 10, name: 'Poli Penyakit Dalam', is_active: true, service_type: { name: 'Rawat Jalan' } },
  { id: 11, name: 'Poli Anak', is_active: true, service_type: { name: 'Rawat Jalan' } },
]

const mockDoctors = [
  { id: 101, name: 'dr. Budi Santoso, Sp.PD' },
  { id: 102, name: 'dr. Anisa, Sp.PD' },
]

function buildAdmissionDetail(overrides = {}) {
  return {
    data: {
      id: 44,
      visit_id: 91,
      patient_id: 176,
      patient: {
        id: 176,
        name: 'SRI AYU LESTARI',
        medical_record_number: '0000176',
        nik: '3404011205900001',
        gender: 'P',
        birth_date: '1997-04-12',
        phone: '08123456789',
        address: 'Yogyakarta',
        emergency_contact: {
          name: 'Hartono',
          relationship: 'Orang Tua',
          phone: '081234567890',
          address: 'Sleman',
        },
      },
      polyclinic_id: 10,
      polyclinic: { id: 10, name: 'Poli Penyakit Dalam' },
      doctor_id: 101,
      doctor: { id: 101, name: 'dr. Budi Santoso, Sp.PD' },
      guarantor_id: 3,
      guarantor: { id: 3, name: 'BPJS Kesehatan' },
      insurance_number: '0001234567890',
      admission_date: '2026-11-18',
      admission_time: '09:15:00',
      visit_type: 'rawat-jalan',
      case_type: 'pemeriksaan kasus baru',
      notes: 'Kontrol gula darah',
      can_change_clinic: true,
      ...overrides,
    },
  }
}

function mountEditView() {
  return mount(AdmissionEditView, {
    global: {
      stubs: {
        Teleport: true,
      },
    },
  })
}

describe('AdmissionEditView (Halaman Edit Data Admisi)', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    useToast().clear()
    mockRoute = { params: { id: '44' }, query: {} }

    admissionService.get.mockResolvedValue(buildAdmissionDetail())
    lookupService.getGuarantors.mockResolvedValue(mockGuarantors)
    lookupService.getReferralSources.mockResolvedValue([])
    polyclinicService.getPolyclinics.mockResolvedValue({ data: { data: mockPolyclinics } })
    lookupService.getDoctorsByPolyclinic.mockResolvedValue(mockDoctors)
    patientService.get.mockResolvedValue({ data: buildAdmissionDetail().data.patient })
  })

  afterEach(() => {
    vi.useRealTimers()
  })

  it('memuat detail admisi, penjamin historis nonaktif, dan menampilkan error saat lookup penjamin gagal', async () => {
    admissionService.get.mockResolvedValueOnce(
      buildAdmissionDetail({
        guarantor_id: 99,
        guarantor: { id: 99, name: 'Asuransi Lama Nonaktif' },
      }),
    )
    lookupService.getGuarantors.mockRejectedValueOnce(new Error('Network error'))

    const wrapper = mountEditView()
    await flushPromises()

    expect(wrapper.text()).toContain('SRI AYU LESTARI')
    expect(wrapper.text()).toContain('Asuransi Lama Nonaktif (Nonaktif / Historis)')
    expect(wrapper.text()).toContain('Gagal memuat data penjamin dari Master Data.')

    const retryBtn = wrapper.findAll('button').find((b) => b.text().trim() === 'Muat Ulang')
    expect(retryBtn).toBeTruthy()
    lookupService.getGuarantors.mockResolvedValueOnce(mockGuarantors)
    await retryBtn.trigger('click')
    await flushPromises()

    expect(wrapper.find('select#edit-guarantor').text()).toContain('BPJS Kesehatan')
  })

  it('menampilkan banner pembatasan dan menonaktifkan poliklinik saat can_change_clinic bernilai false', async () => {
    admissionService.get.mockResolvedValueOnce(
      buildAdmissionDetail({
        can_change_clinic: false,
        cannot_change_reason:
          'Pasien sedang dalam proses pemeriksaan klinis di poliklinik. Perubahan poliklinik dibatasi.',
      }),
    )

    const wrapper = mountEditView()
    await flushPromises()

    expect(wrapper.find('.clinic-restriction-banner').exists()).toBe(true)
    expect(wrapper.text()).toContain('Pembatasan Perubahan Pelayanan')
    expect(wrapper.text()).toContain('sedang dalam proses pemeriksaan klinis')
    expect(wrapper.find('select#edit-clinic').attributes('disabled')).toBeDefined()
  })

  it('menghubungkan error 422 ke field dan mempertahankan isian yang diubah, lalu navigasi kembali sesuai query from', async () => {
    vi.useFakeTimers()
    mockRoute = { params: { id: '44' }, query: { from: 'pendaftaran' } }

    const wrapper = mountEditView()
    await flushPromises()

    const notesInput = wrapper.find('textarea#edit-notes')
    const insuranceInput = wrapper.find('input#edit-insurance-number')
    await notesInput.setValue('Diubah operator')
    await insuranceInput.setValue('999888')

    admissionService.update.mockRejectedValueOnce({
      response: {
        status: 422,
        data: {
          message: 'Validasi pembaruan admisi gagal.',
          errors: {
            insurance_number: ['Nomor kartu minimal 13 digit untuk BPJS.'],
            doctor_id: ['Dokter tidak aktif.'],
          },
        },
      },
    })

    await wrapper.find('form').trigger('submit.prevent')
    await flushPromises()

    expect(insuranceInput.attributes('aria-invalid')).toBe('true')
    expect(wrapper.find('select#edit-doctor').attributes('aria-invalid')).toBe('true')
    expect(wrapper.text()).toContain('Nomor kartu minimal 13 digit untuk BPJS.')
    expect(notesInput.element.value).toBe('Diubah operator')
    expect(insuranceInput.element.value).toBe('999888')
    expect(mockPush).not.toHaveBeenCalled()

    // Update valid -> kembali ke /pendaftaran
    admissionService.update.mockResolvedValueOnce({ data: { id: 44 } })
    await wrapper.find('form').trigger('submit.prevent')
    await flushPromises()

    expect(admissionService.update).toHaveBeenLastCalledWith(
      '44',
      expect.objectContaining({
        guarantor_id: 3,
        polyclinic_id: 10,
        doctor_id: 101,
        notes: 'Diubah operator',
      }),
    )
    expect(useToast().toasts.value.some((t) => t.title === 'Admisi Diperbarui')).toBe(true)

    vi.advanceTimersByTime(1000)
    expect(mockPush).toHaveBeenCalledWith('/pendaftaran')
  })

  it('menangani gagal muat 404 pada detail admisi dan menyediakan tombol Coba Lagi', async () => {
    admissionService.get.mockRejectedValueOnce({
      response: { status: 404, data: { message: 'Data admisi #44 tidak ditemukan.' } },
    })

    const wrapper = mountEditView()
    await flushPromises()

    expect(wrapper.text()).toContain('Gagal memuat data admisi.')
    expect(wrapper.text()).toContain('Data admisi #44 tidak ditemukan.')
    expect(wrapper.findAll('button').some((b) => b.text().trim() === 'Coba Lagi')).toBe(true)
  })
})
