import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { useToast } from '@/composables/core/useToast'
import { mockPatients } from '@/mocks/patients'
import lookupService from '@/services/core/lookup.service'
import patientService from '@/services/registration/patient.service'
import PatientSearchView from '../PatientSearchView.vue'
import RegistrationPatientListCard from '../components/RegistrationPatientListCard.vue'
import RegistrationPatientSearchCard from '../components/RegistrationPatientSearchCard.vue'
import RegistrationQueueCard from '../components/RegistrationQueueCard.vue'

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

vi.mock('@/services/registration/patient.service', () => ({
  default: {
    list: vi.fn(),
    get: vi.fn(),
    remove: vi.fn(),
    getAdmissions: vi.fn(),
    getTimeline: vi.fn(),
  },
}))

vi.mock('@/services/core/lookup.service', () => ({
  default: {
    getGuarantors: vi.fn(),
  },
}))

const mockMasterGuarantors = [
  { id: 2, code: 'UMM', name: 'UMUM', type: 'self_pay', is_active: true },
  { id: 3, code: 'JKN', name: 'JKN', type: 'bpjs', is_active: true },
  { id: 4, code: 'BPJS-M', name: 'BPJS MANDIRI', type: 'bpjs', is_active: true },
  { id: 9, code: 'CORP', name: 'Jaminan Perusahaan Dinamis', type: 'private_insurance', is_active: true },
]

