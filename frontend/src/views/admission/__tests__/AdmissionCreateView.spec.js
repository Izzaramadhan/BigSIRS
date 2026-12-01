import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { useToast } from '@/composables/core/useToast'
import admissionService from '@/services/admission/admission.service'
import lookupService from '@/services/core/lookup.service'
import { polyclinicService } from '@/services/master-data/polyclinic'
import patientService from '@/services/registration/patient.service'
import AdmissionCreateView from '../AdmissionCreateView.vue'

const mockPush = vi.fn()
let mockRoute = { query: { patient_id: '176' } }

vi.mock('vue-router', async (importOriginal) => {
  const actual = await importOriginal()
  return {
    ...actual,
    useRouter: () => ({ push: mockPush }),
    useRoute: () => mockRoute,
  }
})

vi.mock('@/services/registration/patient.service', () => ({
  default: {
    get: vi.fn(),
    getAdmissions: vi.fn(),
  },
}))

vi.mock('@/services/admission/admission.service', () => ({
  default: {
    create: vi.fn(),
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

const dummyPatient = {
  id: 176,
  medical_record_number: '0000176',
  nik: '3404011205900001',
  name: 'SRI AYU LESTARI',
  birth_date: '1997-04-12',
  gender: 'P',
  address: 'Jl. Kesehatan No. 12 Yogyakarta',
  phone: '081234567890',
  emergency_contact: {
    name: 'Hartono Sujiwo',
    relationship: 'Orang Tua',
    phone: '081234567890',
    address: 'Jl. Kaliurang KM 9',
  },
}

const dummyGuarantors = [
  { id: 2, name: 'UMUM', type: 'self_pay', is_active: true },
  { id: 3, name: 'BPJS Kesehatan', type: 'bpjs', is_active: true },
  { id: 4, name: 'Asuransi Mandiri Inhealth', type: 'private_insurance', is_active: true },
]

const dummyPolyclinics = [
  { id: 10, name: 'Poliklinik Penyakit Dalam', is_active: true, service_type: { name: 'Rawat Jalan' } },
  { id: 11, name: 'Poliklinik Mata', is_active: true, service_type: { name: 'Rawat Jalan' } },
]

const dummyReferralSources = [
  { id: 1, name: 'FKT Primer / Puskesmas', code: 'FKTP' },
  { id: 2, name: 'RS Rujukan Lain', code: 'RS' },
  { id: 3, name: 'Datang Sendiri', code: 'SELF' },
]

const dummyDoctors = [
  { id: 101, name: 'dr. Budi Santoso, Sp.PD', specialization: { name: 'Penyakit Dalam' } },
  { id: 102, name: 'dr. Anisa Rahma, Sp.PD', specialization: { name: 'Penyakit Dalam' } },
]

function mountCreateView() {
  return mount(AdmissionCreateView, {
    global: {
      stubs: {
        Teleport: true,
      },
    },
  })
}

describe('AdmissionCreateView (Formulir Admisi Rawat Jalan)', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    useToast().clear()
    mockRoute = { query: { patient_id: '176' } }

    patientService.get.mockResolvedValue({ data: dummyPatient })
    patientService.getAdmissions.mockResolvedValue({ data: [] })
    lookupService.getGuarantors.mockResolvedValue(dummyGuarantors)
    lookupService.getReferralSources.mockResolvedValue(dummyReferralSources)
    polyclinicService.getPolyclinics.mockResolvedValue({ data: { data: dummyPolyclinics } })
    lookupService.getDoctorsByPolyclinic.mockResolvedValue(dummyDoctors)
  })

  afterEach(() => {
    vi.useRealTimers()
  })

  it('memuat kartu DATA PASIEN dan riwayat kunjungan terakhir bila tersedia', async () => {
    patientService.getAdmissions.mockResolvedValueOnce({
      data: [
        {
          id: 90,
          date: '2026-10-12',
          polyclinic: 'Poliklinik Mata',
          doctor: 'dr. Hendra, Sp.M',
          case_type: 'pemeriksaan kasus baru',
        },
      ],
    })

    const wrapper = mountCreateView()
    await flushPromises()

    expect(wrapper.text()).toContain('DATA PASIEN')
    expect(wrapper.text()).toContain('SRI AYU LESTARI')
    expect(wrapper.text()).toContain('0000176')
    expect(wrapper.text()).toContain('Poliklinik Mata')
    expect(wrapper.text()).toContain('dr. Hendra, Sp.M')
    expect(wrapper.text()).toContain('pemeriksaan kasus baru')
  })

  it('mengintegrasikan master Jenis Asuransi, Asal Rujukan, dan menonaktifkan Nama Rujukan untuk Datang Sendiri', async () => {
    const wrapper = mountCreateView()
    await flushPromises()

    const guarantorSelect = wrapper.find('select#admission-guarantor')
    expect(guarantorSelect.text()).toContain('UMUM')
    expect(guarantorSelect.text()).toContain('BPJS Kesehatan')
    expect(guarantorSelect.text()).toContain('Asuransi Mandiri Inhealth')

    const referralSelect = wrapper.find('select#admission-referral-source')
    const referralNameInput = wrapper.find('input#admission-referral-name')

    await referralSelect.setValue(3)
    expect(referralNameInput.attributes('disabled')).toBeDefined()

    await referralSelect.setValue(1)
    expect(referralNameInput.attributes('disabled')).toBeUndefined()
  })

  it('memuat dokter secara dinamis saat poliklinik dipilih dan menangani Kondisi A/B/C + perubahan waktu', async () => {
    const wrapper = mountCreateView()
    await flushPromises()

    const clinicSelect = wrapper.find('select#admission-clinic')
    const doctorSelect = wrapper.find('select#admission-doctor')
    expect(doctorSelect.attributes('disabled')).toBeDefined()

    await clinicSelect.setValue(10)
    await flushPromises()
    expect(doctorSelect.attributes('disabled')).toBeUndefined()
    expect(doctorSelect.text()).toContain('dr. Budi Santoso, Sp.PD')

    // Perubahan datetime memuat ulang dokter
    await wrapper.find('input#admission-datetime').setValue('18-11-2026 09:00:00')
    await flushPromises()
    expect(lookupService.getDoctorsByPolyclinic).toHaveBeenLastCalledWith(10, {
      date: '18-11-2026 09:00:00',
    })

    // Kondisi A
    const condA = []
    condA.meta = { has_assigned_doctors: false, total_assigned_doctors: 0 }
    lookupService.getDoctorsByPolyclinic.mockResolvedValueOnce(condA)
    await clinicSelect.setValue(11)
    await flushPromises()
    expect(wrapper.find('[data-testid="doctor-notice-condition-a"]').exists()).toBe(true)

    // Kondisi B
    const condB = []
    condB.meta = { has_assigned_doctors: true, available_on_schedule: 0 }
    lookupService.getDoctorsByPolyclinic.mockResolvedValueOnce(condB)
    await clinicSelect.setValue(10)
    await flushPromises()
    expect(wrapper.find('[data-testid="doctor-notice-condition-b"]').exists()).toBe(true)

    // Kondisi C + Retry
    lookupService.getDoctorsByPolyclinic.mockRejectedValueOnce(new Error('Network error'))
    await clinicSelect.setValue(11)
    await flushPromises()
    expect(wrapper.find('[data-testid="doctor-notice-condition-c"]').exists()).toBe(true)

    lookupService.getDoctorsByPolyclinic.mockResolvedValueOnce(dummyDoctors)
    await wrapper.find('.btn-retry-doctor').trigger('click')
    await flushPromises()
    expect(doctorSelect.attributes('disabled')).toBeUndefined()
  })

  it('menampilkan tepat 3 opsi jenis kasus, pre-fill kontak keluarga, dan status jujur SATUSEHAT / DU KOAS', async () => {
    const wrapper = mountCreateView()
    await flushPromises()

    const options = wrapper.findAll('select#admission-case-type option')
    expect(options.map((o) => o.attributes('value'))).toEqual([
      'pemeriksaan kasus baru',
      'perawatan lanjutan',
      'riwayat penyakit kronis/akut',
    ])

    expect(wrapper.find('input#admission-family-name').element.value).toBe('Hartono Sujiwo')
    expect(wrapper.find('input#admission-family-relationship').element.value).toBe('Orang Tua')
    expect(wrapper.find('input#admission-family-phone').element.value).toBe('081234567890')
    expect(wrapper.find('input#admission-family-address').element.value).toBe('Jl. Kaliurang KM 9')

    expect(wrapper.text()).toContain('Platform SATUSEHAT (Kemenkes)')
    expect(wrapper.text()).toContain('Belum Terkonfigurasi')
    expect(wrapper.text()).toContain('Booking DU KOAS')
    expect(wrapper.text()).toContain('Tidak Aktif')
  })

  it('memblokir pengiriman jika pasien memiliki tunggakan billing', async () => {
    patientService.get.mockResolvedValueOnce({
      data: {
        ...dummyPatient,
        has_unpaid_bills: true,
        unpaid_billing_message: 'Pasien ini belum lunas pembayaran. Silahkan lakukan pembayaran di Billing.',
      },
    })

    const wrapper = mountCreateView()
    await flushPromises()

    expect(wrapper.find('.unpaid-warning-banner').exists()).toBe(true)
    expect(wrapper.find('button.btn-admit').attributes('disabled')).toBeDefined()
  })

  it('menyimpan admisi sukses dengan idempotency_key dan DU KOAS serta mencegah submit ganda', async () => {
    vi.useFakeTimers()
    let resolveSubmit
    admissionService.create.mockImplementationOnce(
      () =>
        new Promise((resolve) => {
          resolveSubmit = resolve
        }),
    )

    const wrapper = mountCreateView()
    await flushPromises()

    await wrapper.find('select#admission-clinic').setValue(10)
    await flushPromises()
    await wrapper.find('select#admission-doctor').setValue(101)
    await wrapper.find('input#admission-family-phone').setValue('089999888777')
    await wrapper.find('input[type="radio"][value="setuju"]').setChecked(true)
    await wrapper.find('input#dukoas-search').setValue('BKG-2026-999')
    await wrapper.find('.btn-action-cari').trigger('click')
    vi.advanceTimersByTime(400)
    await flushPromises()

    const form = wrapper.find('form')
    form.trigger('submit.prevent')
    await wrapper.vm.$nextTick()
    form.trigger('submit.prevent')
    await wrapper.vm.$nextTick()

    expect(admissionService.create).toHaveBeenCalledTimes(1)
    expect(wrapper.find('button.btn-admit').text()).toContain('Menyimpan Admisi...')

    const payload = admissionService.create.mock.calls[0][0]
    expect(payload.patient_id).toBe(176)
    expect(payload.polyclinic_id).toBe(10)
    expect(payload.doctor_id).toBe(101)
    expect(payload.satusehat_consent).toBe('setuju')
    expect(payload.kode_booking).toBe('BKG-2026-999')
    expect(payload.idempotency_key).toMatch(/^adm_\d+_[a-z0-9]+$/)
    expect(payload.emergency_contact.phone).toBe('089999888777')

    resolveSubmit({ message: 'Admisi rawat jalan berhasil didaftarkan.', data: { id: 501 } })
    await flushPromises()

    expect(wrapper.find('button.btn-admit').text()).toContain('Tersimpan')
    expect(useToast().toasts.value.some((t) => t.title === 'Admisi Berhasil Didaftarkan')).toBe(true)

    vi.advanceTimersByTime(1300)
    expect(mockPush).toHaveBeenCalledWith('/admisi')
  })

  it('menghubungkan error 422 ke field (aria-invalid) dan mempertahankan semua input saat 422, 409, 500, dan jaringan gagal', async () => {
    const wrapper = mountCreateView()
    await flushPromises()

    await wrapper.find('select#admission-guarantor').setValue(3)
    const insuranceInput = wrapper.find('input#admission-insurance-number')
    await insuranceInput.setValue('12345')
    await wrapper.find('.btn-action-cek').trigger('click')
    expect(wrapper.find('.bpjs-warning-box').text()).toContain('No.Kartu Tidak Sesuai')

    await wrapper.find('select#admission-clinic').setValue(10)
    await flushPromises()
    await wrapper.find('select#admission-doctor').setValue(101)
    const phoneInput = wrapper.find('input#admission-family-phone')
    await phoneInput.setValue('08111222333')

    // 422 validation error
    admissionService.create.mockRejectedValueOnce({
      response: {
        status: 422,
        data: {
          message: 'Validasi gagal pada isian formulir.',
          errors: {
            doctor_id: ['Dokter tidak memiliki jadwal praktik pada klinik dan waktu ini.'],
            insurance_number: ['Nomor asuransi tidak valid.'],
          },
        },
      },
    })
    await wrapper.find('form').trigger('submit.prevent')
    await flushPromises()

    expect(wrapper.find('select#admission-doctor').attributes('aria-invalid')).toBe('true')
    expect(insuranceInput.attributes('aria-invalid')).toBe('true')
    expect(wrapper.text()).toContain('Dokter tidak memiliki jadwal praktik pada klinik dan waktu ini.')
    expect(wrapper.text()).toContain('Nomor asuransi tidak valid.')
    expect(phoneInput.element.value).toBe('08111222333')
    expect(mockPush).not.toHaveBeenCalled()

    // 409 conflict
    admissionService.create.mockRejectedValueOnce({
      response: { status: 409, data: { message: 'Kunjungan duplikat terdeteksi.' } },
    })
    await wrapper.find('form').trigger('submit.prevent')
    await flushPromises()
    expect(useToast().toasts.value.some((t) => t.title === 'Konflik Data Admisi')).toBe(true)

    // 500 error & network error
    admissionService.create.mockRejectedValueOnce({
      response: { status: 500, data: { message: 'Kesalahan basis data.' } },
    })
    await wrapper.find('form').trigger('submit.prevent')
    await flushPromises()
    expect(useToast().toasts.value.some((t) => t.title === 'Kesalahan Server')).toBe(true)

    admissionService.create.mockRejectedValueOnce(new Error('Network Error'))
    await wrapper.find('form').trigger('submit.prevent')
    await flushPromises()
    expect(useToast().toasts.value.some((t) => t.title === 'Gangguan Koneksi')).toBe(true)
    expect(phoneInput.element.value).toBe('08111222333')
    expect(mockPush).not.toHaveBeenCalled()
  })

  it('menangani parameter patient_id tidak valid dan error 404 tanpa fallback dummy', async () => {
    mockRoute = { query: { patient_id: 'invalid-id' } }
    const wrapperInvalid = mountCreateView()
    await flushPromises()
    expect(patientService.get).not.toHaveBeenCalled()
    expect(wrapperInvalid.text()).toContain('Parameter Pasien Tidak Valid')

    mockRoute = { query: { patient_id: '99999' } }
    patientService.get.mockRejectedValueOnce({
      response: { status: 404, data: { message: 'Pasien tidak ditemukan di server.' } },
    })
    const wrapper404 = mountCreateView()
    await flushPromises()
    expect(wrapper404.text()).toContain('Pasien tidak ditemukan di server.')
  })
})
