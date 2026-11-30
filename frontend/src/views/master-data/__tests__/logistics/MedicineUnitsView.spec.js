import { nextTick } from 'vue'
import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import MedicineUnitFormModal from '@/components/master-data/logistics/MedicineUnitFormModal.vue'
import { useToast } from '@/composables/core/useToast'
import { medicineUnitsService } from '@/services/master-data/medicineUnits.service'
import MedicineUnitsView from '../../logistics/MedicineUnitsView.vue'

vi.mock('@/services/master-data/medicineUnits.service', async (importOriginal) => {
  const actual = await importOriginal()
  return {
    medicineUnitsService: {
      ...actual.medicineUnitsService,
      list: vi.fn(),
      get: vi.fn(),
      create: vi.fn(),
      update: vi.fn(),
      remove: vi.fn(),
    },
  }
})

const sampleUnits = [
  { id: 1, name: 'Tablet', description: 'Bentuk sediaan tablet' },
  { id: 2, name: 'Kapsul', description: null },
]

const listResponse = (data = sampleUnits, metaOverrides = {}) => ({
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

const tableCells = (wrapper) =>
  wrapper.findAll('tbody tr').map((row) => row.findAll('td').map((cell) => cell.text()))

async function mountView() {
  const wrapper = mount(MedicineUnitsView, {
    global: {
      stubs: {
        Teleport: true,
      },
    },
  })
  await flushPromises()
  return wrapper
}

describe('MedicineUnitsView.vue', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    toast.clear()
    medicineUnitsService.list.mockReset()
    medicineUnitsService.list.mockResolvedValue(listResponse())
  })

  afterEach(() => {
    vi.useRealTimers()
  })

  it('menampilkan header, breadcrumbs, 4 kolom tabel, dan fallback tanda —', async () => {
    const wrapper = await mountView()

    expect(wrapper.get('h1').text()).toBe('Satuan Obat')
    expect(wrapper.get('nav[aria-label="Breadcrumb"]').text()).toContain('Satuan Obat')
    expect(wrapper.findAll('thead th').map((th) => th.text().trim())).toEqual([
      'No',
      'Nama',
      'Deskripsi',
      'Aksi',
    ])

    const rows = tableCells(wrapper)
    expect(rows).toEqual([
      ['1', 'Tablet', 'Bentuk sediaan tablet', ''],
      ['2', 'Kapsul', '—', ''],
    ])
  })

  it('menangani pencarian, reset filter, sorting keyboard, paginasi, dan tombol muat ulang', async () => {
    vi.useFakeTimers()
    const pagedMeta = { current_page: 1, last_page: 2, per_page: 10, total: 12, from: 1, to: 10 }
    medicineUnitsService.list
      .mockResolvedValueOnce(listResponse([sampleUnits[0]], pagedMeta))
      .mockResolvedValueOnce(listResponse([]))
      .mockResolvedValueOnce(listResponse([sampleUnits[0]], pagedMeta))
      .mockResolvedValueOnce(listResponse([sampleUnits[1]], pagedMeta))
      .mockResolvedValueOnce(
        listResponse([{ id: 11, name: 'Vial', description: null }], {
          current_page: 2,
          last_page: 2,
          per_page: 10,
          total: 12,
          from: 11,
          to: 12,
        }),
      )

    const wrapper = await mountView()

    await wrapper.get('input[aria-label="Cari satuan obat"]').setValue('Zzz')
    await nextTick()
    vi.advanceTimersByTime(400)
    await nextTick()
    await flushPromises()
    expect(wrapper.text()).toContain('Satuan obat tidak ditemukan')

    await findButtonByText(wrapper, 'Reset Filter').trigger('click')
    await flushPromises()
    expect(medicineUnitsService.list).toHaveBeenLastCalledWith(
      expect.objectContaining({ page: 1, sort: 'name', direction: 'asc' }),
    )

    const nameSortBtn = wrapper.findAll('thead button').find((btn) => btn.text().trim() === 'Nama')
    await nameSortBtn.trigger('keydown.space')
    await flushPromises()
    expect(medicineUnitsService.list).toHaveBeenLastCalledWith(
      expect.objectContaining({ sort: 'name', direction: 'desc', page: 1 }),
    )

    await wrapper.get('button[aria-label="Halaman berikutnya"]').trigger('click')
    await flushPromises()
    expect(medicineUnitsService.list).toHaveBeenLastCalledWith(expect.objectContaining({ page: 2 }))
    expect(tableCells(wrapper)[0][0]).toBe('11')
  })

  it('mengabaikan respons pencarian lama saat request lebih baru selesai duluan (race condition)', async () => {
    vi.useFakeTimers()
    const wrapper = await mountView()

    let resolveSlow
    let resolveFast
    medicineUnitsService.list
      .mockImplementationOnce(() => new Promise((resolve) => (resolveSlow = resolve)))
      .mockImplementationOnce(() => new Promise((resolve) => (resolveFast = resolve)))

    const searchInput = wrapper.get('input[aria-label="Cari satuan obat"]')
    await searchInput.setValue('Lama')
    await nextTick()
    vi.advanceTimersByTime(400)
    await nextTick()

    await searchInput.setValue('Baru')
    await nextTick()
    vi.advanceTimersByTime(400)
    await nextTick()

    resolveFast(listResponse([{ id: 9, name: 'Satuan Terbaru', description: null }]))
    await flushPromises()

    resolveSlow(listResponse([{ id: 8, name: 'Satuan Usang', description: null }]))
    await flushPromises()

    expect(tableCells(wrapper)[0][1]).toBe('Satuan Terbaru')
  })

  it('validasi 422 menampilkan error pada field form sementara tabel tetap tampil', async () => {
    medicineUnitsService.create.mockRejectedValue({
      response: {
        status: 422,
        data: {
          message: 'Nama satuan obat sudah terdaftar.',
          errors: {
            name: ['Nama satuan obat sudah terdaftar.'],
          },
        },
      },
    })
    const wrapper = await mountView()

    await findButtonByText(wrapper, 'Tambah Satuan Obat').trigger('click')
    await flushPromises()

    const dialog = wrapper.get('[role="dialog"]')
    await findControlByLabel(dialog, 'Nama').setValue('Tablet')
    await dialog.get('form').trigger('submit')
    await flushPromises()

    expect(wrapper.findComponent(MedicineUnitFormModal).props('open')).toBe(true)
    const activeDialog = wrapper.get('[role="dialog"]')
    expect(activeDialog.text()).toContain('Nama satuan obat sudah terdaftar.')
    expect(wrapper.findAll('tbody tr')).toHaveLength(2)
    expect(toastMessages()).toContain('Nama satuan obat sudah terdaftar.')
  })

  it('mencegah klik ganda saat simpan maupun hapus, lalu memuat ulang daftar', async () => {
    let finishCreate
    let finishDelete
    medicineUnitsService.create.mockReturnValue(new Promise((resolve) => (finishCreate = resolve)))
    medicineUnitsService.remove.mockReturnValue(new Promise((resolve) => (finishDelete = resolve)))

    const wrapper = await mountView()

    await findButtonByText(wrapper, 'Tambah Satuan Obat').trigger('click')
    await flushPromises()
    const formDialog = wrapper.get('[role="dialog"]')
    await findControlByLabel(formDialog, 'Nama').setValue('Sirup')
    await formDialog.get('form').trigger('submit')
    await formDialog.get('form').trigger('submit')
    await flushPromises()

    expect(medicineUnitsService.create).toHaveBeenCalledTimes(1)
    finishCreate({ data: { id: 3, name: 'Sirup' } })
    await flushPromises()
    expect(medicineUnitsService.list).toHaveBeenCalledTimes(2)
    expect(toastMessages()).toContain('Satuan obat berhasil ditambahkan.')

    await wrapper.get('button[aria-label="Hapus Tablet"]').trigger('click')
    await flushPromises()
    await findButtonByText(wrapper.get('[role="dialog"]'), 'Hapus').trigger('click')
    await findButtonByText(wrapper.get('[role="dialog"]'), 'Hapus').trigger('click')
    await flushPromises()

    expect(medicineUnitsService.remove).toHaveBeenCalledTimes(1)
    finishDelete({})
    await flushPromises()
    expect(medicineUnitsService.list).toHaveBeenCalledTimes(3)
    expect(toastMessages()).toContain('Satuan obat berhasil dihapus.')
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

      medicineUnitsService.create.mockResolvedValue({ data: { id: 3 } })
      medicineUnitsService.update.mockResolvedValue({ data: { id: 1 } })
      medicineUnitsService.remove.mockResolvedValue({})

      const wrapper = await mountView()
      expect(wrapper.classes()).toContain('min-w-0')

      await findButtonByText(wrapper, 'Tambah Satuan Obat').trigger('click')
      await flushPromises()
      const createDialog = wrapper.get('[role="dialog"]')
      await findControlByLabel(createDialog, 'Nama').setValue('Sirup')
      await createDialog.get('form').trigger('submit')
      await flushPromises()
      expect(medicineUnitsService.create).toHaveBeenCalledWith({
        name: 'Sirup',
        description: null,
      })

      await wrapper.get('button[aria-label="Edit Tablet"]').trigger('click')
      await flushPromises()
      const editDialog = wrapper.get('[role="dialog"]')
      expect(editDialog.get('h2').text()).toBe('Edit Satuan Obat')
      await findControlByLabel(editDialog, 'Nama').setValue('Tablet Kunyah')
      await editDialog.get('form').trigger('submit')
      await flushPromises()
      expect(medicineUnitsService.update).toHaveBeenCalledWith(1, {
        name: 'Tablet Kunyah',
        description: 'Bentuk sediaan tablet',
      })

      await wrapper.get('button[aria-label="Hapus Tablet"]').trigger('click')
      await flushPromises()
      await findButtonByText(wrapper.get('[role="dialog"]'), 'Hapus').trigger('click')
      await flushPromises()
      expect(medicineUnitsService.remove).toHaveBeenCalledWith(1)
    },
  )

  it('memundurkan halaman bila menghapus item terakhir pada halaman ke-2 dan menangani error hapus 409', async () => {
    medicineUnitsService.list
      .mockResolvedValueOnce(
        listResponse([sampleUnits[0]], {
          current_page: 2,
          last_page: 2,
          per_page: 10,
          total: 11,
          from: 11,
          to: 11,
        }),
      )
      .mockResolvedValueOnce(listResponse([sampleUnits[1]]))
    medicineUnitsService.remove
      .mockResolvedValueOnce({})
      .mockRejectedValueOnce({
        response: {
          status: 409,
          data: {
            message: 'Satuan obat tidak dapat dihapus karena masih digunakan pada data obat atau riwayat resep.',
          },
        },
      })

    const wrapper = await mountView()
    await wrapper.get('button[aria-label="Hapus Tablet"]').trigger('click')
    await flushPromises()
    await findButtonByText(wrapper.get('[role="dialog"]'), 'Hapus').trigger('click')
    await flushPromises()
    expect(medicineUnitsService.list).toHaveBeenLastCalledWith(expect.objectContaining({ page: 1 }))

    await wrapper.get('button[aria-label="Hapus Kapsul"]').trigger('click')
    await flushPromises()
    await findButtonByText(wrapper.get('[role="dialog"]'), 'Hapus').trigger('click')
    await flushPromises()
    expect(toastMessages()).toContain(
      'Satuan obat tidak dapat dihapus karena masih digunakan pada data obat atau riwayat resep.',
    )
  })
})
