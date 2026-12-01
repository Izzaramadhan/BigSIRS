import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { useToast } from '@/composables/core/useToast'
import lookupService from '@/services/core/lookup.service'
import { occupationsService } from '@/services/master-data/occupations.service'
import patientService from '@/services/registration/patient.service'
import NewPatientView from '../NewPatientView.vue'

const mockPush = vi.fn()
vi.mock('vue-router', async (importOriginal) => {
  const actual = await importOriginal()
  return {
    ...actual,
    useRouter: () => ({
      push: mockPush,
    }),
    useRoute: () => ({
      query: {},
      params: {},
    }),
  }
})

vi.mock('@/services/core/lookup.service', () => ({
  default: {
    getEducations: vi.fn(),
    getOccupations: vi.fn(),
    getVillages: vi.fn(),
    getGuarantors: vi.fn(),
  },
}))

vi.mock('@/services/master-data/occupations.service', () => ({
  occupationsService: {
    getOccupations: vi.fn(),
  },
}))

vi.mock('@/services/registration/patient.service', () => ({
  default: {
    create: vi.fn(),
  },
}))

const defaultGuarantors = [
  { id: 2, code: 'UMM', name: 'UMUM', type: 'self_pay', is_active: true },
  { id: 3, code: 'BPJS', name: 'BPJS Kesehatan', type: 'bpjs', is_active: true },
  {
    id: 7,
    code: 'CORP-1',
    name: 'Jaminan PT Maju Sejahtera',
    type: 'private_insurance',
    is_active: true,
  },
]

function mountNewPatient() {
  return mount(NewPatientView, {
    global: {
      stubs: {
        Teleport: true,
      },
    },
  })
}

async function selectSampleWilayah(wrapper, village = {}) {
  const defaultVillage = {
    id: '39774',
    code: '3404020002',
    name: 'SENDANG MULYO',
    district_id: '3404020',
    district_name: 'MINGGIR',
    regency_id: '3404',
    regency_name: 'KABUPATEN SLEMAN',
    province_id: '34',
    province_name: 'DI YOGYAKARTA',
    postal_code: '55281',
    ...village,
  }
  lookupService.getVillages.mockResolvedValueOnce([defaultVillage])

  const wilayahInput = wrapper.find('input#wilayah')
  await wilayahInput.setValue(defaultVillage.name)
  await new Promise((r) => setTimeout(r, 300))
  await flushPromises()

  const optionBtn = wrapper.find('ul[aria-label="Pilihan wilayah"] button')
  await optionBtn.trigger('click')
  await flushPromises()
}

