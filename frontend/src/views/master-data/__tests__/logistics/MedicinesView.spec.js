import { nextTick } from 'vue'
import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import MedicineFormModal from '@/components/master-data/logistics/MedicineFormModal.vue'
import BaseConfirmDialog from '@/components/ui/BaseConfirmDialog.vue'
import { useToast } from '@/composables/core/useToast'
import lookupService from '@/services/core/lookup.service'
import { medicinesService } from '@/services/master-data/medicines.service'
import MedicinesView from '../../logistics/MedicinesView.vue'

vi.mock('@/services/master-data/medicines.service', async (importOriginal) => {
  const actual = await importOriginal()
  return {
    medicinesService: {
      ...actual.medicinesService,
      list: vi.fn(),
      get: vi.fn(),
      create: vi.fn(),
      update: vi.fn(),
      remove: vi.fn(),
      getMedicines: vi.fn(),
    },
  }
})

vi.mock('@/services/core/lookup.service', () => ({
  default: {
    getMedicineUnits: vi.fn(),
    getMedicineCategories: vi.fn(),
    getMedicineClassifications: vi.fn(),
    getMedicineRoutes: vi.fn(),
    getGenericMedicines: vi.fn(),
  },
}))

const sampleMedicines = [
  {
    id: 1,
    code: 'OBT001',
    name: 'Paracetamol 500mg',
    kfa_code: '930001',
    function: 'Pereda Demam',
    medicine_unit_id: 1,
    medicine_category_id: 1,
    medicine_classification_id: 1,
    medicine_route_id: 1,
    generic_medicine_id: 1,
    description: 'Obat penurun panas',
    unit: { id: 1, name: 'Tablet' },
    category: { id: 1, name: 'Analgesik' },
    classification: { id: 1, name: 'Obat Bebas' },
    route: { id: 1, name: 'Oral' },
    generic: { id: 1, name: 'Paracetamol' },
  },
  {
    id: 2,
    code: null,
    name: 'Amoxicillin 500mg',
    kfa_code: null,
    function: null,
    medicine_unit_id: null,
    medicine_category_id: null,
    medicine_classification_id: null,
    medicine_route_id: null,
    generic_medicine_id: null,
    description: null,
    unit: null,
    category: null,
    classification: null,
    route: null,
    generic: null,
  },
]

const listResponse = (data = sampleMedicines, metaOverrides = {}) => ({
  data,
  meta: {
    current_page: 1,
    last_page: 1,
    per_page: 10,
    total: data.length,
    from: data.length > 0 ? 1 : 0,
    to: data.length,
    ...metaOverrides,
  },
})

const toast = useToast()
const toastMessages = () => toast.toasts.value.map((item) => item.message)

const findButtonByText = (wrapper, label) =>
  wrapper.findAll('button').find((button) => button.text().trim() === label)

const findControlByLabel = (wrapper, labelText) => {
  const label = wrapper
    .findAll('label')
    .find((node) => node.text().replace('*', '').trim() === labelText)
  return wrapper.get(`[id="${label.attributes('for')}"]`)
}

const findComboboxByLabel = (wrapper, labelText) => {
  const label = wrapper
    .findAll('label')
    .find((node) => node.text().replace('*', '').trim() === labelText)
  return wrapper.get(`[role="combobox"][aria-labelledby="${label.attributes('id')}"]`)
}

const tableCells = (wrapper) =>
  wrapper.findAll('tbody tr').map((row) => row.findAll('td').map((cell) => cell.text()))

async function mountView() {
  const wrapper = mount(MedicinesView, {
    global: {
      stubs: {
        Teleport: true,
      },
    },
  })
  await flushPromises()
  return wrapper
}

