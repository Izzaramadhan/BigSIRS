import { beforeEach, describe, expect, it, vi } from 'vitest'
import { useExaminationCatalogs } from '../useExaminationCatalogs'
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

describe('useExaminationCatalogs', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    lookupService.getDoctors.mockResolvedValue({ data: [{ name: 'dr. Ahmad' }] })
    lookupService.getEmployees.mockResolvedValue({
      data: [{ person: { nama: 'Bd. Rina, A.Md.Keb' }, position: { name: 'Bidan' } }],
    })
    icd10Service.getIcd10Codes.mockResolvedValue({ data: [{ id: 1, code: 'A09', name: 'Diare' }] })
    icd9CmService.lookup.mockResolvedValue({ data: [{ id: 2, code: '99.21', name: 'Injeksi' }] })
    procedureService.getProcedures.mockResolvedValue({ data: [{ id: 3, name: 'Jahit Luka', tariff: 50000 }] })
    procedurePackagesService.getPackages.mockResolvedValue({ data: { data: [] } })
    medicinesService.list.mockResolvedValue({ data: [{ id: 4, name: 'Amoxicillin', selling_price_per_unit: 3000 }] })
    medicinePackagesService.list.mockResolvedValue({ data: [] })
    lookupService.getWarehouses.mockResolvedValue([{ name: 'Gudang Farmasi' }])
    medicationSignasService.list.mockResolvedValue({ data: [{ name: '3 x 1' }] })
    lookupService.getMedicineRoutes.mockResolvedValue([{ name: 'Sesudah makan' }])
    laboratoryGroupsService.list.mockResolvedValue({
      data: [{ id: 1, name: 'Hematologi', items: [{ id: 10, name: 'Hemoglobin', price: 35000 }] }],
    })
    laboratoryItemsService.list.mockResolvedValue({ data: [] })
    radiologyItemsService.getItems.mockResolvedValue({
      data: [{ id: 20, name: 'Thorax PA', price: 150000, group: { name: 'Rontgen' } }],
    })
    lookupService.getSpecializations.mockResolvedValue([{ name: 'Bedah Umum' }])
    roomsService.list.mockResolvedValue({ data: [{ id: 7, name: 'Kamar 1', room_class: { name: 'VIP' } }] })
    bedsService.list.mockResolvedValue({ data: [{ id: 8, room_id: 7, bed_number: 'A1' }] })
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
    icd10Service.getIcd10Codes.mockRejectedValue(new Error('500'))
    medicinesService.list.mockRejectedValue(new Error('500'))

    const { catalogs, catalogErrors, loadCatalogs } = useExaminationCatalogs()
    const res = await loadCatalogs()

    expect(res.ok).toBe(false)
    expect(catalogErrors.value).toEqual(['icd10', 'medicines'])
    expect(catalogs.icd10).toEqual([])
    expect(catalogs.medicines).toEqual([])
  })
})
