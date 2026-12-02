import { beforeEach, describe, expect, it, vi } from 'vitest'
import { useExaminationCatalogs } from '../useExaminationCatalogs'
import lookupService from '@/services/core/lookup.service'

vi.mock('@/services/core/lookup.service', () => ({
  default: {
    getDoctors: vi.fn(),
    getEmployees: vi.fn(),
    getIcd10Codes: vi.fn(),
    getIcd9Cms: vi.fn(),
    getProcedures: vi.fn(),
    getProcedurePackages: vi.fn(),
    getMedicines: vi.fn(),
    getMedicinePackages: vi.fn(),
    getWarehouses: vi.fn(),
    getMedicationSignas: vi.fn(),
    getMedicineRoutes: vi.fn(),
    getLaboratoryGroups: vi.fn(),
    getLaboratoryItems: vi.fn(),
    getRadiologyItems: vi.fn(),
    getSpecializations: vi.fn(),
    getRooms: vi.fn(),
    getBeds: vi.fn(),
  },
}))

describe('useExaminationCatalogs', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    lookupService.getDoctors.mockResolvedValue({ data: [{ name: 'dr. Ahmad' }] })
    lookupService.getEmployees.mockResolvedValue({
      data: [{ person: { nama: 'Bd. Rina, A.Md.Keb' }, position: { name: 'Bidan' } }],
    })
    lookupService.getIcd10Codes.mockResolvedValue({ data: [{ id: 1, code: 'A09', name: 'Diare' }] })
    lookupService.getIcd9Cms.mockResolvedValue({ data: [{ id: 2, code: '99.21', name: 'Injeksi' }] })
    lookupService.getProcedures.mockResolvedValue({ data: [{ id: 3, name: 'Jahit Luka', tariff: 50000 }] })
    lookupService.getProcedurePackages.mockResolvedValue({ data: { data: [] } })
    lookupService.getMedicines.mockResolvedValue({ data: [{ id: 4, name: 'Amoxicillin', selling_price_per_unit: 3000 }] })
    lookupService.getMedicinePackages.mockResolvedValue({ data: [] })
    lookupService.getWarehouses.mockResolvedValue([{ name: 'Gudang Farmasi' }])
    lookupService.getMedicationSignas.mockResolvedValue({ data: [{ name: '3 x 1' }] })
    lookupService.getMedicineRoutes.mockResolvedValue([{ name: 'Sesudah makan' }])
    lookupService.getLaboratoryGroups.mockResolvedValue({
      data: [{ id: 1, name: 'Hematologi', items: [{ id: 10, name: 'Hemoglobin', price: 35000 }] }],
    })
    lookupService.getLaboratoryItems.mockResolvedValue({ data: [] })
    lookupService.getRadiologyItems.mockResolvedValue({
      data: [{ id: 20, name: 'Thorax PA', price: 150000, group: { name: 'Rontgen' } }],
    })
    lookupService.getSpecializations.mockResolvedValue([{ name: 'Bedah Umum' }])
    lookupService.getRooms.mockResolvedValue({ data: [{ id: 7, name: 'Kamar 1', room_class: { name: 'VIP' } }] })
    lookupService.getBeds.mockResolvedValue({ data: [{ id: 8, room_id: 7, bed_number: 'A1' }] })
  })

  it('loads all clinical catalogs cleanly from API endpoints', async () => {
    const { catalogs, catalogErrors, loadCatalogs } = useExaminationCatalogs()
    const res = await loadCatalogs()

    expect(res.ok).toBe(true)
    expect(catalogErrors.value).toEqual([])
    expect(catalogs.doctors).toEqual(['dr. Ahmad'])
    expect(catalogs.midwives).toEqual(['Bd. Rina, A.Md.Keb'])
    expect(catalogs.icd10[0].code).toBe('A09')
    expect(catalogs.medicines[0].price).toBe(3000)
    expect(catalogs.labCatalog[0].items[0].name).toBe('Hemoglobin')
    expect(catalogs.radiologyUmum[0].items[0].name).toBe('Thorax PA')
    expect(catalogs.surgery.roomsByClass.VIP[0].beds).toEqual(['A1'])
  })

  it('records failed catalog keys and keeps failed clinical catalogs empty without falling back to mocks', async () => {
    lookupService.getIcd10Codes.mockRejectedValue(new Error('500'))
    lookupService.getMedicines.mockRejectedValue(new Error('500'))

    const { catalogs, catalogErrors, loadCatalogs } = useExaminationCatalogs()
    const res = await loadCatalogs()

    expect(res.ok).toBe(false)
    expect(catalogErrors.value).toEqual(['icd10', 'medicines'])
    expect(catalogs.icd10).toEqual([])
    expect(catalogs.medicines).toEqual([])
  })
})