describe('MedicinesView.vue', () => {
  const originalInnerWidth = window.innerWidth

  beforeEach(() => {
    vi.resetAllMocks()
    vi.useRealTimers()
    toast.clear()
    Object.defineProperty(window, 'innerWidth', {
      configurable: true,
      writable: true,
      value: 1280,
    })

    medicinesService.list.mockResolvedValue(listResponse())
    medicinesService.getMedicines.mockImplementation((params) => medicinesService.list(params))
    lookupService.getMedicineUnits.mockResolvedValue([{ id: 1, name: 'Tablet' }])
    lookupService.getMedicineCategories.mockResolvedValue([{ id: 1, name: 'Analgesik' }])
    lookupService.getMedicineClassifications.mockResolvedValue([{ id: 1, name: 'Obat Bebas' }])
    lookupService.getMedicineRoutes.mockResolvedValue([{ id: 1, name: 'Oral' }])
    lookupService.getGenericMedicines.mockResolvedValue([{ id: 1, name: 'Paracetamol' }])
  })

  afterEach(() => {
    vi.useRealTimers()
    Object.defineProperty(window, 'innerWidth', {
      configurable: true,
      writable: true,
      value: originalInnerWidth,
    })
    document.body.innerHTML = ''
  })

  it('menampilkan header, breadcrumbs, 11 kolom tabel, dan fallback tanda —', async () => {
    const wrapper = await mountView()

    expect(wrapper.get('h1').text()).toBe('Obat')
    expect(wrapper.text()).toContain('Kelola master data obat.')

    const breadcrumbItems = wrapper.get('nav[aria-label="Breadcrumb"]').findAll('li')
    expect(breadcrumbItems.map((li) => li.text().replace('/', '').trim())).toEqual([
      'Dashboard',
      'Master Data',
      'Logistik',
      'Obat',
    ])

    expect(wrapper.findAll('thead th').map((th) => th.text().trim())).toEqual([
      'No',
      'Kode',
      'Nama',
      'Satuan',
      'Kategori',
      'Golongan',
      'Rute',
      'Generik',
      'Kode KFA',
      'Deskripsi',
      'Aksi',
    ])

    const [first, second] = tableCells(wrapper)
    expect(first.slice(0, 10)).toEqual([
      '1',
      'OBT001',
      'Paracetamol 500mg',
      'Tablet',
      'Analgesik',
      'Obat Bebas',
      'Oral',
      'Paracetamol',
      '930001',
      'Obat penurun panas',
    ])
    expect(second.slice(0, 10)).toEqual([
      '2',
      '—',
      'Amoxicillin 500mg',
      '—',
      '—',
      '—',
      '—',
      '—',
      '—',
      '—',
    ])
  })

  it('menangani pencarian, filter kategori & klasifikasi, reset filter, serta muat ulang', async () => {
    vi.useFakeTimers()
    const wrapper = await mountView()

    await wrapper.get('select[aria-label="Filter kategori"]').setValue('1')
    await flushPromises()
    expect(medicinesService.list).toHaveBeenLastCalledWith(
      expect.objectContaining({ category_id: '1', page: 1 }),
    )

    await wrapper.get('select[aria-label="Filter klasifikasi"]').setValue('1')
    await flushPromises()
    expect(medicinesService.list).toHaveBeenLastCalledWith(
      expect.objectContaining({ category_id: '1', classification_id: '1', page: 1 }),
    )

    medicinesService.list.mockResolvedValueOnce(listResponse([]))
    const searchInput = wrapper.get('input[aria-label="Cari obat"]')
    await searchInput.setValue('TidakAda')
    await nextTick()
    vi.advanceTimersByTime(400)
    await flushPromises()

    expect(medicinesService.list).toHaveBeenLastCalledWith(
      expect.objectContaining({ search: 'TidakAda', category_id: '1', classification_id: '1' }),
    )
    expect(wrapper.text()).toContain('Obat tidak ditemukan')

    await findButtonByText(wrapper, 'Reset Filter').trigger('click')
    await flushPromises()
    expect(wrapper.findAll('tbody tr')).toHaveLength(2)

    await wrapper.get('button[aria-label="Muat ulang data"]').trigger('click')
    await flushPromises()
    expect(medicinesService.list).toHaveBeenCalledTimes(6)
  })

  it('mendukung pengurutan kolom Kode dan Nama lewat klik maupun keyboard dan paginasi', async () => {
    const pagedMeta = {
      current_page: 1,
      last_page: 2,
      per_page: 10,
      total: 12,
      from: 1,
      to: 10,
    }
    medicinesService.list
      .mockResolvedValueOnce(listResponse([sampleMedicines[0]], pagedMeta))
      .mockResolvedValueOnce(listResponse([sampleMedicines[1]], pagedMeta))
      .mockResolvedValueOnce(listResponse([sampleMedicines[0]], pagedMeta))
      .mockResolvedValueOnce(
        listResponse(
          [{ ...sampleMedicines[1], id: 11, name: 'Cefadroxil' }],
          { current_page: 2, last_page: 2, per_page: 10, total: 12, from: 11, to: 12 },
        ),
      )

    const wrapper = await mountView()
    const codeSortBtn = wrapper
      .findAll('thead button')
      .find((btn) => btn.text().trim() === 'Kode')
    const nameSortBtn = wrapper
      .findAll('thead button')
      .find((btn) => btn.text().trim() === 'Nama')

    await codeSortBtn.trigger('keydown.enter')
    await flushPromises()
    expect(medicinesService.list).toHaveBeenLastCalledWith(
      expect.objectContaining({ sort: 'code', direction: 'asc', page: 1 }),
    )

    await nameSortBtn.trigger('keydown.space')
    await flushPromises()
    expect(medicinesService.list).toHaveBeenLastCalledWith(
      expect.objectContaining({ sort: 'name', direction: 'asc', page: 1 }),
    )

    await wrapper.get('button[aria-label="Halaman berikutnya"]').trigger('click')
    await flushPromises()
    expect(medicinesService.list).toHaveBeenLastCalledWith(expect.objectContaining({ page: 2 }))
    expect(tableCells(wrapper)[0][0]).toBe('11')
  })

  it('mengabaikan respons pencarian lama saat request lebih baru selesai duluan (race condition)', async () => {
    vi.useFakeTimers()
    const wrapper = await mountView()

    let resolveSlow
    let resolveFast
    medicinesService.list
      .mockImplementationOnce(() => new Promise((resolve) => (resolveSlow = resolve)))
      .mockImplementationOnce(() => new Promise((resolve) => (resolveFast = resolve)))

    const searchInput = wrapper.get('input[aria-label="Cari obat"]')
    await searchInput.setValue('Lama')
    await nextTick()
    vi.advanceTimersByTime(400)
    await nextTick()

    await searchInput.setValue('Baru')
    await nextTick()
    vi.advanceTimersByTime(400)
    await nextTick()

    resolveFast(listResponse([{ ...sampleMedicines[0], id: 9, name: 'Obat Terbaru' }]))
    await flushPromises()

    resolveSlow(listResponse([{ ...sampleMedicines[1], id: 8, name: 'Obat Usang' }]))
    await flushPromises()

    const rows = tableCells(wrapper)
    expect(rows).toHaveLength(1)
    expect(rows[0][2]).toBe('Obat Terbaru')
  })

  it('validasi 422 menampilkan error pada field form sementara tabel tetap tampil', async () => {
    medicinesService.create.mockRejectedValue({
      response: {
        status: 422,
        data: {
          message: 'Data tidak valid.',
          errors: {
            code: ['Kode obat sudah terdaftar.'],
            name: ['Nama obat wajib diisi.'],
            generic_medicine_id: ['Generik wajib dipilih.'],
          },
        },
      },
    })
    const wrapper = await mountView()

    await findButtonByText(wrapper, 'Tambah Obat').trigger('click')
    await flushPromises()

    const dialog = wrapper.get('[role="dialog"]')
    await findControlByLabel(dialog, 'Kode').setValue('OBT001')
    await findControlByLabel(dialog, 'Nama').setValue('Paracetamol 500mg')
    await dialog.get('form').trigger('submit')
    await flushPromises()

    const modal = wrapper.findComponent(MedicineFormModal)
    expect(modal.props('open')).toBe(true)
    expect(modal.props('serverErrors')).toEqual({
      code: 'Kode obat sudah terdaftar.',
      name: 'Nama obat wajib diisi.',
      generic_medicine_id: 'Generik wajib dipilih.',
    })
    const activeDialog = wrapper.get('[role="dialog"]')
    expect(activeDialog.text()).toContain('Kode obat sudah terdaftar.')
    expect(activeDialog.text()).toContain('Nama obat wajib diisi.')
    expect(findControlByLabel(activeDialog, 'Kode').attributes('aria-invalid')).toBe('true')

    const genericCombobox = findComboboxByLabel(activeDialog, 'Generik')
    expect(genericCombobox.attributes('aria-label')).toBeUndefined()
    expect(genericCombobox.attributes('aria-invalid')).toBe('true')
    const genericErrorId = genericCombobox.attributes('aria-describedby')
    expect(genericErrorId).toBeTruthy()
    expect(activeDialog.get(`#${genericErrorId}`).text()).toBe('Generik wajib dipilih.')

    expect(wrapper.findAll('tbody tr')).toHaveLength(2)
    expect(toastMessages()).toContain('Data tidak valid.')
  })

  it('mencegah klik ganda saat simpan maupun hapus, lalu memuat ulang daftar', async () => {
    let finishCreate
    let finishDelete
    medicinesService.create.mockReturnValue(new Promise((resolve) => (finishCreate = resolve)))
    medicinesService.remove.mockReturnValue(new Promise((resolve) => (finishDelete = resolve)))

    const wrapper = await mountView()

    await findButtonByText(wrapper, 'Tambah Obat').trigger('click')
    await flushPromises()
    const formDialog = wrapper.get('[role="dialog"]')
    await findControlByLabel(formDialog, 'Nama').setValue('Ibuprofen 400mg')
    await formDialog.get('form').trigger('submit')
    await formDialog.get('form').trigger('submit')
    await flushPromises()

    expect(medicinesService.create).toHaveBeenCalledTimes(1)
    expect(findButtonByText(wrapper.get('[role="dialog"]'), 'Simpan').attributes('disabled')).toBeDefined()

    finishCreate({ data: { id: 3 } })
    await flushPromises()
    expect(medicinesService.list).toHaveBeenCalledTimes(2)
    expect(toastMessages()).toContain('Data obat berhasil ditambahkan.')

    await wrapper.get('button[aria-label="Hapus Paracetamol 500mg"]').trigger('click')
    await flushPromises()

    const confirmDialog = wrapper.findComponent(BaseConfirmDialog)
    expect(confirmDialog.props('open')).toBe(true)
    await findButtonByText(wrapper.get('[role="dialog"]'), 'Hapus').trigger('click')
    await findButtonByText(wrapper.get('[role="dialog"]'), 'Hapus').trigger('click')
    await flushPromises()

    expect(medicinesService.remove).toHaveBeenCalledTimes(1)
    expect(medicinesService.remove).toHaveBeenCalledWith(1)
    finishDelete({})
    await flushPromises()
    expect(medicinesService.list).toHaveBeenCalledTimes(3)
    expect(toastMessages()).toContain('Data obat berhasil dihapus.')
  })

  it.each([1280, 375])(
    'mendukung alur tambah, edit, dan hapus pada lebar layar %i px tanpa overflow layout',
    async (viewportWidth) => {
      Object.defineProperty(window, 'innerWidth', {
        configurable: true,
        writable: true,
        value: viewportWidth,
      })
      window.dispatchEvent(new Event('resize'))

      medicinesService.create.mockResolvedValue({ data: { id: 3 } })
      medicinesService.update.mockResolvedValue({ data: { id: 1 } })
      medicinesService.remove.mockResolvedValue({})

      const wrapper = await mountView()
      expect(wrapper.classes()).toContain('min-w-0')
      expect(wrapper.get('select[aria-label="Filter kategori"]').classes()).toContain('w-full')
      expect(wrapper.get('select[aria-label="Filter klasifikasi"]').classes()).toContain('w-full')

      // Tambah
      await findButtonByText(wrapper, 'Tambah Obat').trigger('click')
      await flushPromises()
      const createDialog = wrapper.get('[role="dialog"]')
      await findControlByLabel(createDialog, 'Nama').setValue('Ibuprofen')
      await createDialog.get('form').trigger('submit')
      await flushPromises()
      expect(medicinesService.create).toHaveBeenCalledWith(
        expect.objectContaining({ name: 'Ibuprofen' }),
      )

      // Edit
      await wrapper.get('button[aria-label="Edit Paracetamol 500mg"]').trigger('click')
      await flushPromises()
      const editDialog = wrapper.get('[role="dialog"]')
      expect(editDialog.get('h2').text()).toBe('Edit Obat')
      await findControlByLabel(editDialog, 'Nama').setValue('Paracetamol Forte')
      await editDialog.get('form').trigger('submit')
      await flushPromises()
      expect(medicinesService.update).toHaveBeenCalledWith(
        1,
        expect.objectContaining({ name: 'Paracetamol Forte' }),
      )

      // Hapus
      await wrapper.get('button[aria-label="Hapus Paracetamol 500mg"]').trigger('click')
      await flushPromises()
      await findButtonByText(wrapper.get('[role="dialog"]'), 'Hapus').trigger('click')
      await flushPromises()
      expect(medicinesService.remove).toHaveBeenCalledWith(1)
    },
  )

  it('memundurkan halaman bila menghapus item terakhir pada halaman ke-2 dan menjaga alias getMedicines', async () => {
    medicinesService.list
      .mockResolvedValueOnce(
        listResponse([sampleMedicines[0]], {
          current_page: 2,
          last_page: 2,
          per_page: 10,
          total: 11,
          from: 11,
          to: 11,
        }),
      )
      .mockResolvedValueOnce(listResponse([sampleMedicines[1]]))
    medicinesService.remove.mockResolvedValueOnce({})

    const wrapper = await mountView()
    await wrapper.get('button[aria-label="Hapus Paracetamol 500mg"]').trigger('click')
    await flushPromises()
    await findButtonByText(wrapper.get('[role="dialog"]'), 'Hapus').trigger('click')
    await flushPromises()

    expect(medicinesService.list).toHaveBeenLastCalledWith(expect.objectContaining({ page: 1 }))

    await medicinesService.getMedicines({ per_page: 100 })
    expect(medicinesService.list).toHaveBeenCalledWith({ per_page: 100 })
  })
})
