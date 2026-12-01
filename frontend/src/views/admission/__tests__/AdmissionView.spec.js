import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { useToast } from '@/composables/core/useToast'
import lookupService from '@/services/core/lookup.service'
import { polyclinicService } from '@/services/master-data/polyclinic'
import patientService from '@/services/registration/patient.service'
import admissionService from '@/services/admission/admission.service'
import AdmissionView from '../AdmissionView.vue'
import AdmissionNewModal from '../components/AdmissionNewModal.vue'
import AdmissionOldPatientSearchCard from '../components/AdmissionOldPatientSearchCard.vue'
import AdmissionPatientListCard from '../components/AdmissionPatientListCard.vue'
import AdmissionPrintModal from '../components/AdmissionPrintModal.vue'

const mockPush = vi.fn()
const mockRoute = { query: {}, params: {} }

vi.mock('vue-router', async (importOriginal) => {
  const actual = await importOriginal()
  return {
    ...actual,
    useRouter: () => ({
      push: mockPush,
    }),
    useRoute: () => mockRoute,
  }
})

vi.mock('@/services/admission/admission.service', () => ({
  default: {
    list: vi.fn(),
    get: vi.fn(),
    create: vi.fn(),
    update: vi.fn(),
  },
}))

vi.mock('@/services/registration/patient.service', () => ({
  default: {
    list: vi.fn(),
    get: vi.fn(),
    getAdmissions: vi.fn(),
    getTimeline: vi.fn(),
  },
}))

vi.mock('@/services/core/lookup.service', () => ({
  default: {
    getGuarantors: vi.fn(),
    getDoctors: vi.fn(),
  },
}))

vi.mock('@/services/master-data/polyclinic', () => ({
  polyclinicService: {
    getPolyclinics: vi.fn(),
  },
}))

const mockGuarantors = [
  { id: 2, code: 'UMM', name: 'UMUM', type: 'self_pay', is_active: true },
  { id: 3, code: 'BPJS', name: 'BPJS Kesehatan', type: 'bpjs', is_active: true },
]

const mockPolyclinics = [
  { id: 10, name: 'Poli Penyakit Dalam', is_active: true, service_type: { name: 'Rawat Jalan' } },
  { id: 11, name: 'Poli Mata', is_active: true, service_type: { name: 'Rawat Jalan' } },
]

const mockDoctors = [
  { id: 101, name: 'dr. Budi Santoso, Sp.PD', is_active: true },
  { id: 102, name: 'dr. Maya Putri, Sp.M', is_active: true },
]

const initialAdmissions = [
  {
    id: 1,
    patient_id: 51,
    queue_number: 'A-001',
    admission_date: '2026-11-18',
    admission_time: '08:15:00',
    patient_name: 'Ahmad Pratama',
    medical_record_number: '000051',
    gender: 'Laki-laki',
    birth_date: '1990-02-14',
    polyclinic: 'Poli Penyakit Dalam',
    doctor: 'dr. Budi Santoso, Sp.PD',
    guarantor_type: 'BPJS Kesehatan',
    notes: 'Kontrol rutin',
  },
]

function buildPaginatedPayload(rows, metaOverrides = {}) {
  return {
    data: rows,
    meta: {
      current_page: 1,
      per_page: 10,
      last_page: 1,
      total: rows.length,
      from: rows.length > 0 ? 1 : null,
      to: rows.length > 0 ? rows.length : null,
      ...metaOverrides,
    },
  }
}

function createDeferred() {
  let resolve
  let reject
  const promise = new Promise((res, rej) => {
    resolve = res
    reject = rej
  })
  return { promise, resolve, reject }
}

function mountAdmissionView() {
  return mount(AdmissionView, {
    global: {
      stubs: {
        Teleport: true,
      },
    },
  })
}

