import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import patientService from '@/services/registration/patient.service'
import PatientDetailModal from '../components/PatientDetailModal.vue'

vi.mock('@/services/registration/patient.service', () => ({
  default: {
    getAdmissions: vi.fn(),
    getTimeline: vi.fn(),
  },
}))

describe('PatientDetailModal', () => {
  const mockPatient = {
    id: 777,
    medical_record_number: '77-16-16',
    nik: '3305081212000001',
    name: 'Bambang Pamungkas',
    gender: 'L',
    birth_place: 'Kebumen',
    birth_date: '2000-12-12',
    nationality: 'WNI',
    blood_type: 'O',
    religion: 'Islam',
    marital_status: 'Belum Kawin',
    phone: '081234567890',
    address: 'Desa Tlogorejo RT 01 RW 02',
    postal_code: '54395',
    region: {
      province: { id: '33', name: 'JAWA TENGAH' },
      regency: { id: '3305', name: 'KABUPATEN KEBUMEN' },
      district: { id: '3305081', name: 'BONOROWO' },
      village: { id: '32743', name: 'TLOGOREJO' },
    },
    education: { id: 7, name: 'S1' },
    occupation: { id: 11, name: 'Karyawan Swasta' },
    guarantor: { id: 2, name: 'UMUM', type: 'UMUM' },
    insurance_number: null,
    allergies: {
      status: 'ada',
      notes: 'Alergi Dingin & Debu',
    },
    fast_track: true,
    emergency_contact: {
      name: 'Person Wali',
      relationship: 'Orang Tua',
      phone: '08111111111',
      address: 'Kebumen',
    },
    registered_at: '2024-11-14 08:33:00',
    is_active: true,
  }

  const mockAdmissions = [
    {
      id: 464,
      patient_id: 777,
      admission_time: '2024-11-14 08:33:00',
      reason: 'Pemeriksaan rutin keluhan pusing',
      entry_mode: 'poliklinik',
      status: '1',
      status_label: 'Aktif',
      guarantor: { id: 2, name: 'UMUM' },
      visits: [
        {
          id: 695,
          polyclinic: { id: 14, name: 'Poliklinik Penyakit Dalam' },
          doctor: { id: 62, name: 'dr. Dokter Spesialis' },
          case_type: 'pemeriksaan kasus baru',
          service_status: 'Ya',
          service_status_label: 'Selesai Dilayani',
          billing_status: 'sudah bayar',
          examination_time: '2024-11-14 08:45:00',
        },
      ],
    },
  ]

  const mockTimelineEvents = [
    {
      id: 'billing-301',
      type: 'billing',
      category: 'Billing',
      title: 'Tagihan Invoice INV-2024-11-001',
      timestamp: '2024-11-14 10:00:00',
      unit: 'Kasir / Billing',
      practitioner: null,
      status: 'Lunas',
      status_variant: 'success',
      notes: 'No. Inv: INV-2024-11-001 • Total: Rp 175.000',
    },
    {
      id: 'lab-201',
      type: 'laboratorium',
      category: 'Laboratorium',
      title: 'Pemeriksaan Lab: Hematologi Lengkap',
      timestamp: '2024-11-14 09:30:00',
      unit: 'Laboratorium',
      practitioner: 'dr. Dokter Spesialis',
      status: 'Hasil Selesai',
      status_variant: 'success',
      notes: 'No. Reg: LAB-2024-001 • Resume: Hb normal',
    },
  ]

  beforeEach(() => {
    vi.clearAllMocks()
    patientService.getAdmissions.mockResolvedValue({
      data: mockAdmissions,
      meta: { current_page: 1, per_page: 50, last_page: 1, total: 1, from: 1, to: 1 },
    })
    patientService.getTimeline.mockResolvedValue({
      data: mockTimelineEvents,
    })
  })

  afterEach(() => {
    document.body.innerHTML = ''
  })

  function mountModal(props = {}) {
    return mount(PatientDetailModal, {
      props: {
        isOpen: true,
        patient: mockPatient,
        ...props,
      },
      global: {
        stubs: { Teleport: true },
      },
    })
  }

  it('merender Tab 1 (Info Pasien) secara default dengan data lengkap', () => {
    const wrapper = mountModal()

    const dialog = wrapper.find('[role="dialog"]')
    expect(dialog.exists()).toBe(true)
    expect(wrapper.text()).toContain('Bambang Pamungkas')
    expect(wrapper.text()).toContain('77-16-16')
    expect(wrapper.text()).toContain('Pasien Aktif')
    expect(wrapper.text()).toContain('Fast Track')

    const infoTab = wrapper.find('[role="tab"]#tab-info')
    expect(infoTab.attributes('aria-selected')).toBe('true')
    expect(wrapper.find('[role="tabpanel"]#tabpanel-info').exists()).toBe(true)
    expect(wrapper.text()).toContain('Ada Alergi: Alergi Dingin & Debu')
    expect(wrapper.text()).toContain('TLOGOREJO')
    expect(wrapper.text()).toContain('Person Wali')
  })

  it('memuat riwayat kunjungan ketika Tab Riwayat Kunjungan dipilih dan menolak metadata invalid', async () => {
    const wrapper = mountModal()

    await wrapper.find('[role="tab"]#tab-riwayat').trigger('click')
    await flushPromises()

    expect(patientService.getAdmissions).toHaveBeenCalledWith(777, { per_page: 50 })
    expect(wrapper.find('[role="tabpanel"]#tabpanel-riwayat').exists()).toBe(true)
    expect(wrapper.text()).toContain('Admisi #464')
    expect(wrapper.text()).toContain('Poliklinik Penyakit Dalam')

    // Halaman kosong Laravel sah
    patientService.getAdmissions.mockResolvedValueOnce({
      data: [],
      meta: { current_page: 1, per_page: 50, last_page: 1, total: 0, from: null, to: null },
    })
    await wrapper.find('[role="tab"]#tab-info').trigger('click')
    await wrapper.setProps({ patient: { ...mockPatient, id: 778, name: 'Pasien Kosong' } })
    await wrapper.find('[role="tab"]#tab-riwayat').trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('Belum Ada Riwayat Kunjungan')
  })

  it('memuat dan memfilter event Timeline Pelayanan', async () => {
    const wrapper = mountModal()

    await wrapper.find('[role="tab"]#tab-timeline').trigger('click')
    await flushPromises()

    expect(patientService.getTimeline).toHaveBeenCalledWith(777)
    expect(wrapper.text()).toContain('Tagihan Invoice INV-2024-11-001')
    expect(wrapper.text()).toContain('Pemeriksaan Lab: Hematologi Lengkap')

    const labFilterBtn = wrapper
      .find('[role="tabpanel"]#tabpanel-timeline')
      .findAll('button')
      .find((b) => b.text().includes('Laboratorium'))
    await labFilterBtn.trigger('click')

    expect(wrapper.text()).toContain('Pemeriksaan Lab: Hematologi Lengkap')
    expect(wrapper.text()).not.toContain('Tagihan Invoice INV-2024-11-001')
  })

  it('mereset tab ke Info Pasien ketika prop patient berubah', async () => {
    const wrapper = mountModal()
    await wrapper.find('[role="tab"]#tab-timeline').trigger('click')
    await flushPromises()
    expect(wrapper.find('#tabpanel-timeline').exists()).toBe(true)

    await wrapper.setProps({
      patient: { ...mockPatient, id: 888, name: 'Pasien Baru Kedua', medical_record_number: '88-18-18' },
    })
    await flushPromises()

    expect(wrapper.find('[role="tab"]#tab-info').attributes('aria-selected')).toBe('true')
    expect(wrapper.find('#tabpanel-info').exists()).toBe(true)
    expect(wrapper.text()).toContain('Pasien Baru Kedua')
  })
})
