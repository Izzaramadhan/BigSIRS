import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { reactive } from 'vue'
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { useToast } from '@/composables/core/useToast'
import { examinationService } from '@/services/examination/examination.service'
import lookupService from '@/services/core/lookup.service'
import icd10Service from '@/services/master-data/icd10.service'
import icd9CmService from '@/services/master-data/icd9cm.service'
import procedureService from '@/services/master-data/procedure'
import procedurePackagesService from '@/services/master-data/procedure-packages.service'
import { medicinesService } from '@/services/master-data/medicines.service'
import { medicinePackagesService } from '@/services/master-data/medicinePackages.service'
import { medicationSignasService } from '@/services/master-data/medicationSignas.service'
import { laboratoryGroupsService } from '@/services/master-data/laboratoryGroups.service'
import { laboratoryItemsService } from '@/services/master-data/laboratoryItems.service'
import { radiologyItemsService } from '@/services/master-data/radiologyItems.service'
import { roomsService } from '@/services/master-data/rooms.service'
import { bedsService } from '@/services/master-data/beds.service'
import ExaminationPatientView from '../ExaminationPatientView.vue'

const mockPush = vi.fn()
const mockRouteParams = reactive({ id: '55' })

function createDeferred() {
  let resolve
  let reject
  const promise = new Promise((res, rej) => {
    resolve = res
    reject = rej
  })
  return { promise, resolve, reject }
}

vi.mock('vue-router', async (importOriginal) => {
  const actual = await importOriginal()
  return {
    ...actual,
    useRouter: () => ({ push: mockPush }),
    useRoute: () => ({ params: mockRouteParams }),
  }
})

vi.mock('@/services/examination/examination.service', () => ({
  examinationService: {
    get: vi.fn(),
    updateStatus: vi.fn(),
    saveVitals: vi.fn(),
    saveClinical: vi.fn(),
    saveAllergies: vi.fn(),
    addDiagnosis: vi.fn(),
    deleteDiagnosis: vi.fn(),
    addProcedure: vi.fn(),
    deleteProcedure: vi.fn(),
    savePrescription: vi.fn(),
    saveLabOrder: vi.fn(),
    saveRadiologyOrder: vi.fn(),
  },
}))

vi.mock('@/services/core/lookup.service', () => ({
  default: {
    getDoctors: vi.fn(),
    getEmployees: vi.fn(),
    getWarehouses: vi.fn(),
    getMedicineRoutes: vi.fn(),
    getSpecializations: vi.fn(),
  },
}))
vi.mock('@/services/master-data/icd10.service', () => ({ default: { getIcd10Codes: vi.fn() } }))
vi.mock('@/services/master-data/icd9cm.service', () => ({ default: { lookup: vi.fn() } }))
vi.mock('@/services/master-data/procedure', () => ({ default: { getProcedures: vi.fn() } }))
vi.mock('@/services/master-data/procedure-packages.service', () => ({ default: { getPackages: vi.fn() } }))
vi.mock('@/services/master-data/medicines.service', () => ({ medicinesService: { list: vi.fn() } }))
vi.mock('@/services/master-data/medicinePackages.service', () => ({ medicinePackagesService: { list: vi.fn() } }))
vi.mock('@/services/master-data/medicationSignas.service', () => ({ medicationSignasService: { list: vi.fn() } }))
vi.mock('@/services/master-data/laboratoryGroups.service', () => ({ laboratoryGroupsService: { list: vi.fn() } }))
vi.mock('@/services/master-data/laboratoryItems.service', () => ({ laboratoryItemsService: { list: vi.fn() } }))
vi.mock('@/services/master-data/radiologyItems.service', () => ({ radiologyItemsService: { getItems: vi.fn() } }))
vi.mock('@/services/master-data/rooms.service', () => ({ roomsService: { list: vi.fn() } }))
vi.mock('@/services/master-data/beds.service', () => ({ bedsService: { list: vi.fn() } }))

function baseExaminationRecord(overrides = {}) {
  return {
    data: {
      id: 55,
      visit_id: 55,
      queue_number: 'A-055',
      medical_record_number: '000055',
      patient_name: 'Rina Marlina',
      gender: 'P',
      birth_date: '1995-08-12',
      polyclinic: 'Poli Umum',
      doctor: 'dr. Andhika',
      guarantor_type: 'UMUM',
      status: 'Sedang Diperiksa',
      allergy_note: '',
      vitals: null,
      soap: null,
      physical: null,
      diagnoses: [],
      procedures: [],
      orders: { pharmacy: [], lab: [], radiology: [] },
      visit_history: [],
      ...overrides,
    },
  }
}

async function clickTab(wrapper, text) {
  const btn = wrapper.findAll('[role="tab"]').find((el) => el.text().includes(text))
  expect(btn, `Tab "${text}" should exist`).toBeTruthy()
  await btn.trigger('click')
}

async function selectSubMenu(wrapper, dropdownText, menuText) {
  await clickTab(wrapper, dropdownText)
  const item = wrapper.findAll('[role="menuitem"]').find((el) => el.text().includes(menuText))
  expect(item, `Menu item "${menuText}" under "${dropdownText}" should exist`).toBeTruthy()
  await item.trigger('click')
}

