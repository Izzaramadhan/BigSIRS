import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { useToast } from '@/composables/core/useToast'
import lookupService from '@/services/core/lookup.service'
import { guarantorsService } from '@/services/master-data/guarantors.service'
import { occupationsService } from '@/services/master-data/occupations.service'
import patientService from '@/services/registration/patient.service'
import PatientEditView from '../PatientEditView.vue'

const mockPush = vi.fn()
vi.mock('vue-router', () => ({
  useRoute: () => ({
    params: { id: '777' },
    query: {},
  }),
  useRouter: () => ({
    push: mockPush,
  }),
}))

vi.mock('@/services/registration/patient.service', () => ({
  default: {
    get: vi.fn(),
    update: vi.fn(),
  },
}))

vi.mock('@/services/core/lookup.service', () => ({
  default: {
    getProvinces: vi.fn(),
    getRegencies: vi.fn(),
    getDistricts: vi.fn(),
    getVillages: vi.fn(),
    getEducations: vi.fn(),
    getOccupations: vi.fn(),
  },
}))

vi.mock('@/services/master-data/guarantors.service', () => ({
  guarantorsService: {
    getGuarantors: vi.fn(),
  },
}))

vi.mock('@/services/master-data/occupations.service', () => ({
  occupationsService: {
    getOccupations: vi.fn(),
  },
}))