function buildPaginatedPatients(rows, overrides = {}) {
  return {
    data: rows,
    meta: {
      total: rows.length,
      current_page: 1,
      per_page: 10,
      last_page: 1,
      from: rows.length > 0 ? 1 : null,
      to: rows.length > 0 ? rows.length : null,
      ...overrides,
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

function mountSearchView(extraStubs = {}) {
  return mount(PatientSearchView, {
    global: {
      stubs: {
        Teleport: true,
        ...extraStubs,
      },
    },
  })
}

describe('PatientSearchView', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    localStorage.clear()
    useToast().clear()

    lookupService.getGuarantors.mockResolvedValue(mockMasterGuarantors)
    patientService.list.mockImplementation(async (params = {}) => {
      let filtered = [...mockPatients]
      if (params.q) {
        const q = String(params.q).toLowerCase()
        filtered = filtered.filter(
          (p) =>
            (p.name && p.name.toLowerCase().includes(q)) ||
            (p.nik && p.nik.includes(q)) ||
            (p.medical_record_number && p.medical_record_number.toLowerCase().includes(q)),
        )
      }
      if (params.guarantor && params.guarantor !== 'all') {
        const g = String(params.guarantor).toLowerCase()
        filtered = filtered.filter((p) => {
          const pg = String(p.guarantor?.name || p.guarantor || '').toLowerCase()
          if (g === '2' || g === 'umum') return pg.includes('umum')
          if (g === '3' || g.includes('jkn') || g.includes('bpjs')) {
            return pg.includes('bpjs') || pg.includes('jkn')
          }
          return pg.includes(g)
        })
      }
      return buildPaginatedPatients(filtered, {
        per_page: params.per_page || 10,
        current_page: params.page || 1,
      })
    })

    patientService.get.mockImplementation(async (id) => ({
      data: mockPatients.find((p) => p.id === Number(id)) || mockPatients[0],
    }))
    patientService.remove.mockResolvedValue({
      success: true,
      message: 'Pasien berhasil dinonaktifkan.',
    })
  })

  afterEach(() => {
    document.body.innerHTML = ''
    useToast().clear()
  })

  it('merender header, FORM PENCARIAN PASIEN, NO. ANTRIAN, dan tabel 10 kolom DAFTAR PASIEN', async () => {
    const wrapper = mountSearchView()
    await flushPromises()

    expect(wrapper.get('h1').text()).toBe('Pendaftaran Pasien')
    expect(wrapper.get('nav[aria-label="Breadcrumb"]').text()).toContain('Data Pasien')
    expect(wrapper.text()).toContain('FORM PENCARIAN PASIEN')
    expect(wrapper.text()).toContain('NO. ANTRIAN')
    expect(wrapper.text()).toContain('DAFTAR PASIEN')

    expect(wrapper.find('input[aria-label="Masukkan Data Pasien (No. KTP / NIK / No. RM / Nama Pasien)"]').exists()).toBe(true)
    expect(wrapper.find('input[aria-label="Tanggal Lahir"]').exists()).toBe(true)
    expect(wrapper.find('button[type="submit"]').text()).toContain('Cari')
    expect(wrapper.text()).toContain('Registrasi Pasien Baru')
    expect(wrapper.text()).toContain('SatuSehat KYC')

    expect(wrapper.find('[aria-label="Nomor Antrean Aktif"]').text()).toBe('P001')

    const listCard = wrapper.findComponent(RegistrationPatientListCard)
    const headers = listCard.findAll('thead th').map((th) => th.text().trim())
    expect(headers).toEqual([
      'No.',
      'No. Antrian',
      'Waktu Admisi',
      'Nama',
      'No. HP',
      'Alamat',
      'Admisi ke',
      'Jenis Asuransi',
      'General Consent',
      'Aksi',
    ])
  })

  it('mengabaikan respons pencarian yang tiba setelah Reset diklik', async () => {
    const deferred = createDeferred()

    const wrapper = mountSearchView()
    await flushPromises()

    // Setelah load tabel awal selesai, tahan permintaan pencarian berikutnya
    patientService.list.mockReturnValueOnce(deferred.promise)

    const searchInput = wrapper.find('input[aria-label="Masukkan Data Pasien (No. KTP / NIK / No. RM / Nama Pasien)"]')
    await searchInput.setValue('Bambang')
    await wrapper.find('form').trigger('submit.prevent')

    const searchCard = wrapper.findComponent(RegistrationPatientSearchCard)
    expect(searchCard.props('loading')).toBe(true)

    const resetBtn = searchCard.findAll('button').find((b) => b.text().includes('Reset'))
    expect(resetBtn).toBeTruthy()
    await resetBtn.trigger('click')

    expect(searchCard.props('loading')).toBe(false)
    expect(searchCard.props('hasSearched')).toBe(false)
    expect(searchInput.element.value).toBe('')

    deferred.resolve(
      buildPaginatedPatients([
        {
          id: 901,
          name: 'Bambang Terlambat',
          medical_record_number: '000901',
          nik: '3404011111110001',
          gender: 'L',
          birth_date: '1990-01-01',
          phone: '081234',
          address: 'Sleman',
        },
      ]),
    )
    await flushPromises()

    expect(searchCard.props('loading')).toBe(false)
    expect(searchCard.props('hasSearched')).toBe(false)
    expect(searchCard.props('results')).toEqual([])
    expect(searchCard.text()).not.toContain('Bambang Terlambat')
    expect(searchCard.text()).not.toContain('Hasil Pencarian Pasien')
    expect(useToast().toasts.value.some((t) => t.title === 'Pencarian Berhasil')).toBe(false)
  })

  it('menolak array polos & metadata tidak lengkap pada pencarian dan daftar, serta menerima halaman kosong Laravel (from/to null)', async () => {
    // Daftar awal: respons meta hanya { total: 20 } harus gagal
    patientService.list.mockResolvedValueOnce({
      data: [{ id: 1, name: 'Pasien Tanpa Meta Lengkap' }],
      meta: { total: 20 },
    })

    const wrapper = mountSearchView()
    await flushPromises()

    const listCard = wrapper.findComponent(RegistrationPatientListCard)
    expect(listCard.text()).toContain('Gagal memuat data pasien dari server.')
    expect(listCard.text()).toContain('{ data, meta }')

    // Muat ulang dengan halaman kosong Laravel (from: null, to: null)
    patientService.list.mockResolvedValueOnce({
      data: [],
      meta: { current_page: 1, per_page: 10, last_page: 1, total: 0, from: null, to: null },
    })
    const retryTableBtn = listCard.findAll('button').find((b) => b.text().trim() === 'Muat Ulang')
    expect(retryTableBtn).toBeTruthy()
    await retryTableBtn.trigger('click')
    await flushPromises()

    expect(listCard.text()).toContain('Tidak ada data pasien yang ditemukan.')
    expect(listCard.text()).not.toContain('Gagal memuat data pasien dari server.')

    // Pencarian dengan array polos harus gagal dan tampilkan Coba Lagi
    patientService.list.mockResolvedValueOnce([{ id: 2, name: 'Array Polos' }])
    const searchInput = wrapper.find('input[aria-label="Masukkan Data Pasien (No. KTP / NIK / No. RM / Nama Pasien)"]')
    await searchInput.setValue('Array')
    await wrapper.find('form').trigger('submit.prevent')
    await flushPromises()

    const searchCard = wrapper.findComponent(RegistrationPatientSearchCard)
    expect(searchCard.text()).toContain('Gagal memuat hasil pencarian pasien.')
    expect(searchCard.findAll('button').some((b) => b.text().trim() === 'Coba Lagi')).toBe(true)
  })

  it('mengontrol nomor antrean Prev/Next/Panggil dan mengirim toast useToast', async () => {
    const wrapper = mountSearchView()
    await flushPromises()

    const queueCard = wrapper.findComponent(RegistrationQueueCard)
    expect(queueCard.find('[aria-label="Nomor Antrean Aktif"]').text()).toBe('P001')

    await queueCard.findAll('button').find((b) => b.text().includes('Next')).trigger('click')
    expect(queueCard.find('[aria-label="Nomor Antrean Aktif"]').text()).toBe('P002')

    await queueCard.findAll('button').find((b) => b.text().includes('Prev')).trigger('click')
    expect(queueCard.find('[aria-label="Nomor Antrean Aktif"]').text()).toBe('P001')

    await queueCard.findAll('button').find((b) => b.text().includes('Panggil')).trigger('click')
    expect(useToast().toasts.value.some((t) => t.title === 'Memanggil Antrean Pendaftaran')).toBe(true)
  })

  it('menormalisasi spasi kata kunci pencarian dan memaginasi hasil dengan BasePagination', async () => {
    const page1Patient = {
      id: 901,
      medical_record_number: '000901',
      nik: '3404011111110001',
      name: 'SRI AYU LESTARI',
      birth_date: '1997-04-12',
      gender: 'P',
      phone: '081234560001',
      address: 'Sleman',
      guarantor: { id: 3, name: 'BPJS Kesehatan' },
      has_unpaid_bills: false,
    }
    const page2Patient = {
      id: 902,
      medical_record_number: '000902',
      nik: '3404011111110002',
      name: 'AYU WULANDARI',
      birth_date: '1995-02-20',
      gender: 'P',
      phone: '081234560002',
      address: 'Yogyakarta',
      guarantor: { id: 2, name: 'UMUM' },
      has_unpaid_bills: false,
    }

    const wrapper = mountSearchView()
    await flushPromises()

    patientService.list.mockResolvedValueOnce(
      buildPaginatedPatients([page1Patient], {
        total: 21,
        current_page: 1,
        last_page: 2,
        per_page: 20,
        from: 1,
        to: 20,
      }),
    )

    await wrapper
      .find('input[aria-label="Masukkan Data Pasien (No. KTP / NIK / No. RM / Nama Pasien)"]')
      .setValue('  aYu   lestari  ')
    await wrapper.find('form').trigger('submit.prevent')
    await flushPromises()

    expect(patientService.list).toHaveBeenLastCalledWith(
      { page: 1, per_page: 20, q: 'aYu lestari' },
      expect.objectContaining({ signal: expect.any(AbortSignal) }),
    )
    const searchCard = wrapper.findComponent(RegistrationPatientSearchCard)
    expect(searchCard.text()).toContain('Ditemukan 21 pasien')
    expect(searchCard.text()).toContain('SRI AYU LESTARI')

    patientService.list.mockResolvedValueOnce(
      buildPaginatedPatients([page2Patient], {
        total: 21,
        current_page: 2,
        last_page: 2,
        per_page: 20,
        from: 21,
        to: 21,
      }),
    )

    const nextPageBtn = searchCard.find('button[aria-label="Halaman berikutnya"]')
    await nextPageBtn.trigger('click')
    await flushPromises()

    expect(patientService.list).toHaveBeenLastCalledWith(
      { page: 2, per_page: 20, q: 'aYu lestari' },
      expect.objectContaining({ signal: expect.any(AbortSignal) }),
    )
    expect(searchCard.text()).toContain('AYU WULANDARI')
  })

  it('menampilkan menu Tools pada hasil pencarian (Detail, Edit, Delete, Admisi) dan memblokir admisi dengan tunggakan', async () => {
    const originalHasUnpaid = mockPatients[0].has_unpaid_bills
    mockPatients[0].has_unpaid_bills = true
    mockPatients[0].unpaid_billing_message =
      'Pasien ini belum lunas pembayaran. Silahkan lakukan pembayaran di Billing.'

    const wrapper = mountSearchView()
    await flushPromises()

    await wrapper
      .find('input[aria-label="Masukkan Data Pasien (No. KTP / NIK / No. RM / Nama Pasien)"]')
      .setValue('Bambang')
    await wrapper.find('form').trigger('submit.prevent')
    await flushPromises()

    const searchCard = wrapper.findComponent(RegistrationPatientSearchCard)
    const toolsBtn = searchCard.findAll('button').find((b) => b.text().trim() === 'Tools')
    await toolsBtn.trigger('click')

    const menuItems = searchCard.findAll('[role="menuitem"]')
    expect(menuItems.map((m) => m.text().trim())).toEqual(['Detail', 'Edit', 'Delete', 'Admisi'])

    // Detail membuka modal detail pasien
    await menuItems[0].trigger('click')
    await flushPromises()
    expect(wrapper.find('[role="dialog"]').exists()).toBe(true)

    // Admisi diblokir saat memiliki tunggakan
    await toolsBtn.trigger('click')
    await searchCard.findAll('[role="menuitem"]')[3].trigger('click')
    await flushPromises()
    expect(mockPush).not.toHaveBeenCalled()
    expect(useToast().toasts.value.some((t) => t.message.includes('belum lunas pembayaran'))).toBe(true)

    mockPatients[0].has_unpaid_bills = originalHasUnpaid
  })

  it('memfilter DAFTAR PASIEN berdasarkan Jenis Asuransi dan navigasi Edit Admisi', async () => {
    const wrapper = mountSearchView()
    await flushPromises()

    const guarantorSelect = wrapper.find('select[aria-label="Filter Jenis Asuransi"]')
    expect(guarantorSelect.findAll('option').map((o) => o.text().trim())).toEqual([
      'Semua Jenis Asuransi',
      'UMUM',
      'JKN',
      'BPJS MANDIRI',
      'Jaminan Perusahaan Dinamis',
    ])

    await guarantorSelect.setValue('2')
    await flushPromises()
    expect(patientService.list).toHaveBeenLastCalledWith(
      expect.objectContaining({ guarantor: '2', guarantor_id: 2 }),
    )

    const listCard = wrapper.findComponent(RegistrationPatientListCard)
    await listCard.vm.$emit('edit-admission', {
      id: 1,
      admission_id: 10,
      visit_id: 20,
      patient_name: 'Bambang Setyadi',
    })
    expect(mockPush).toHaveBeenCalledWith({
      name: 'registration.admission-edit',
      params: { id: 10 },
      query: { visit_id: 20, from: 'pendaftaran' },
    })
  })

  it('menjaga kontrak emit komponen kartu Pendaftaran', async () => {
    const qWrapper = mount(RegistrationQueueCard, {
      props: { queueNumber: 'P005', canPrev: true },
    })
    await qWrapper.findAll('button').find((b) => b.text().includes('Panggil')).trigger('click')
    expect(qWrapper.emitted('call')).toBeTruthy()

    const sWrapper = mount(RegistrationPatientSearchCard, {
      props: { keyword: 'Siti', birthDate: '', results: [], hasSearched: false },
    })
    await sWrapper.findAll('button').find((b) => b.text().includes('SatuSehat KYC')).trigger('click')
    expect(sWrapper.emitted('open-kyc')).toBeTruthy()

    const lWrapper = mount(RegistrationPatientListCard, {
      props: {
        admissions: [],
        totalCount: 0,
        currentPage: 1,
        lastPage: 1,
        perPage: 10,
        from: 0,
        to: 0,
      },
      global: { stubs: { Teleport: true } },
    })
    const antrianSortBtn = lWrapper
      .findAll('thead th button')
      .find((b) => b.text().includes('No. Antrian'))
    await antrianSortBtn.trigger('click')
    expect(lWrapper.emitted('sort')[0]).toEqual(['antrian'])
  })
})