describe('ExaminationPatientView — Tab-by-Tab Regression Tests', () => {
  const toast = useToast()
  enableAutoUnmount(afterEach)

  beforeEach(() => {
    vi.clearAllMocks()
    toast.clear()
    mockRouteParams.id = '55'
    delete examinationService.saveSurgeryReport
    delete examinationService.saveBidanAssessment
    delete examinationService.saveHais
    delete examinationService.saveRacikanPrescription

    examinationService.get.mockResolvedValue(baseExaminationRecord())
    lookupService.getDoctors.mockResolvedValue({
      data: [{ name: 'dr. Andhika' }, { name: 'dr. Karina, Sp.PK' }],
    })
    lookupService.getEmployees.mockResolvedValue({
      data: [
        { person: { nama: 'Ns. Budi, S.Kep' }, position: { name: 'Perawat' } },
        { person: { nama: 'Analis Dewi, A.Md.AK' }, position: { name: 'Analis Lab' } },
        { person: { nama: 'Bd. Sari, A.Md.Keb' }, position: { name: 'Bidan' } },
      ],
    })
    lookupService.getWarehouses.mockResolvedValue([{ name: 'Gudang Farmasi' }])
    lookupService.getMedicineRoutes.mockResolvedValue([{ name: 'Sesudah makan' }])
    lookupService.getSpecializations.mockResolvedValue([{ name: 'Bedah Umum' }])
    icd10Service.getIcd10Codes.mockResolvedValue({
      data: [{ id: 10, code: 'A09', name: 'Diare akut' }],
    })
    icd9CmService.lookup.mockResolvedValue({ data: [{ id: 9, code: '99.21', name: 'Injeksi' }] })
    procedureService.getProcedures.mockResolvedValue({
      data: [{ id: 20, code: 'PRC-20', name: 'Perawatan Luka', tariff: 85000 }],
    })
    procedurePackagesService.getPackages.mockResolvedValue({ data: { data: [] } })
    medicinesService.list.mockResolvedValue({
      data: [{ id: 30, code: 'MED-30', name: 'Paracetamol 500mg', selling_price_per_unit: 2000 }],
    })
    medicinePackagesService.list.mockResolvedValue({ data: [] })
    medicationSignasService.list.mockResolvedValue({ data: [{ name: '3 x 1' }] })
    laboratoryGroupsService.list.mockResolvedValue({
      data: [
        {
          id: 40,
          name: 'Hematologi',
          price: 90000,
          items: [{ id: 41, code: 'LAB-HB', name: 'Hemoglobin', price: 35000 }],
        },
      ],
    })
    laboratoryItemsService.list.mockResolvedValue({ data: [] })
    radiologyItemsService.getItems.mockResolvedValue({
      data: [{ id: 50, code: 'RAD-THX', name: 'Thorax PA', price: 150000, group: { name: 'Rontgen' } }],
    })
    roomsService.list.mockResolvedValue({ data: [] })
    bedsService.list.mockResolvedValue({ data: [] })
  })

  afterEach(() => {
    toast.clear()
  })

  it('1. Alergi: saves note on success, rejects cleanly on error, and hydrates on reload', async () => {
    examinationService.saveAllergies
      .mockResolvedValueOnce({ data: { allergy_note: 'Alergi Amoksisilin' } })
      .mockRejectedValueOnce({ response: { status: 500, data: { message: 'Database gagal.' } } })

    const wrapper = mount(ExaminationPatientView)
    await flushPromises()

    await clickTab(wrapper, 'ALERGI')
    await wrapper.find('textarea').setValue('Alergi Amoksisilin')
    const saveAllergyBtn = wrapper.findAll('button').find((b) => b.text().includes('Simpan Alergi'))
    await saveAllergyBtn.trigger('click')
    await flushPromises()

    expect(examinationService.saveAllergies).toHaveBeenCalledWith(55, {
      allergy_note: 'Alergi Amoksisilin',
      notes: 'Alergi Amoksisilin',
    })
    expect(toast.toasts.value[0].tone).toBe('success')

    // Error state must not report success
    toast.clear()
    await saveAllergyBtn.trigger('click')
    await flushPromises()
    expect(toast.toasts.value[0].tone).toBe('danger')
    expect(toast.toasts.value[0].message).toContain('Database gagal.')

    // Reload persistence verification
    examinationService.get.mockResolvedValueOnce(
      baseExaminationRecord({ allergy_note: 'Alergi Amoksisilin' }),
    )
    const reloaded = mount(ExaminationPatientView)
    await flushPromises()
    await clickTab(reloaded, 'ALERGI')
    expect(reloaded.find('textarea').element.value).toBe('Alergi Amoksisilin')
  })

  it('2. Asesmen: saves Dokter & Perawat vitals/clinical, blocks fake success on error, and reloads cleanly', async () => {
    examinationService.saveVitals.mockResolvedValue({ data: {} })
    examinationService.saveClinical
      .mockResolvedValueOnce({ data: {} })
      .mockRejectedValueOnce({ response: { status: 422, data: { message: 'Validasi klinis gagal' } } })

    const wrapper = mount(ExaminationPatientView)
    await flushPromises()

    await selectSubMenu(wrapper, 'PEMERIKSAAN', 'ASESMEN AWAL DOKTER')
    await wrapper.find('input#dokter-sistole').setValue('125')
    await wrapper.find('input#dokter-diastole').setValue('82')
    await wrapper.find('textarea#dokter-assesmen').setValue('ISPA Akut')
    const saveDokterBtn = wrapper.findAll('button').find((b) => b.text().includes('Simpan Asesmen Dokter'))
    await saveDokterBtn.trigger('click')
    await flushPromises()

    expect(examinationService.saveVitals).toHaveBeenCalledWith(
      55,
      expect.objectContaining({ systole: '125', diastole: '82', blood_pressure: '125/82' }),
    )
    expect(examinationService.saveClinical).toHaveBeenCalledWith(
      55,
      expect.objectContaining({ assessment: 'ISPA Akut' }),
    )
    expect(toast.toasts.value[0].tone).toBe('success')

    // Failure branch
    toast.clear()
    await saveDokterBtn.trigger('click')
    await flushPromises()
    expect(toast.toasts.value[0].tone).toBe('danger')
    expect(toast.toasts.value[0].message).toContain('Validasi klinis gagal')

    // Reload Perawat + Dokter hydration without mock defaults
    examinationService.get.mockResolvedValueOnce(
      baseExaminationRecord({
        vitals: { blood_pressure: '125/82', heart_rate: '88' },
        soap: { assessment: 'ISPA Akut', objective: 'Ronki -/-', plan: 'Istirahat' },
        physical: { general: 'Compos mentis', localis: 'Faring hiperemis' },
      }),
    )
    const reloaded = mount(ExaminationPatientView)
    await flushPromises()
    await selectSubMenu(reloaded, 'PEMERIKSAAN', 'ASESMEN AWAL PERAWAT')
    expect(reloaded.find('input#nurse-sistole').element.value).toBe('125')
    expect(reloaded.find('textarea#nurse-physical-exam').element.value).toBe('Faring hiperemis')
  })

  it('3. Diagnosis & Tindakan: adds ICD-10 and procedures from API catalogs, handles errors, and hydrates on reload', async () => {
    examinationService.addDiagnosis
      .mockResolvedValueOnce({
        data: { id: 901, code: 'A09', name: 'Diare akut', type: 'Primer', case_type: 'Kasus Baru', notes: '' },
      })
      .mockRejectedValueOnce({ response: { status: 422, data: { message: 'Diagnosis duplikat' } } })

    examinationService.addProcedure.mockResolvedValueOnce({
      data: { id: 902, procedure_id: 20, code: 'PRC-20', name: 'Perawatan Luka', price: 85000, qty: 1, subtotal: 85000 },
    })

    const wrapper = mount(ExaminationPatientView)
    await flushPromises()

    await clickTab(wrapper, 'DIAGNOSIS')
    await wrapper.find('input#cari-icd10').trigger('focus')
    await wrapper.findAll('button').find((b) => b.text().includes('Diare akut')).trigger('click')
    await flushPromises()
    expect(examinationService.addDiagnosis).toHaveBeenCalled()
    expect(wrapper.text()).toContain('A09')

    toast.clear()
    await wrapper.find('input#cari-icd10').trigger('focus')
    await wrapper.findAll('button').find((b) => b.text().includes('Diare akut')).trigger('click')
    await flushPromises()
    expect(toast.toasts.value[0].tone).toBe('danger')
    expect(toast.toasts.value[0].message).toContain('Diagnosis duplikat')

    await clickTab(wrapper, 'TINDAKAN')
    await wrapper.find('input#cari-tindakan').trigger('focus')
    await wrapper.findAll('button').find((b) => b.text().includes('Perawatan Luka')).trigger('click')
    await flushPromises()
    expect(examinationService.addProcedure).toHaveBeenCalledWith(
      55,
      expect.objectContaining({ procedure_id: 20, qty: 1 }),
    )
    expect(wrapper.text()).toContain('Perawatan Luka')

    // Reload hydration
    examinationService.get.mockResolvedValueOnce(
      baseExaminationRecord({
        diagnoses: [{ id: 901, code: 'A09', name: 'Diare akut', type: 'Primer', notes: 'Kontrol' }],
        procedures: [{ id: 902, procedure_id: 20, name: 'Perawatan Luka', price: 85000, qty: 1 }],
      }),
    )
    const reloaded = mount(ExaminationPatientView)
    await flushPromises()
    await clickTab(reloaded, 'DIAGNOSIS')
    expect(reloaded.text()).toContain('A09')
    expect(reloaded.find('input[placeholder="Catatan diagnosis..."]').element.value).toBe('Kontrol')
  })

  it('4. Resep: picks from API medicine catalog without fake prices, saves, handles API error, and reloads cleanly', async () => {
    examinationService.savePrescription
      .mockRejectedValueOnce({ response: { status: 500, data: { message: 'Farmasi offline' } } })
      .mockResolvedValueOnce({ data: { id: 777 } })

    const wrapper = mount(ExaminationPatientView)
    await flushPromises()

    await selectSubMenu(wrapper, 'ORDER', 'RESEP')
    await wrapper.find('input#cari-obat-resep').trigger('focus')
    await wrapper.findAll('button').find((b) => b.text().includes('Paracetamol 500mg')).trigger('click')
    expect(wrapper.text()).toContain('Rp')

    // API failure does not falsely claim saved
    const saveBtn = wrapper.findAll('button').find((b) => b.text().includes('Simpan Resep'))
    await saveBtn.trigger('click')
    await flushPromises()
    expect(toast.toasts.value.at(-1).tone).toBe('danger')
    expect(toast.toasts.value.at(-1).message).toContain('Farmasi offline')

    // Retry succeeds cleanly without duplicates
    toast.clear()
    await saveBtn.trigger('click')
    await flushPromises()
    expect(examinationService.savePrescription).toHaveBeenCalledTimes(2)
    expect(toast.toasts.value.at(-1).tone).toBe('success')

    // Reload persistence
    examinationService.get.mockResolvedValueOnce(
      baseExaminationRecord({
        orders: {
          pharmacy: [{ prescription_id: 777, medicine_name: 'Paracetamol 500mg', quantity: 10, signa: '3 x 1' }],
          lab: [],
          radiology: [],
        },
      }),
    )
    const reloaded = mount(ExaminationPatientView)
    await flushPromises()
    await selectSubMenu(reloaded, 'ORDER', 'RESEP')
    expect(reloaded.text()).toContain('Paracetamol 500mg')
  })

  it('5. Lab & Radiologi: validates required metadata, saves to server, prevents duplicate reposts on reload', async () => {
    examinationService.saveLabOrder.mockResolvedValueOnce({ data: { id: 888 } })
    examinationService.saveRadiologyOrder.mockResolvedValueOnce({ data: { id: 999 } })

    const wrapper = mount(ExaminationPatientView)
    await flushPromises()

    // Lab flow
    await selectSubMenu(wrapper, 'ORDER', 'LABORATORIUM')
    const hbCheck = wrapper.find('input[type="checkbox"][value="LAB-HB"]')
    await hbCheck.setValue(true)

    const saveLabBtn = wrapper.findAll('button').find((b) => b.text().includes('Simpan Order Laboratorium'))
    await saveLabBtn.trigger('click')
    expect(wrapper.text()).toContain('DPJP Laboratorium wajib dipilih.')

    // Pick DPJP & Lab Staff
    await wrapper.find('#lab-dpjp-select').trigger('click')
    await wrapper.findAll('[role="option"]').find((o) => o.text().includes('Sp.PK')).trigger('click')
    await wrapper.find('#lab-staff-select').trigger('click')
    await wrapper.findAll('[role="option"]').find((o) => o.text().includes('Analis Dewi')).trigger('click')

    await saveLabBtn.trigger('click')
    await flushPromises()

    expect(examinationService.saveLabOrder).toHaveBeenCalledWith(
      55,
      expect.objectContaining({
        items: [expect.objectContaining({ name: 'Hemoglobin', item_id: 41 })],
      }),
    )

    // Radiology flow
    await selectSubMenu(wrapper, 'ORDER', 'RADIOLOGI')
    await wrapper.find('input[type="checkbox"][value="RAD-THX"]').setValue(true)
    const saveRadBtn = wrapper.findAll('button').find((b) => b.text().includes('Simpan Order Umum/Residen'))
    await saveRadBtn.trigger('click')
    await flushPromises()

    expect(examinationService.saveRadiologyOrder).toHaveBeenCalledWith(
      55,
      expect.objectContaining({
        items: [expect.objectContaining({ name: 'Thorax PA', item_id: 50 })],
      }),
    )

    // Reload test: server returns only { order_id, name } without code — checkbox must hydrate & stay read-only!
    examinationService.get.mockResolvedValueOnce(
      baseExaminationRecord({
        orders: {
          pharmacy: [],
          lab: [{ order_id: 888, name: 'Hemoglobin' }],
          radiology: [{ order_id: 999, name: 'Thorax PA' }],
        },
      }),
    )
    const reloaded = mount(ExaminationPatientView)
    await flushPromises()
    await selectSubMenu(reloaded, 'ORDER', 'LABORATORIUM')
    const reloadedHbCheck = reloaded.find('input[type="checkbox"][value="LAB-HB"]')
    expect(reloadedHbCheck.element.checked).toBe(true)
    expect(reloadedHbCheck.attributes('disabled')).toBeDefined()
    expect(reloaded.find('button[aria-label="Hapus item lab (baca saja)"]').attributes('disabled')).toBeDefined()

    // No new lab items -> Save stays disabled and cannot duplicate API post
    const reloadedSaveLabBtn = reloaded.findAll('button').find((b) => b.text().includes('Simpan Order Laboratorium'))
    expect(reloadedSaveLabBtn.attributes('disabled')).toBeDefined()
    await reloadedSaveLabBtn.trigger('click')
    expect(examinationService.saveLabOrder).toHaveBeenCalledTimes(1)

    await selectSubMenu(reloaded, 'ORDER', 'RADIOLOGI')
    const reloadedThxCheck = reloaded.find('input[type="checkbox"][value="RAD-THX"]')
    expect(reloadedThxCheck.element.checked).toBe(true)
    expect(reloadedThxCheck.attributes('disabled')).toBeDefined()
    expect(reloaded.find('button[aria-label="Hapus item radiologi (baca saja)"]').attributes('disabled')).toBeDefined()
    expect(
      reloaded.findAll('button').find((b) => b.text().includes('Simpan Order Umum/Residen')).attributes('disabled'),
    ).toBeDefined()
  })

  it('6. Laporan Operasi & Resume: preserves server-vs-draft rules, removes fake blood type, and guards Selesai API error', async () => {
    examinationService.updateStatus
      .mockRejectedValueOnce({ response: { status: 422, data: { message: 'Belum diizinkan selesai' } } })
      .mockResolvedValueOnce({ data: { id: 55, status: 'Selesai' } })

    const wrapper = mount(ExaminationPatientView)
    await flushPromises()

    // Request #1 draft protection when API endpoint absent
    await selectSubMenu(wrapper, 'OPERASI', 'LAPORAN OPERASI')
    expect(wrapper.text()).toContain('Draf Sementara')
    const saveSurgeryBtn = wrapper.findAll('button').find((b) => b.text().trim() === 'Simpan')
    expect(saveSurgeryBtn.attributes('disabled')).toBeDefined()

    // Resume flow: blood_type empty must render em-dash instead of hardcoded 'O'
    await clickTab(wrapper, 'RESUME MEDIS')
    expect(wrapper.text()).not.toContain('°C • O')
    expect(wrapper.text()).toContain('°C • —')

    const completeBtn = wrapper.findAll('button').find((b) => b.text().includes('Selesai Pemeriksaan'))
    await completeBtn.trigger('click')
    await flushPromises()
    expect(toast.toasts.value.at(-1).tone).toBe('danger')
    expect(toast.toasts.value.at(-1).message).toContain('Belum diizinkan selesai')

    toast.clear()
    await completeBtn.trigger('click')
    await flushPromises()
    expect(examinationService.updateStatus).toHaveBeenCalledWith(55, 'Selesai')
    expect(toast.toasts.value.at(-1).tone).toBe('success')
    expect(wrapper.text()).toContain('Selesai')
  })

  it('7. Lab error guard + Bidan & HAIs show Draf Sementara without fake success when save API is absent, and persist when API is enabled', async () => {
    examinationService.saveLabOrder.mockRejectedValueOnce({
      response: { status: 500, data: { message: 'LIS tidak merespons' } },
    })
    examinationService.saveVitals.mockResolvedValue({ data: {} })
    examinationService.saveClinical.mockResolvedValue({ data: {} })

    const wrapper = mount(ExaminationPatientView)
    await flushPromises()

    await selectSubMenu(wrapper, 'ORDER', 'LABORATORIUM')
    await wrapper.find('input[type="checkbox"][value="LAB-HB"]').setValue(true)
    await wrapper.find('#lab-dpjp-select').trigger('click')
    await wrapper.findAll('[role="option"]').find((o) => o.text().includes('Sp.PK')).trigger('click')
    await wrapper.find('#lab-staff-select').trigger('click')
    await wrapper.findAll('[role="option"]').find((o) => o.text().includes('Analis Dewi')).trigger('click')
    await wrapper.findAll('button').find((b) => b.text().includes('Simpan Order Laboratorium')).trigger('click')
    await flushPromises()

    expect(toast.toasts.value.at(-1).tone).toBe('danger')
    expect(toast.toasts.value.at(-1).message).toContain('LIS tidak merespons')

    // Monitor HAIs tanpa API simpan -> status Draf Sementara, tombol dikunci, tidak ada fake success
    toast.clear()
    await selectSubMenu(wrapper, 'PEMERIKSAAN', 'MONITOR HAIS')
    expect(wrapper.text()).toContain('Draf Sementara')
    expect(wrapper.text()).toContain('API penyimpanan Monitor HAIs ke server belum tersedia')
    const saveHaisBtn = wrapper.findAll('button').find((b) => b.text().includes('Simpan Monitor HAIs'))
    expect(saveHaisBtn.attributes('disabled')).toBeDefined()
    expect(examinationService.saveClinical).not.toHaveBeenCalled()

    // Asesmen Awal Bidan tanpa API simpan -> status Draf Sementara, tombol dikunci, tidak ada fake success
    await selectSubMenu(wrapper, 'PEMERIKSAAN', 'ASESMEN AWAL BIDAN')
    expect(wrapper.text()).toContain('Draf Sementara')
    expect(wrapper.text()).toContain('API penyimpanan Asesmen Awal Bidan ke server belum tersedia')
    const saveBidanBtn = wrapper.findAll('button').find((b) => b.text().includes('Simpan Asesmen Bidan'))
    expect(saveBidanBtn.attributes('disabled')).toBeDefined()
    expect(examinationService.saveClinical).not.toHaveBeenCalled()

    // Saat API Bidan & HAIs diaktifkan -> kirim ke endpoint masing-masing dan ubah lencana menjadi Tersimpan di Server
    examinationService.saveBidanAssessment = vi.fn().mockResolvedValueOnce({
      data: { visit_id: 55, chief_complaint: 'Kontraksi teratur', persisted: true },
    })
    examinationService.saveHais = vi.fn().mockResolvedValueOnce({
      data: { visit_id: 55, logs: [{ id: 'H-1', value: 'Tidak ada' }], persisted: true },
    })
    const wrapperWithApi = mount(ExaminationPatientView)
    await flushPromises()

    await selectSubMenu(wrapperWithApi, 'PEMERIKSAAN', 'ASESMEN AWAL BIDAN')
    await wrapperWithApi.find('textarea#bidan-chief-complaint').setValue('Kontraksi teratur')
    await wrapperWithApi.findAll('button').find((b) => b.text().includes('Simpan Asesmen Bidan')).trigger('click')
    await flushPromises()
    expect(examinationService.saveBidanAssessment).toHaveBeenCalledWith(
      55,
      expect.objectContaining({ chief_complaint: 'Kontraksi teratur' }),
    )
    expect(wrapperWithApi.text()).toContain('Tersimpan di Server')
    expect(toast.toasts.value.at(-1).tone).toBe('success')

    toast.clear()
    await selectSubMenu(wrapperWithApi, 'PEMERIKSAAN', 'MONITOR HAIS')
    await wrapperWithApi.findAll('button').find((b) => b.text().includes('Simpan Monitor HAIs')).trigger('click')
    await flushPromises()
    expect(examinationService.saveHais).toHaveBeenCalledWith(
      55,
      expect.objectContaining({ logs: expect.any(Array) }),
    )
    expect(wrapperWithApi.text()).toContain('Tersimpan di Server')
    expect(toast.toasts.value.at(-1).tone).toBe('success')
  })

  it('8. Laporan Operasi with server API enabled & Tagihan verified pricing without hardcoded prices', async () => {
    examinationService.saveSurgeryReport = vi.fn().mockResolvedValueOnce({
      data: { pre_op_diagnosis: '', post_op_diagnosis: '', findings: 'Appendektomi selesai aman', persisted: true },
    })
    examinationService.get.mockResolvedValueOnce(
      baseExaminationRecord({
        orders: {
          pharmacy: [{ prescription_id: 1, medicine_name: 'Amoxicillin', quantity: 2, price: null }],
          lab: [],
          radiology: [],
        },
      }),
    )

    const wrapper = mount(ExaminationPatientView)
    await flushPromises()

    await clickTab(wrapper, 'TAGIHAN')
    expect(wrapper.text()).toContain('Amoxicillin')
    expect(wrapper.text()).toContain('Tarif Belum Tersedia')
    expect(wrapper.text()).not.toContain('12.500')

    await selectSubMenu(wrapper, 'OPERASI', 'LAPORAN OPERASI')
    await wrapper.find('textarea#laporan-operasi-text').setValue('Appendektomi selesai aman')
    await wrapper.findAll('button').find((b) => b.text().trim() === 'Simpan').trigger('click')
    await flushPromises()

    expect(examinationService.saveSurgeryReport).toHaveBeenCalledWith(
      55,
      expect.objectContaining({ findings: 'Appendektomi selesai aman' }),
    )
    expect(wrapper.text()).toContain('Tersimpan di Server')
  })

  it('9. Cross-visit isolation: late allergy response from visit A does not overwrite visit B or leak into assessment B, and saves stay locked while loading', async () => {
    const saveAllergyA = createDeferred()
    const loadB = createDeferred()

    examinationService.get
      .mockResolvedValueOnce(
        baseExaminationRecord({
          id: 55,
          visit_id: 55,
          patient_name: 'Pasien Kunjungan A',
          allergy_note: '',
        }),
      )
      .mockReturnValueOnce(loadB.promise)
    examinationService.saveAllergies.mockReturnValueOnce(saveAllergyA.promise)
    examinationService.saveVitals.mockResolvedValueOnce({ data: {} })
    examinationService.saveClinical.mockResolvedValueOnce({ data: {} })

    const wrapper = mount(ExaminationPatientView)
    await flushPromises()
    expect(wrapper.text()).toContain('Pasien Kunjungan A')

    // Mulai simpan alergi di kunjungan A (masih pending)
    await clickTab(wrapper, 'ALERGI')
    await wrapper.find('textarea').setValue('Alergi Sulfonamida A')
    await wrapper.findAll('button').find((b) => b.text().includes('Simpan Alergi')).trigger('click')
    expect(examinationService.saveAllergies).toHaveBeenCalledWith(55, {
      allergy_note: 'Alergi Sulfonamida A',
      notes: 'Alergi Sulfonamida A',
    })

    // Pindah ke kunjungan B sebelum respons A selesai
    mockRouteParams.id = '77'
    await flushPromises()

    // Selama kunjungan B masih dimuat, aksi simpan harus terkunci
    expect(wrapper.text()).toContain('Memuat data kunjungan pasien... Aksi simpan dikunci hingga pemuatan selesai.')
    await clickTab(wrapper, 'ALERGI')
    const lockedSaveAllergyBtn = wrapper.findAll('button').find((b) => b.text().includes('Simpan Alergi'))
    expect(lockedSaveAllergyBtn.attributes('disabled')).toBeDefined()
    await selectSubMenu(wrapper, 'PEMERIKSAAN', 'ASESMEN AWAL DOKTER')
    const lockedSaveDokterBtn = wrapper.findAll('button').find((b) => b.text().includes('Simpan Asesmen Dokter'))
    expect(lockedSaveDokterBtn.attributes('disabled')).toBeDefined()

    // Selesaikan pemuatan kunjungan B (tidak memiliki alergi)
    loadB.resolve(
      baseExaminationRecord({
        id: 77,
        visit_id: 77,
        patient_name: 'Pasien Kunjungan B',
        allergy_note: '',
      }),
    )
    await flushPromises()
    expect(wrapper.text()).toContain('Pasien Kunjungan B')

    // Respons simpan alergi kunjungan A tiba terlambat setelah B terbuka
    toast.clear()
    saveAllergyA.resolve({ data: { visit_id: 55, allergy_note: 'Alergi Sulfonamida A' } })
    await flushPromises()

    // Tampilan B & tab Alergi tidak boleh tertimpa catatan kunjungan A
    expect(wrapper.find('[title="Pasien memiliki catatan alergi"]').exists()).toBe(false)
    await clickTab(wrapper, 'ALERGI')
    expect(wrapper.find('textarea').element.value).toBe('')
    expect(toast.toasts.value).toHaveLength(0)

    // Simpan asesmen pada kunjungan B tidak boleh ikut mengirim catatan alergi kunjungan A
    await selectSubMenu(wrapper, 'PEMERIKSAAN', 'ASESMEN AWAL DOKTER')
    await wrapper.find('textarea#dokter-assesmen').setValue('Observasi Keluhan B')
    const saveDokterBtn = wrapper.findAll('button').find((b) => b.text().includes('Simpan Asesmen Dokter'))
    expect(saveDokterBtn.attributes('disabled')).toBeUndefined()
    await saveDokterBtn.trigger('click')
    await flushPromises()

    expect(examinationService.saveClinical).toHaveBeenCalledWith(
      77,
      expect.objectContaining({
        assessment: 'Observasi Keluhan B',
      }),
    )
    expect(examinationService.saveClinical.mock.calls[0][1]).not.toHaveProperty('allergy_note')
    expect(examinationService.saveClinical.mock.calls[0][1]).not.toHaveProperty('ket_riwayat_alergi_obat_makanan')
  })

  it('10. Resep Racikan: shows Draf Sementara and refuses false sync when racikan API is unavailable, then persists via API when enabled', async () => {
    examinationService.savePrescription.mockResolvedValueOnce({ data: { id: 700 } })

    const wrapper = mount(ExaminationPatientView)
    await flushPromises()

    await selectSubMenu(wrapper, 'ORDER', 'RESEP')
    await wrapper.find('input#racikan-name').setValue('Racikan Demam Anak')
    await wrapper.find('input#cari-obat-racikan').trigger('focus')
    await wrapper.findAll('button').find((b) => b.text().includes('MED-30')).trigger('click')
    await wrapper.findAll('button').find((b) => b.text().includes('Tambah Racikan')).trigger('click')
    await flushPromises()

    expect(wrapper.text()).toContain('Racikan Demam Anak')
    expect(wrapper.text()).toContain('Draf Sementara')
    expect(wrapper.text()).toContain('API penyimpanan resep racikan ke server belum tersedia')

    // Saat hanya ada racikan dan API racikan belum ada -> tombol Simpan Resep dikunci & tidak pernah menyatakan tersinkron
    const saveResepBtn = wrapper.findAll('button').find((b) => b.text().includes('Simpan Resep'))
    expect(saveResepBtn.attributes('disabled')).toBeDefined()
    expect(examinationService.savePrescription).not.toHaveBeenCalled()
    expect(toast.toasts.value).toHaveLength(0)

    // Tambah obat non-racikan -> Simpan Resep aktif, kirim non-racikan, tetapi beri warning bahwa racikan tetap draf
    await wrapper.find('input#cari-obat-resep').trigger('focus')
    await wrapper.findAll('button').find((b) => b.text().includes('Paracetamol 500mg')).trigger('click')
    expect(saveResepBtn.attributes('disabled')).toBeUndefined()
    await saveResepBtn.trigger('click')
    await flushPromises()

    expect(examinationService.savePrescription).toHaveBeenCalledTimes(1)
    expect(toast.toasts.value.at(-1).tone).toBe('danger')
    expect(toast.toasts.value.at(-1).title).toBe('Simpan Sebagian')
    expect(wrapper.text()).toContain('Draf Sementara')

    // Saat API racikan diaktifkan -> hanya menambah racikan tetap bisa disimpan & terkonfirmasi di server
    toast.clear()
    examinationService.saveRacikanPrescription = vi.fn().mockResolvedValueOnce({
      data: { visit_id: 55, id: 701 },
    })
    const wrapperWithApi = mount(ExaminationPatientView)
    await flushPromises()

    await selectSubMenu(wrapperWithApi, 'ORDER', 'RESEP')
    await wrapperWithApi.find('input#racikan-name').setValue('Racikan Batuk')
    await wrapperWithApi.find('input#cari-obat-racikan').trigger('focus')
    await wrapperWithApi.findAll('button').find((b) => b.text().includes('MED-30')).trigger('click')
    await wrapperWithApi.findAll('button').find((b) => b.text().includes('Tambah Racikan')).trigger('click')
    await flushPromises()

    const saveWithApiBtn = wrapperWithApi.findAll('button').find((b) => b.text().includes('Simpan Resep'))
    expect(saveWithApiBtn.attributes('disabled')).toBeUndefined()
    await saveWithApiBtn.trigger('click')
    await flushPromises()

    expect(examinationService.saveRacikanPrescription).toHaveBeenCalledWith(
      55,
      expect.objectContaining({
        items: [expect.objectContaining({ name: 'Racikan Batuk' })],
      }),
    )
    expect(wrapperWithApi.text()).toContain('Tersimpan di Server')
    expect(toast.toasts.value.at(-1).tone).toBe('success')
  })

  it('11. Concurrent same-visit saves: assessment save never overwrites latest saved allergy note and persists after reload', async () => {
    const saveAllergy = createDeferred()
    const saveClinical = createDeferred()

    const simulatedServerState = {
      allergy: 'Alergi Debu Lama',
      assessment: 'Keluhan Awal',
    }

    examinationService.get.mockImplementation(async () =>
      baseExaminationRecord({
        id: 55,
        visit_id: 55,
        allergy_note: simulatedServerState.allergy,
        subjective: simulatedServerState.assessment,
      }),
    )
    examinationService.saveAllergies.mockImplementation(async (_id, payload) => {
      const res = await saveAllergy.promise
      simulatedServerState.allergy = payload.allergy_note
      return res
    })
    examinationService.saveVitals.mockResolvedValue({ data: {} })
    examinationService.saveClinical.mockImplementation(async (_id, payload) => {
      const res = await saveClinical.promise
      if (Object.prototype.hasOwnProperty.call(payload, 'allergy_note')) {
        simulatedServerState.allergy = payload.allergy_note
      }
      if (Object.prototype.hasOwnProperty.call(payload, 'ket_riwayat_alergi_obat_makanan')) {
        simulatedServerState.allergy = payload.ket_riwayat_alergi_obat_makanan
      }
      simulatedServerState.assessment = payload.assessment
      return res
    })

    const wrapper = mount(ExaminationPatientView)
    await flushPromises()

    // Mulai simpan alergi di tab Alergi
    await clickTab(wrapper, 'ALERGI')
    await wrapper.find('textarea').setValue('Alergi Penisilin Terbaru')
    await wrapper.findAll('button').find((b) => b.text().includes('Simpan Alergi')).trigger('click')

    // Bersamaan di kunjungan yang sama, simpan Asesmen Awal Dokter
    await selectSubMenu(wrapper, 'PEMERIKSAAN', 'ASESMEN AWAL DOKTER')
    await wrapper.find('textarea#dokter-assesmen').setValue('ISPA Akut')
    await wrapper.findAll('button').find((b) => b.text().includes('Simpan Asesmen Dokter')).trigger('click')

    expect(examinationService.saveClinical).toHaveBeenCalledTimes(1)
    const sentClinicalPayload = examinationService.saveClinical.mock.calls[0][1]
    expect(sentClinicalPayload.assessment).toBe('ISPA Akut')
    expect(sentClinicalPayload).not.toHaveProperty('allergy_note')
    expect(sentClinicalPayload).not.toHaveProperty('ket_riwayat_alergi_obat_makanan')
    expect(sentClinicalPayload).not.toHaveProperty('notes')

    // Simpan alergi selesai lebih dulu, diikuti permintaan asesmen selesai belakangan
    saveAllergy.resolve({ data: { visit_id: 55, allergy_note: 'Alergi Penisilin Terbaru' } })
    await flushPromises()
    saveClinical.resolve({ data: { visit_id: 55 } })
    await flushPromises()

    expect(simulatedServerState.allergy).toBe('Alergi Penisilin Terbaru')

    // Muat ulang: catatan alergi terbaru tetap bertahan dan tidak kembali ke versi lama
    const reloaded = mount(ExaminationPatientView)
    await flushPromises()
    await clickTab(reloaded, 'ALERGI')
    expect(reloaded.find('textarea').element.value).toBe('Alergi Penisilin Terbaru')
  })

  it('12. Submitted prescription rows stay read-only after save and reload without false sync toasts', async () => {
    examinationService.get
      .mockResolvedValueOnce(
        baseExaminationRecord({
          orders: {
            pharmacy: [
              {
                id: 101,
                prescription_id: 777,
                medicine_name: 'Amoxicillin 500mg',
                quantity: 2,
                signa: '3 x 1',
                instruction: 'Sesudah makan',
              },
            ],
            lab: [],
            radiology: [],
          },
        }),
      )
      .mockResolvedValueOnce(baseExaminationRecord())

    examinationService.savePrescription
      .mockResolvedValueOnce({ data: { id: 888 } })
      .mockResolvedValueOnce({ data: { id: 889 } })

    // A) Baris resep hasil muat ulang dari server bersifat baca saja
    const loadedWrapper = mount(ExaminationPatientView)
    await flushPromises()
    await selectSubMenu(loadedWrapper, 'ORDER', 'RESEP')

    expect(loadedWrapper.text()).toContain('Tersimpan di Server')
    expect(loadedWrapper.text()).toContain('Baca Saja')
    expect(loadedWrapper.text()).toContain('bersifat baca saja')

    const qtyInput = loadedWrapper.find('input[aria-label="Jumlah Obat"]')
    expect(qtyInput.element.value).toBe('2')
    expect(qtyInput.attributes('disabled')).toBeDefined()
    expect(qtyInput.attributes('readonly')).toBeDefined()
    expect(loadedWrapper.find('select[aria-label="Signa"]').attributes('disabled')).toBeDefined()
    expect(loadedWrapper.find('select[aria-label="Aturan Pakai"]').attributes('disabled')).toBeDefined()
    expect(loadedWrapper.find('input[aria-label="Catatan Obat"]').attributes('disabled')).toBeDefined()
    expect(loadedWrapper.find('button[aria-label="Item resep terkunci (baca saja)"]').attributes('disabled')).toBeDefined()

    const saveBtnWhenReadOnly = loadedWrapper.findAll('button').find((b) => b.text().includes('Simpan Resep'))
    expect(saveBtnWhenReadOnly.attributes('disabled')).toBeDefined()
    await saveBtnWhenReadOnly.trigger('click')
    await flushPromises()
    expect(examinationService.savePrescription).not.toHaveBeenCalled()

    // B) Sesi aktif: baris baru bisa diubah sebelum simpan, terkunci baca saja setelah simpan, dan baris tambahan tetap bisa disimpan
    const activeWrapper = mount(ExaminationPatientView)
    await flushPromises()
    await selectSubMenu(activeWrapper, 'ORDER', 'RESEP')

    await activeWrapper.find('input#cari-obat-resep').trigger('focus')
    await activeWrapper.findAll('button').find((b) => b.text().includes('Paracetamol 500mg')).trigger('click')

    const draftQtyInput = activeWrapper.find('input[aria-label="Jumlah Obat"]')
    expect(draftQtyInput.attributes('disabled')).toBeUndefined()
    await draftQtyInput.setValue('2')
    await flushPromises()

    const activeSaveBtn = activeWrapper.findAll('button').find((b) => b.text().includes('Simpan Resep'))
    expect(activeSaveBtn.attributes('disabled')).toBeUndefined()
    await activeSaveBtn.trigger('click')
    await flushPromises()

    expect(examinationService.savePrescription).toHaveBeenCalledTimes(1)
    expect(examinationService.savePrescription).toHaveBeenLastCalledWith(
      55,
      expect.objectContaining({
        items: [expect.objectContaining({ medicine_name: 'Paracetamol 500mg', quantity: 2 })],
      }),
    )

    // Segera setelah tersimpan, baris pertama terkunci baca saja dan tombol Simpan Resep ikut terkunci
    expect(activeWrapper.find('input[aria-label="Jumlah Obat"]').attributes('disabled')).toBeDefined()
    expect(activeWrapper.find('input[aria-label="Jumlah Obat"]').element.value).toBe('2')
    expect(activeSaveBtn.attributes('disabled')).toBeDefined()

    // Tambah obat kedua -> baris pertama tetap baca saja, baris kedua bisa diisi & disimpan
    await activeWrapper.find('input#cari-obat-resep').trigger('focus')
    await activeWrapper.findAll('button').find((b) => b.text().includes('Paracetamol 500mg')).trigger('click')

    const qtyInputs = activeWrapper.findAll('input[aria-label="Jumlah Obat"]')
    expect(qtyInputs).toHaveLength(2)
    expect(qtyInputs[0].attributes('disabled')).toBeDefined()
    expect(qtyInputs[1].attributes('disabled')).toBeUndefined()

    await qtyInputs[1].setValue('5')
    await flushPromises()
    expect(activeSaveBtn.attributes('disabled')).toBeUndefined()
    await activeSaveBtn.trigger('click')
    await flushPromises()

    expect(examinationService.savePrescription).toHaveBeenCalledTimes(2)
    expect(examinationService.savePrescription).toHaveBeenLastCalledWith(
      55,
      expect.objectContaining({
        items: [expect.objectContaining({ quantity: 5 })],
      }),
    )
  })

  it('13. Lab & Radiologi: submitted orders lock read-only after save and prevent duplicate POST via Hapus -> pilih ulang -> Simpan', async () => {
    laboratoryGroupsService.list.mockResolvedValueOnce({
      data: [
        {
          id: 40,
          name: 'Hematologi',
          price: 90000,
          items: [
            { id: 41, code: 'LAB-HB', name: 'Hemoglobin', price: 35000 },
            { id: 42, code: 'LAB-LED', name: 'Laju Endap Darah', price: 25000 },
          ],
        },
      ],
    })
    radiologyItemsService.getItems.mockResolvedValueOnce({
      data: [
        { id: 50, code: 'RAD-THX', name: 'Thorax PA', price: 150000, group: { name: 'Rontgen' } },
        { id: 51, code: 'RAD-USG', name: 'USG Abdomen', price: 220000, group: { name: 'USG' } },
      ],
    })
    examinationService.saveLabOrder
      .mockResolvedValueOnce({ data: { id: 888 } })
      .mockResolvedValueOnce({ data: { id: 889 } })
    examinationService.saveRadiologyOrder
      .mockResolvedValueOnce({ data: { id: 999 } })
      .mockResolvedValueOnce({ data: { id: 1000 } })

    const wrapper = mount(ExaminationPatientView)
    await flushPromises()

    // 1. Lab: simpan item pertama -> terkunci baca saja; tambah item kedua -> POST hanya item baru
    await selectSubMenu(wrapper, 'ORDER', 'LABORATORIUM')
    await wrapper.find('input[type="checkbox"][value="LAB-HB"]').setValue(true)
    await wrapper.find('#lab-dpjp-select').trigger('click')
    await wrapper.findAll('[role="option"]').find((o) => o.text().includes('Sp.PK')).trigger('click')
    await wrapper.find('#lab-staff-select').trigger('click')
    await wrapper.findAll('[role="option"]').find((o) => o.text().includes('Analis Dewi')).trigger('click')

    const saveLabBtn = wrapper.findAll('button').find((b) => b.text().includes('Simpan Order Laboratorium'))
    await saveLabBtn.trigger('click')
    await flushPromises()

    expect(examinationService.saveLabOrder).toHaveBeenCalledTimes(1)
    expect(wrapper.text()).toContain('Tersimpan di Server')
    expect(wrapper.text()).toContain('Baca Saja')
    expect(wrapper.find('input[type="checkbox"][value="LAB-HB"]').attributes('disabled')).toBeDefined()
    expect(wrapper.find('button[aria-label="Hapus item lab (baca saja)"]').attributes('disabled')).toBeDefined()
    expect(saveLabBtn.attributes('disabled')).toBeDefined()

    // Centang item lab kedua -> hanya item kedua yang dikirim
    await wrapper.find('input[type="checkbox"][value="LAB-LED"]').setValue(true)
    expect(saveLabBtn.attributes('disabled')).toBeUndefined()
    expect(wrapper.find('button[aria-label="Hapus item lab"]').attributes('disabled')).toBeUndefined()
    await saveLabBtn.trigger('click')
    await flushPromises()

    expect(examinationService.saveLabOrder).toHaveBeenCalledTimes(2)
    expect(examinationService.saveLabOrder).toHaveBeenLastCalledWith(
      55,
      expect.objectContaining({
        items: [expect.objectContaining({ name: 'Laju Endap Darah', item_id: 42 })],
      }),
    )

    // 2. Radiologi: simpan item pertama -> terkunci baca saja; tambah item kedua -> POST hanya item baru
    await selectSubMenu(wrapper, 'ORDER', 'RADIOLOGI')
    await wrapper.find('input[type="checkbox"][value="RAD-THX"]').setValue(true)
    const saveRadUmumBtn = wrapper.findAll('button').find((b) => b.text().includes('Simpan Order Umum/Residen'))
    const saveRadKoasBtn = wrapper.findAll('button').find((b) => b.text().includes('Simpan Order Koas'))
    await saveRadUmumBtn.trigger('click')
    await flushPromises()

    expect(examinationService.saveRadiologyOrder).toHaveBeenCalledTimes(1)
    expect(wrapper.text()).toContain('Tersimpan di Server')
    expect(wrapper.find('input[type="checkbox"][value="RAD-THX"]').attributes('disabled')).toBeDefined()
    expect(wrapper.find('button[aria-label="Hapus item radiologi (baca saja)"]').attributes('disabled')).toBeDefined()
    expect(saveRadUmumBtn.attributes('disabled')).toBeDefined()
    expect(saveRadKoasBtn.attributes('disabled')).toBeUndefined()

    // Centang item radiologi kedua -> hanya item kedua yang dikirim
    await wrapper.find('input[type="checkbox"][value="RAD-USG"]').setValue(true)
    expect(saveRadUmumBtn.attributes('disabled')).toBeUndefined()
    await saveRadUmumBtn.trigger('click')
    await flushPromises()

    expect(examinationService.saveRadiologyOrder).toHaveBeenCalledTimes(2)
    expect(examinationService.saveRadiologyOrder).toHaveBeenLastCalledWith(
      55,
      expect.objectContaining({
        items: [expect.objectContaining({ name: 'USG Abdomen', item_id: 51 })],
      }),
    )
  })

  it('14. Dropped response & retry: reconciles committed orders from server before re-posting and reuses idempotency_key on both Lab and Radiologi', async () => {
    const serverDb = {
      labKeys: new Set(),
      radKeys: new Set(),
      labs: [],
      rads: [],
    }

    // Load awal -> []
    // Simulasi saat saveLabOrder #1: server MENYIMPAN order #1 lalu koneksi terputus, dan cek status awal juga gagal 503 sebelum pulih
    examinationService.get
      .mockResolvedValueOnce(baseExaminationRecord())
      .mockRejectedValueOnce({ response: { status: 503, data: { message: 'Gateway down' } } })
      .mockImplementation(async () =>
        baseExaminationRecord({
          orders: {
            pharmacy: [],
            lab: [...serverDb.labs],
            radiology: [...serverDb.rads],
          },
        }),
      )

    examinationService.saveLabOrder.mockImplementationOnce(async (_id, payload) => {
      if (!serverDb.labKeys.has(payload.idempotency_key)) {
        serverDb.labKeys.add(payload.idempotency_key)
        serverDb.labs.push({ id: 501, order_id: 888, name: payload.items[0].name })
      }
      throw new Error('Network Error')
    })

    // Untuk Radiologi: percobaan #1 gagal timeout 504 sebelum commit, lalu percobaan #2 harus mengirim idempotency_key yang sama
    examinationService.saveRadiologyOrder
      .mockRejectedValueOnce({ response: { status: 504, data: { message: 'Gateway Timeout' } } })
      .mockImplementationOnce(async (_id, payload) => {
        if (!serverDb.radKeys.has(payload.idempotency_key)) {
          serverDb.radKeys.add(payload.idempotency_key)
          serverDb.rads.push({ id: 601, order_id: 999, name: payload.items[0].name })
        }
        return { data: { id: 999 } }
      })

    const wrapper = mount(ExaminationPatientView)
    await flushPromises()

    // 1) Laboratorium: klik simpan pertama terputus setelah server menyimpan -> pengguna klik simpan ulang -> wajib cek status server dan tidak mengirim POST ke-2
    await selectSubMenu(wrapper, 'ORDER', 'LABORATORIUM')
    await wrapper.find('input[type="checkbox"][value="LAB-HB"]').setValue(true)
    await wrapper.find('#lab-dpjp-select').trigger('click')
    await wrapper.findAll('[role="option"]').find((o) => o.text().includes('Sp.PK')).trigger('click')
    await wrapper.find('#lab-staff-select').trigger('click')
    await wrapper.findAll('[role="option"]').find((o) => o.text().includes('Analis Dewi')).trigger('click')

    const saveLabBtn = wrapper.findAll('button').find((b) => b.text().includes('Simpan Order Laboratorium'))
    await saveLabBtn.trigger('click')
    await flushPromises()

    expect(serverDb.labs).toHaveLength(1)
    expect(toast.toasts.value.at(-1).tone).toBe('danger')

    // Coba simpan ulang saat koneksi sudah pulih -> server dicek terlebih dahulu, tidak ada POST duplikat, item langsung baca saja
    toast.clear()
    await saveLabBtn.trigger('click')
    await flushPromises()

    expect(examinationService.saveLabOrder).toHaveBeenCalledTimes(1)
    expect(serverDb.labs).toHaveLength(1)
    expect(wrapper.find('input[type="checkbox"][value="LAB-HB"]').attributes('disabled')).toBeDefined()
    expect(saveLabBtn.attributes('disabled')).toBeDefined()

    // 2) Radiologi: percobaan #1 timeout (belum tersimpan di server), percobaan #2 memakai kembali idempotency_key persis sama
    toast.clear()
    await selectSubMenu(wrapper, 'ORDER', 'RADIOLOGI')
    await wrapper.find('input[type="checkbox"][value="RAD-THX"]').setValue(true)
    const saveRadBtn = wrapper.findAll('button').find((b) => b.text().includes('Simpan Order Umum/Residen'))

    await saveRadBtn.trigger('click')
    await flushPromises()
    expect(toast.toasts.value.at(-1).tone).toBe('danger')

    await saveRadBtn.trigger('click')
    await flushPromises()

    expect(examinationService.saveRadiologyOrder).toHaveBeenCalledTimes(2)
    expect(examinationService.saveRadiologyOrder.mock.calls[1][1].idempotency_key).toBe(
      examinationService.saveRadiologyOrder.mock.calls[0][1].idempotency_key,
    )
    expect(serverDb.rads).toHaveLength(1)
    expect(wrapper.find('input[type="checkbox"][value="RAD-THX"]').attributes('disabled')).toBeDefined()
    expect(saveRadBtn.attributes('disabled')).toBeDefined()
  })
})