describe('PatientEditView', () => {
  const mockPatientData = {
    id: 777,
    medical_record_number: '000352',
    nik: '3402164610910006',
    ihs_number: 'P01766951443',
    name: 'AYU PUSPITASARI SULISTYO',
    birth_place: 'Lampung',
    birth_date: '1991-10-06',
    gender: 'P',
    nationality: 'WNI',
    address: 'Lampung',
    postal_code: '35141',
    phone: '085353432343',
    region: {
      province: { id: '12', name: 'SUMATERA UTARA' },
      regency: { id: '1202', name: 'KABUPATEN MANDAILING NATAL' },
      district: { id: '120205', name: 'BATANG NATAL' },
      village: { id: '1202052001', name: 'MUARA PARLAMPUNGAN' },
    },
    education: { id: 7, name: 'S1' },
    occupation: { id: 11, name: 'Karyawan Swasta' },
    guarantor: { id: 2, name: 'UMUM', type: 'UMUM' },
    insurance_number: null,
    allergies: { status: 'tidak', notes: null },
    fast_track: false,
    blood_type: '-',
    religion: 'ISLAM',
    marital_status: 'BELUM KAWIN',
    emergency_contact: {
      name: 'Budi Santoso',
      relationship: 'Suami',
      phone: '081234567890',
      address: 'Lampung',
    },
  }

  beforeEach(() => {
    vi.clearAllMocks()
    useToast().clear()

    lookupService.getProvinces.mockResolvedValue([
      { id: '12', name: 'SUMATERA UTARA' },
      { id: '33', name: 'JAWA TENGAH' },
    ])
    lookupService.getRegencies.mockResolvedValue([
      { id: '1202', name: 'KABUPATEN MANDAILING NATAL' },
    ])
    lookupService.getDistricts.mockResolvedValue([{ id: '120205', name: 'BATANG NATAL' }])
    lookupService.getVillages.mockResolvedValue([
      { id: '1202052001', name: 'MUARA PARLAMPUNGAN', postal_code: '22983' },
    ])
    lookupService.getEducations.mockResolvedValue([{ id: 7, name: 'S1' }])
    lookupService.getOccupations.mockResolvedValue([{ id: 11, name: 'Karyawan Swasta' }])
    occupationsService.getOccupations.mockResolvedValue({
      data: [{ id: 11, name: 'Karyawan Swasta' }],
    })
    guarantorsService.getGuarantors.mockResolvedValue([
      { id: 2, name: 'UMUM' },
      { id: 3, name: 'BPJS KESEHATAN' },
    ])

    patientService.get.mockResolvedValue({ data: mockPatientData })
    patientService.update.mockResolvedValue({ success: true })
  })

  afterEach(() => {
    useToast().clear()
  })

  it('memuat data pasien ke FORM EDIT dengan seluruh field terisi sesuai', async () => {
    const wrapper = mount(PatientEditView)
    await flushPromises()

    expect(wrapper.text()).toContain('FORM EDIT')
    expect(wrapper.find('input#edit-nik').element.value).toBe('3402164610910006')
    expect(wrapper.find('input#edit-ihs').element.value).toBe('P01766951443')
    expect(wrapper.find('input#edit-name').element.value).toBe('AYU PUSPITASARI SULISTYO')
    expect(wrapper.find('input#edit-birth-place').element.value).toBe('Lampung')
    expect(wrapper.find('input#edit-birth-date').element.value).toBe('1991-10-06')
    expect(wrapper.find('select#edit-province').element.value).toBe('12')
    expect(wrapper.find('select#edit-regency').element.value).toBe('1202')
    expect(wrapper.find('input#edit-insurance-no').element.disabled).toBe(true)
  })

  it('mengirim pembaruan pasien melalui patientService.update dan kembali ke /pendaftaran saat Batal diklik', async () => {
    const wrapper = mount(PatientEditView)
    await flushPromises()

    await wrapper.find('input#edit-name').setValue('AYU PUSPITASARI UPDATED')
    await wrapper.find('form').trigger('submit.prevent')
    await flushPromises()

    expect(patientService.update).toHaveBeenCalledWith(
      '777',
      expect.objectContaining({
        name: 'AYU PUSPITASARI UPDATED',
        nik: '3402164610910006',
        gender: 'P',
        nationality: 'WNI',
        guarantor_id: 2,
      }),
    )

    const batalBtn = wrapper.findAll('button').find((b) => b.text().trim() === 'Batal')
    await batalBtn.trigger('click')
    expect(mockPush).toHaveBeenCalledWith('/pendaftaran')
  })

  it('menghubungkan pesan error 422 termasuk Nama Lengkap ke field dan mempertahankan perubahan input saat gagal', async () => {
    const wrapper = mount(PatientEditView)
    await flushPromises()

    const nameInput = wrapper.find('input#edit-name')
    await nameInput.setValue('NAMA EDIT YANG MELEBIHI BATAS KARAKTER UNTUK VALIDASI SERVER')
    await wrapper.find('textarea#edit-address').setValue('Alamat Baru Belum Disimpan')

    patientService.update.mockRejectedValueOnce({
      response: {
        status: 422,
        data: {
          message: 'Data yang dikirim tidak valid.',
          errors: {
            name: ['Nama lengkap maksimal 50 karakter.'],
          },
        },
      },
    })

    await wrapper.find('form').trigger('submit.prevent')
    await flushPromises()

    expect(nameInput.attributes('aria-invalid')).toBe('true')
    const errId = nameInput.attributes('aria-describedby')
    expect(errId).toBeTruthy()
    expect(wrapper.find(`#${errId}`).text()).toBe('Nama lengkap maksimal 50 karakter.')

    expect(nameInput.element.value).toBe(
      'NAMA EDIT YANG MELEBIHI BATAS KARAKTER UNTUK VALIDASI SERVER',
    )
    expect(wrapper.find('textarea#edit-address').element.value).toBe('Alamat Baru Belum Disimpan')
    expect(mockPush).not.toHaveBeenCalled()
  })

  it('mempertahankan jaminan historis pasien bila daftar penjamin dari server gagal dimuat', async () => {
    guarantorsService.getGuarantors.mockRejectedValueOnce(new Error('Network Error'))
    patientService.get.mockResolvedValueOnce({
      data: {
        ...mockPatientData,
        guarantor: { id: 99, name: 'Asuransi Arsip Lama', type: 'PRIVATE' },
      },
    })

    const wrapper = mount(PatientEditView)
    await flushPromises()

    const options = wrapper.findAll('select#edit-guarantor option').map((o) => ({
      value: o.attributes('value'),
      text: o.text().trim(),
    }))

    expect(options.some((o) => o.value === '99' && o.text === 'Asuransi Arsip Lama')).toBe(true)
    expect(wrapper.find('select#edit-guarantor').element.value).toBe('99')
    expect(wrapper.text()).toContain('Gagal memuat daftar penjamin dari server.')
  })
})
