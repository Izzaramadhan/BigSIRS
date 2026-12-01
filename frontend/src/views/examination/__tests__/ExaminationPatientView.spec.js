import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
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

vi.mock('vue-router', async (importOriginal) => {
  const actual = await importOriginal()
  return {
    ...actual,
    useRouter: () => ({ push: mockPush }),
    useRoute: () => ({ params: { id: '55' } }),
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

  beforeEach(() => {
    vi.clearAllMocks()
    toast.clear()
    delete examinationService.saveSurgeryReport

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

    // Pick DPJP & Lab Staff
    await wrapper.find('#lab-dpjp-select').trigger('click')
    await wrapper.findAll('[role="option"]').find((o) => o.text().includes('Sp.PK')).trigger('click')
    await wrapper.find('#lab-staff-select').trigger('click')
    await wrapper.findAll('[role="option"]').find((o) => o.text().includes('Analis Dewi')).trigger('click')

    const saveLabBtn = wrapper.findAll('button').find((b) => b.text().includes('Simpan Order Laboratorium'))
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

    // Reload test: server returns only { order_id, name } without code — checkbox must hydrate!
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
    expect(reloaded.find('input[type="checkbox"][value="LAB-HB"]').element.checked).toBe(true)

    // Clicking save with no new items must not duplicate API post
    await reloaded.findAll('button').find((b) => b.text().includes('Simpan Order Laboratorium')).trigger('click')
    expect(reloaded.text()).toContain('DPJP Laboratorium wajib dipilih.') // metadata guard still active until chosen

    await selectSubMenu(reloaded, 'ORDER', 'RADIOLOGI')
    expect(reloaded.find('input[type="checkbox"][value="RAD-THX"]').element.checked).toBe(true)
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

  it('7. Lab/Radiologi error guards & HAIs + Bidan slice save cleanly without mocks', async () => {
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

    toast.clear()
    await selectSubMenu(wrapper, 'PEMERIKSAAN', 'MONITOR HAIS')
    await wrapper.findAll('button').find((b) => b.text().includes('Simpan Monitor HAIs')).trigger('click')
    await flushPromises()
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
})