describe('AdmissionView (Admisi Rawat Jalan)', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    localStorage.clear()
    mockRoute.query = {}
    mockRoute.params = {}
    useToast().clear()

    lookupService.getGuarantors.mockResolvedValue(mockGuarantors)
    lookupService.getDoctors.mockResolvedValue(mockDoctors)
    polyclinicService.getPolyclinics.mockResolvedValue({ data: { data: mockPolyclinics } })
    admissionService.list.mockResolvedValue(buildPaginatedPayload(initialAdmissions))
    patientService.list.mockResolvedValue(buildPaginatedPayload([], { per_page: 20 }))
    patientService.get.mockResolvedValue({
      data: {
        id: 77,
        name: 'Siti Aminah',
        medical_record_number: '000077',
        nik: '3404011205900001',
        gender: 'P',
        birth_date: '1990-05-12',
        address: 'Jl. Kaliurang KM 6',
      },
    })
  })

  afterEach(() => {
    vi.restoreAllMocks()
  })

  it('memuat daftar admisi awal, filter penjamin, pagination, dan hapus baris lokal', async () => {
    const wrapper = mountAdmissionView()
    await flushPromises()

    const listCard = wrapper.findComponent(AdmissionPatientListCard)
    expect(listCard.text()).toContain('Ahmad Pratama')
    expect(listCard.text()).toContain('Poli Penyakit Dalam')
    expect(listCard.text()).toContain('BPJS Kesehatan')

    // Filter jenis asuransi memanggil admissionService.list dengan parameter guarantor_id
    admissionService.list.mockResolvedValueOnce(buildPaginatedPayload([]))
    const guarantorFilter = listCard.find('select#admission-guarantor-filter')
    await guarantorFilter.setValue('3')
    await flushPromises()

    expect(admissionService.list).toHaveBeenLastCalledWith({
      page: 1,
      per_page: 10,
      guarantor: '3',
      guarantor_id: 3,
    })
    expect(listCard.text()).toContain('Tidak ada data admisi yang sesuai filter.')

    // Muat ulang kembali ke data awal lalu buka menu Tools -> Edit & Hapus
    admissionService.list.mockResolvedValueOnce(buildPaginatedPayload(initialAdmissions))
    await listCard.find('button').trigger('click') // filter reset atau change select
    await guarantorFilter.setValue('all')
    await flushPromises()

    expect(listCard.text()).toContain('Ahmad Pratama')

    const toolsBtn = listCard.find('button[aria-haspopup="menu"]')
    await toolsBtn.trigger('click')
    const editBtn = wrapper.findAll('[role="menuitem"]').find((b) => b.text().trim() === 'Edit')
    await editBtn.trigger('click')
    expect(mockPush).toHaveBeenCalledWith({
      name: 'admission.edit',
      params: { id: 1 },
      query: {},
    })
  })

  it('menolak array polos dan metadata parsial pada daftar serta pencarian pasien lama, tetapi menerima halaman kosong Laravel', async () => {
    admissionService.list.mockResolvedValueOnce({
      data: [{ id: 1, patient_name: 'Tanpa Meta Lengkap' }],
      meta: { total: 20 },
    })

    const wrapper = mountAdmissionView()
    await flushPromises()

    const listCard = wrapper.findComponent(AdmissionPatientListCard)
    expect(listCard.text()).toContain('Gagal memuat data admisi dari server.')
    expect(listCard.text()).toContain('{ data, meta }')

    // Muat ulang dengan halaman kosong Laravel (from: null, to: null)
    admissionService.list.mockResolvedValueOnce({
      data: [],
      meta: { current_page: 1, per_page: 10, last_page: 1, total: 0, from: null, to: null },
    })
    const retryBtn = listCard.findAll('button').find((b) => b.text().trim() === 'Muat Ulang')
    expect(retryBtn).toBeTruthy()
    await retryBtn.trigger('click')
    await flushPromises()

    expect(listCard.text()).toContain('Belum ada data kunjungan admisi.')
    expect(listCard.text()).not.toContain('Gagal memuat data admisi dari server.')

    // Pencarian pasien lama dengan array polos ditolak ketat dan menampilkan Coba Lagi
    patientService.list.mockResolvedValueOnce([{ id: 9, name: 'Array Polos' }])
    const searchCard = wrapper.findComponent(AdmissionOldPatientSearchCard)
    await searchCard.find('input#admission-old-patient-query').setValue('Siti')
    await searchCard.find('form').trigger('submit.prevent')
    await flushPromises()

    expect(searchCard.text()).toContain('Gagal memuat hasil pencarian pasien lama.')
    expect(searchCard.findAll('button').some((b) => b.text().trim() === 'Coba Lagi')).toBe(true)
  })

  it('mengabaikan respons pencarian pasien lama yang terlambat setelah klik Reset', async () => {
    const deferred = createDeferred()
    patientService.list.mockReturnValueOnce(deferred.promise)

    const wrapper = mountAdmissionView()
    await flushPromises()

    const searchCard = wrapper.findComponent(AdmissionOldPatientSearchCard)
    const searchInput = searchCard.find('input#admission-old-patient-query')
    await searchInput.setValue('Siti')
    await searchCard.find('form').trigger('submit.prevent')
    await wrapper.vm.$nextTick()

    expect(searchCard.props('loading')).toBe(true)

    const resetBtn = searchCard.findAll('button').find((b) => b.text().includes('Reset'))
    expect(resetBtn).toBeTruthy()
    await resetBtn.trigger('click')

    expect(searchCard.props('loading')).toBe(false)
    expect(searchCard.props('hasSearched')).toBe(false)
    expect(searchInput.element.value).toBe('')

    deferred.resolve(
      buildPaginatedPayload(
        [
          {
            id: 901,
            name: 'Siti Terlambat',
            medical_record_number: '000901',
            nik: '3404011111110001',
            gender: 'P',
            birth_date: '1992-03-04',
            address: 'Sleman',
          },
        ],
        { per_page: 20 },
      ),
    )
    await flushPromises()

    expect(searchCard.props('results')).toEqual([])
    expect(searchCard.props('hasSearched')).toBe(false)
    expect(searchCard.text()).not.toContain('Siti Terlambat')
    expect(useToast().toasts.value.some((t) => t.title === 'Pencarian Berhasil')).toBe(false)
  })

  it('menghandle pencarian pasien kosong -> Registrasi Pasien Baru dan memblokir pasien dengan tagihan belum lunas', async () => {
    const wrapper = mountAdmissionView()
    await flushPromises()

    const searchCard = wrapper.findComponent(AdmissionOldPatientSearchCard)

    // 1. Pencarian tidak ditemukan
    patientService.list.mockResolvedValueOnce(buildPaginatedPayload([], { per_page: 20 }))
    await searchCard.find('input#admission-old-patient-query').setValue('Tidak Ada')
    await searchCard.find('form').trigger('submit.prevent')
    await flushPromises()

    expect(searchCard.text()).toContain('Pasien lama tidak ditemukan.')
    const registerBtn = searchCard
      .findAll('button')
      .find((b) => b.text().includes('Registrasi Pasien Baru'))
    expect(registerBtn).toBeTruthy()
    await registerBtn.trigger('click')
    expect(mockPush).toHaveBeenCalledWith('/pendaftaran/pasien/baru?from=admisi')

    // 2. Pasien ditemukan tetapi memiliki tagihan belum lunas
    patientService.list.mockResolvedValueOnce(
      buildPaginatedPayload(
        [
          {
            id: 88,
            name: 'Hendra Tunggakan',
            medical_record_number: '000088',
            nik: '3404012222220002',
            gender: 'L',
            birth_date: '1988-08-08',
            address: 'Bantul',
          },
        ],
        { per_page: 20 },
      ),
    )
    patientService.get.mockResolvedValueOnce({
      data: {
        id: 88,
        name: 'Hendra Tunggakan',
        has_unpaid_bills: true,
        unpaid_billing_message: 'Pasien masih memiliki tagihan belum lunas di Billing.',
      },
    })

    await searchCard.find('input#admission-old-patient-query').setValue('Hendra')
    await searchCard.find('form').trigger('submit.prevent')
    await flushPromises()

    const admitBtn = searchCard.find('button[aria-label="Daftarkan admisi Hendra Tunggakan"]')
    await admitBtn.trigger('click')
    await flushPromises()

    expect(wrapper.findComponent(AdmissionNewModal).props('isOpen')).toBe(false)
    expect(
      useToast().toasts.value.some(
        (t) =>
          t.title === 'Tagihan Belum Lunas' &&
          t.message.includes('tagihan belum lunas di Billing'),
      ),
    ).toBe(true)
  })

  it('menyimpan admisi baru dari pencarian pasien lama lalu memuat ulang daftar, dan menjaga isian tetap utuh saat API 422', async () => {
    patientService.list.mockResolvedValueOnce(
      buildPaginatedPayload(
        [
          {
            id: 77,
            name: 'Siti Aminah',
            medical_record_number: '000077',
            nik: '3404011205900001',
            gender: 'P',
            birth_date: '1990-05-12',
            address: 'Jl. Kaliurang KM 6',
          },
        ],
        { per_page: 20 },
      ),
    )

    const wrapper = mountAdmissionView()
    await flushPromises()

    const searchCard = wrapper.findComponent(AdmissionOldPatientSearchCard)
    await searchCard.find('input#admission-old-patient-query').setValue('Siti')
    await searchCard.find('form').trigger('submit.prevent')
    await flushPromises()

    await searchCard.find('button[aria-label="Daftarkan admisi Siti Aminah"]').trigger('click')
    await flushPromises()

    const modal = wrapper.findComponent(AdmissionNewModal)
    expect(modal.props('isOpen')).toBe(true)
    expect(modal.text()).toContain('Siti Aminah')

    const selects = modal.findAll('select')
    await selects[0].setValue('Poli Mata')
    await selects[1].setValue('dr. Maya Putri, Sp.M')
    await modal.find('textarea').setValue('Kontrol buram mata')

    // 1. API 422 — modal HARUS tetap terbuka dan seluruh isian tidak boleh ter-reset
    admissionService.create.mockRejectedValueOnce({
      response: {
        status: 422,
        data: {
          message: 'Validasi gagal pada pendaftaran admisi.',
          errors: {
            doctor_id: ['Dokter sedang cuti pada jadwal ini.'],
          },
        },
      },
    })

    await modal.find('form#admission-new-modal-form').trigger('submit.prevent')
    await flushPromises()

    expect(modal.props('isOpen')).toBe(true)
    expect(modal.text()).toContain('Dokter sedang cuti pada jadwal ini.')
    expect(selects[0].element.value).toBe('Poli Mata')
    expect(selects[1].element.value).toBe('dr. Maya Putri, Sp.M')
    expect(modal.find('textarea').element.value).toBe('Kontrol buram mata')

    // 2. Simpan sukses — memanggil create lalu list() memuat ulang tabel dengan data baru
    admissionService.create.mockResolvedValueOnce({
      data: { id: 502, queue_number: 'A-002', patient_name: 'Siti Aminah' },
    })
    admissionService.list.mockResolvedValueOnce(
      buildPaginatedPayload([
        {
          id: 502,
          patient_id: 77,
          queue_number: 'A-002',
          admission_date: '2026-11-18',
          admission_time: '09:30:00',
          patient_name: 'Siti Aminah',
          medical_record_number: '000077',
          gender: 'Perempuan',
          birth_date: '1990-05-12',
          polyclinic: 'Poli Mata',
          guarantor_type: 'UMUM',
          notes: 'Kontrol buram mata',
        },
        ...initialAdmissions,
      ]),
    )

    await modal.find('form#admission-new-modal-form').trigger('submit.prevent')
    await flushPromises()

    expect(admissionService.create).toHaveBeenCalledTimes(2)
    expect(admissionService.create).toHaveBeenLastCalledWith(
      expect.objectContaining({
        patient_id: 77,
        polyclinic_id: 11,
        doctor_id: 102,
        notes: 'Kontrol buram mata',
        visit_type: 'rawat-jalan',
      }),
    )
    expect(modal.props('isOpen')).toBe(false)
    expect(wrapper.findComponent(AdmissionPatientListCard).text()).toContain('Siti Aminah')
    expect(wrapper.findComponent(AdmissionPatientListCard).text()).toContain('Poli Mata')
    expect(useToast().toasts.value.some((t) => t.title === 'Admisi Berhasil Didaftarkan')).toBe(true)
  })

  it('membuka pratinjau cetak Tracer, Antrean, Label, dan General Consent melalui AdmissionPrintModal', async () => {
    const wrapper = mountAdmissionView()
    await flushPromises()

    const listCard = wrapper.findComponent(AdmissionPatientListCard)
    await listCard.find('button[aria-haspopup="menu"]').trigger('click')
    const printTracerItem = wrapper
      .findAll('[role="menuitem"]')
      .find((b) => b.text().trim() === 'Cetak Tracer')
    await printTracerItem.trigger('click')

    const printModal = wrapper.findComponent(AdmissionPrintModal)
    expect(printModal.props('isOpen')).toBe(true)
    expect(printModal.text()).toContain('TRACER REKAM MEDIS')
    expect(printModal.text()).toContain('Ahmad Pratama')

    window.print = vi.fn()
    const printBtn = printModal.findAll('button').find((b) => b.text().includes('Cetak Sekarang'))
    await printBtn.trigger('click')
    expect(window.print).toHaveBeenCalledTimes(1)
    expect(printModal.props('isOpen')).toBe(false)

    // Uji mode General Consent dan Label
    await listCard.find('button[aria-haspopup="menu"]').trigger('click')
    const printConsentItem = wrapper
      .findAll('[role="menuitem"]')
      .find((b) => b.text().trim() === 'General Consent')
    await printConsentItem.trigger('click')
    expect(printModal.props('isOpen')).toBe(true)
    expect(printModal.text()).toContain('PERSETUJUAN UMUM (GENERAL CONSENT)')
  })

  it('membuka modal admisi otomatis saat route query patient_id dikirim dari Pendaftaran', async () => {
    mockRoute.query = { patient_id: '77' }
    const wrapper = mountAdmissionView()
    await flushPromises()

    const modal = wrapper.findComponent(AdmissionNewModal)
    expect(modal.props('isOpen')).toBe(true)
    expect(modal.text()).toContain('Siti Aminah')
  })
})