describe('NewPatientView', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    useToast().clear()

    lookupService.getEducations.mockResolvedValue([
      { id: 1, name: 'SD' },
      { id: 2, name: 'SMP' },
      { id: 3, name: 'SMA / SMK' },
      { id: 4, name: 'S1 / Sarjana' },
    ])
    lookupService.getOccupations.mockResolvedValue([
      { id: 10, name: 'PNS / ASN' },
      { id: 11, name: 'Karyawan Swasta' },
    ])
    occupationsService.getOccupations.mockResolvedValue({
      data: [
        { id: 10, name: 'PNS / ASN' },
        { id: 11, name: 'Karyawan Swasta' },
        { id: 12, name: 'Wiraswasta' },
      ],
    })
    lookupService.getGuarantors.mockResolvedValue(defaultGuarantors)
  })

  afterEach(() => {
    document.body.innerHTML = ''
    useToast().clear()
  })

  it('merender header FORM TAMBAH dan mengisi dropdown master data', async () => {
    const wrapper = mountNewPatient()
    await flushPromises()

    expect(wrapper.find('h1').text()).toBe('Pendaftaran Pasien Baru')
    expect(wrapper.text()).toContain('FORM TAMBAH')
    expect(wrapper.find('input#nik').exists()).toBe(true)
    expect(wrapper.find('input#name').exists()).toBe(true)
    expect(wrapper.find('input#birth_place').exists()).toBe(true)
    expect(wrapper.find('input#birth_date').exists()).toBe(true)
    expect(wrapper.find('textarea#address').exists()).toBe(true)
    expect(wrapper.find('input#wilayah').exists()).toBe(true)
    expect(wrapper.find('input#phone').exists()).toBe(true)

    const eduOptions = wrapper.findAll('select#education option').map((o) => o.text().trim())
    expect(eduOptions).toContain('SD')

    const occOptions = wrapper.findAll('select#occupation option').map((o) => o.text().trim())
    expect(occOptions[1]).toBe('Karyawan Swasta')
    expect(occOptions[2]).toBe('PNS / ASN')

    const guarOptions = wrapper.findAll('select#guarantor option').map((o) => o.text().trim())
    expect(guarOptions).toContain('Jaminan PT Maju Sejahtera')
  })

  it('menghubungkan pesan error validasi kosong ke masing-masing field termasuk Nama Lengkap via aria-invalid & aria-describedby', async () => {
    const wrapper = mountNewPatient()
    await flushPromises()

    await wrapper.find('form').trigger('submit.prevent')
    await flushPromises()

    const nameInput = wrapper.find('input#name')
    expect(nameInput.attributes('aria-invalid')).toBe('true')
    const describedById = nameInput.attributes('aria-describedby')
    expect(describedById).toBeTruthy()
    expect(wrapper.find(`#${describedById}`).text()).toBe('Nama lengkap wajib diisi.')

    const nikInput = wrapper.find('input#nik')
    expect(nikInput.attributes('aria-invalid')).toBe('true')
    expect(wrapper.text()).toContain('NIK wajib diisi 16 digit')
  })

  it('menghubungkan error 422 API ke field termasuk Nama Lengkap dan mempertahankan seluruh isian formulir tetap utuh', async () => {
    const wrapper = mountNewPatient()
    await flushPromises()

    await wrapper.find('input#nik').setValue('3404011205900001')
    await wrapper.find('input#ihs').setValue('P1234567890')
    await wrapper.find('input#name').setValue('NAMA PASIEN TERLALU PANJANG MELEBIHI BATAS LIMA PULUH KARAKTER')
    await wrapper.find('input#birth_place').setValue('Sleman')
    await wrapper.find('input#birth_date').setValue('1990-05-12')
    await wrapper.find('textarea#address').setValue('Jl. Kaliurang KM 7 No. 12')
    await selectSampleWilayah(wrapper)
    await wrapper.find('input#phone').setValue('081234567890')
    await wrapper.find('select#education').setValue('4')
    await wrapper.find('select#occupation').setValue('11')
    await wrapper.find('select#guarantor').setValue('3')
    await wrapper.find('input#insurance_number').setValue('000206418255')
    await wrapper.find('input#hak_kelas').setValue('Kelas 1')
    await wrapper.find('input#emergency_name').setValue('Siti Aminah')
    await wrapper.find('input#emergency_phone').setValue('081987654321')

    patientService.create.mockRejectedValueOnce({
      response: {
        status: 422,
        data: {
          message: 'Data yang dimasukkan tidak valid.',
          errors: {
            nama_lengkap: ['Nama lengkap tidak boleh lebih dari 50 karakter.'],
            nik: ['NIK sudah terdaftar pada pasien lain.'],
          },
        },
      },
    })

    await wrapper.find('form').trigger('submit.prevent')
    await flushPromises()

    // Error terhubung ke input Nama Lengkap via BaseField (aria-invalid + aria-describedby)
    const nameInput = wrapper.find('input#name')
    expect(nameInput.attributes('aria-invalid')).toBe('true')
    const nameErrorId = nameInput.attributes('aria-describedby')
    expect(nameErrorId).toBeTruthy()
    expect(wrapper.find(`#${nameErrorId}`).text()).toBe(
      'Nama lengkap tidak boleh lebih dari 50 karakter.',
    )

    // Error NIK juga terhubung
    const nikInput = wrapper.find('input#nik')
    expect(nikInput.attributes('aria-invalid')).toBe('true')
    expect(wrapper.find(`#${nikInput.attributes('aria-describedby')}`).text()).toBe(
      'NIK sudah terdaftar pada pasien lain.',
    )

    // Seluruh isian pengguna tetap utuh & modal sukses tidak terbuka
    expect(nameInput.element.value).toBe(
      'NAMA PASIEN TERLALU PANJANG MELEBIHI BATAS LIMA PULUH KARAKTER',
    )
    expect(nikInput.element.value).toBe('3404011205900001')
    expect(wrapper.find('input#ihs').element.value).toBe('P1234567890')
    expect(wrapper.find('input#birth_place').element.value).toBe('Sleman')
    expect(wrapper.find('input#birth_date').element.value).toBe('1990-05-12')
    expect(wrapper.find('textarea#address').element.value).toBe('Jl. Kaliurang KM 7 No. 12')
    expect(wrapper.find('input#wilayah').element.value).toContain('SENDANG MULYO')
    expect(wrapper.find('input#postal_code').element.value).toBe('55281')
    expect(wrapper.find('input#phone').element.value).toBe('081234567890')
    expect(wrapper.find('select#education').element.value).toBe('4')
    expect(wrapper.find('select#occupation').element.value).toBe('11')
    expect(wrapper.find('select#guarantor').element.value).toBe('3')
    expect(wrapper.find('input#insurance_number').element.value).toBe('000206418255')
    expect(wrapper.find('input#hak_kelas').element.value).toBe('Kelas 1')
    expect(wrapper.find('input#emergency_name').element.value).toBe('Siti Aminah')
    expect(wrapper.find('input#emergency_phone').element.value).toBe('081987654321')

    expect(wrapper.text()).not.toContain('Pendaftaran Pasien Berhasil!')
    expect(mockPush).not.toHaveBeenCalled()

    // Pengguna memperbaiki Nama Lengkap lalu submit ulang dengan sukses
    await nameInput.setValue('Budi Santoso')
    expect(nameInput.attributes('aria-invalid')).toBeUndefined()

    patientService.create.mockResolvedValueOnce({
      data: {
        id: 1010,
        medical_record_number: '001010',
        name: 'Budi Santoso',
        nik: '3404011205900001',
        gender: 'L',
        guarantor: { id: 3, name: 'BPJS Kesehatan' },
        address: 'Jl. Kaliurang KM 7 No. 12',
      },
    })
    await wrapper.find('form').trigger('submit.prevent')
    await flushPromises()

    expect(wrapper.text()).toContain('Pendaftaran Pasien Berhasil!')
    expect(wrapper.text()).toContain('001010')
  })

  it('menangani pencarian wilayah, reset pilihan wilayah, dan menolak ketik manual tanpa memilih saran', async () => {
    const wrapper = mountNewPatient()
    await flushPromises()

    await selectSampleWilayah(wrapper)
    expect(wrapper.find('input#wilayah').element.value).toContain(
      'SENDANG MULYO — Kec. MINGGIR — KABUPATEN SLEMAN — DI YOGYAKARTA',
    )
    expect(wrapper.find('input#postal_code').element.value).toBe('55281')

    await wrapper.find('button[aria-label="Hapus Wilayah"]').trigger('click')
    expect(wrapper.find('input#wilayah').element.value).toBe('')

    // Ketik manual tanpa klik saran -> harus ditolak
    lookupService.getVillages.mockResolvedValueOnce([])
    await wrapper.find('input#nik').setValue('3404021205980001')
    await wrapper.find('input#name').setValue('Test Manual Wilayah')
    await wrapper.find('input#birth_place').setValue('Sleman')
    await wrapper.find('input#birth_date').setValue('1998-05-12')
    await wrapper.find('textarea#address').setValue('Jl. Asal')
    await wrapper.find('input#phone').setValue('081234567899')
    await wrapper.find('select#guarantor').setValue('2')
    await wrapper.find('input#wilayah').setValue('Ketik Manual')

    await wrapper.find('form').trigger('submit.prevent')
    await flushPromises()

    expect(patientService.create).not.toHaveBeenCalled()
    expect(wrapper.text()).toContain('Data wilayah belum lengkap atau tidak sesuai')
  })

  it('mencegah double submit, menangani error jaminan/retry, dan meredirect ke admisi setelah berhasil', async () => {
    lookupService.getGuarantors
      .mockRejectedValueOnce(new Error('Network Error'))
      .mockResolvedValueOnce(defaultGuarantors)

    let resolveCreate
    patientService.create.mockImplementationOnce(
      () =>
        new Promise((resolve) => {
          resolveCreate = resolve
        }),
    )

    const wrapper = mountNewPatient()
    await flushPromises()

    expect(wrapper.text()).toContain('Gagal memuat data penjamin')
    await wrapper.findAll('button').find((b) => b.text().trim() === 'Coba Lagi').trigger('click')
    await flushPromises()

    // Self-pay menonaktifkan input no. jaminan
    await wrapper.find('select#guarantor').setValue('2')
    expect(wrapper.find('input#insurance_number').element.disabled).toBe(true)

    // BPJS mengaktifkan Cek & Hak Kelas
    await wrapper.find('select#guarantor').setValue('3')
    expect(wrapper.find('input#hak_kelas').exists()).toBe(true)
    const cekBtn = wrapper.findAll('button').find((b) => b.text().trim() === 'Cek')
    await cekBtn.trigger('click')
    expect(wrapper.text()).toContain('No.Kartu Tidak Sesuai')

    await wrapper.find('input#insurance_number').setValue('000206418255')
    await cekBtn.trigger('click')
    expect(wrapper.find('input#hak_kelas').element.value).toBe('Kelas 1')

    await selectSampleWilayah(wrapper)
    await wrapper.find('input#nik').setValue('3201011111110009')
    await wrapper.find('input#name').setValue('AYU DOUBLE SUBMIT')
    await wrapper.find('input#birth_place').setValue('Sleman')
    await wrapper.find('input#birth_date').setValue('1996-05-10')
    await wrapper.find('textarea#address').setValue('Jl. Merapi No. 1')
    await wrapper.find('input#phone').setValue('081234567890')

    wrapper.find('form').trigger('submit.prevent')
    wrapper.find('form').trigger('submit.prevent')
    await flushPromises()

    expect(patientService.create).toHaveBeenCalledTimes(1)

    resolveCreate({
      data: {
        id: 987,
        medical_record_number: '000987',
        name: 'AYU DOUBLE SUBMIT',
        nik: '3201011111110009',
        gender: 'P',
        address: 'Jl. Merapi No. 1',
        guarantor: { id: 3, name: 'BPJS Kesehatan' },
      },
    })
    await flushPromises()

    expect(wrapper.text()).toContain('000987')
    await new Promise((r) => setTimeout(r, 550))
    expect(mockPush).toHaveBeenCalledWith({
      path: '/admisi/baru',
      query: { patient_id: 987 },
    })
  })
})
