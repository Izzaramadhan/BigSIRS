import { nextTick } from 'vue'
import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import MedicationRouteFormModal from '@/components/master-data/logistics/MedicationRouteFormModal.vue'
import { useToast } from '@/composables/core/useToast'
import { medicineRoutesService } from '@/services/master-data/medicineRoutes.service'
import MedicationRoutesView from '../../logistics/MedicationRoutesView.vue'

vi.mock('@/services/master-data/medicineRoutes.service', async (importOriginal) => {
  const actual = await importOriginal()
  return {
    medicineRoutesService: {
      ...actual.medicineRoutesService,
      list: vi.fn(),
      get: vi.fn(),
      create: vi.fn(),
      update: vi.fn(),
      remove: vi.fn(),
    },
  }
})

const sampleRoutes = [
  { id: 1, name: 'ORAL', object_code: 'MDCTx000000002' },
  { id: 2, name: 'TOPICAL', object_code: null },
]

const listResponse = (data = sampleRoutes, metaOverrides = {}) => ({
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
  const wrapper = mount(MedicationRoutesView, {
    global: {
      stubs: {
        Teleport: true,
      },
    },
  })
  await flushPromises()
  return wrapper
}

describe('MedicationRoutesView.vue', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    toast.clear()
    medicineRoutesService.list.mockReset()
    medicineRoutesService.list.mockResolvedValue(listResponse())
  })

  afterEach(() => {
    vi.useRealTimers()
  })

  it('menampilkan header, breadcrumbs, 4 kolom tabel, dan fallback tanda —', async () => {
    const wrapper = await mountView()

    expect(wrapper.get('h1').text()).toBe('Jalur Masuk Obat')
    expect(wrapper.get('nav[aria-label="Breadcrumb"]').text()).toContain('Jalur Masuk Obat')
    expect(wrapper.findAll('thead th').map((th) => th.text().trim())).toEqual([
      'No',
      'Nama Jalur Masuk',
      'Objek',
      'Aksi',
    ])

    expect(tableCells(wrapper)).toEqual([
      ['1', 'ORAL', 'MDCTx000000002', ''],
      ['2', 'TOPICAL', '—', ''],
    ])
  })

  it('menangani pencarian, reset filter, sorting keyboard, dan paginasi', async () => {
    vi.useFakeTimers()
    const pagedMeta = { current_page: 1, last_page: 2, per_page: 10, total: 12, from: 1, to: 10 }
    medicineRoutesService.list
      .mockResolvedValueOnce(listResponse([sampleRoutes[0]], pagedMeta))
      .mockResolvedValueOnce(listResponse([]))
      .mockResolvedValueOnce(listResponse([sampleRoutes[0]], pagedMeta))
      .mockResolvedValueOnce(listResponse([sampleRoutes[1]], pagedMeta))
      .mockResolvedValueOnce(
        listResponse([{ id: 11, name: 'INHALATION', object_code: null }], {
          current_page: 2,
          last_page: 2,
          per_page: 10,
          total: 12,
          from: 11,
          to: 12,
        }),
      )

    const wrapper = await mountView()

    await wrapper.get('input[aria-label="Cari jalur masuk obat"]').setValue('Zzz')
    await nextTick()
    vi.advanceTimersByTime(400)
    await nextTick()
    await flushPromises()
    expect(wrapper.text()).toContain('Jalur masuk obat tidak ditemukan')

    await findButtonByText(wrapper, 'Reset Filter').trigger('click')
    await flushPromises()

    const objSortBtn = wrapper.findAll('thead button').find((btn) => btn.text().trim() === 'Objek')
    await objSortBtn.trigger('keydown.enter')
    await flushPromises()
    expect(medicineRoutesService.list).toHaveBeenLastCalledWith(
      expect.objectContaining({ sort: 'object_code', direction: 'asc', page: 1 }),
    )

    await wrapper.get('button[aria-label="Halaman berikutnya"]').trigger('click')
    await flushPromises()
    expect(medicineRoutesService.list).toHaveBeenLastCalledWith(expect.objectContaining({ page: 2 }))
    expect(tableCells(wrapper)[0][0]).toBe('11')
  })

  it('mengabaikan respons pencarian lama saat request lebih baru selesai duluan (race condition)', async () => {
    vi.useFakeTimers()
    const wrapper = await mountView()

    let resolveSlow
    let resolveFast
    medicineRoutesService.list
      .mockImplementationOnce(() => new Promise((resolve) => (resolveSlow = resolve)))
      .mockImplementationOnce(() => new Promise((resolve) => (resolveFast = resolve)))

    const searchInput = wrapper.get('input[aria-label="Cari jalur masuk obat"]')
    await searchInput.setValue('Lama')
    await nextTick()
    vi.advanceTimersByTime(400)
    await nextTick()

    await searchInput.setValue('Baru')
    await nextTick()
    vi.advanceTimersByTime(400)
    await nextTick()

    resolveFast(listResponse([{ id: 9, name: 'Rute Terbaru', object_code: null }]))
    await flushPromises()

    resolveSlow(listResponse([{ id: 8, name: 'Rute Usang', object_code: null }]))
    await flushPromises()

    expect(tableCells(wrapper)[0][1]).toBe('Rute Terbaru')
  })

  it('validasi 422 menampilkan error pada field form sementara tabel tetap tampil', async () => {
    medicineRoutesService.create.mockRejectedValue({
      response: {
        status: 422,
        data: {
          message: 'Data tidak valid.',
          errors: { name: ['Nama jalur masuk obat wajib diisi.'] },
        },
      },
    })
    const wrapper = await mountView()

    await findButtonByText(wrapper, 'Tambah Jalur Masuk Obat').trigger('click')
    await flushPromises()

    const dialog = wrapper.get('[role="dialog"]')
    await findControlByLabel(dialog, 'Nama Jalur Masuk Obat').setValue('ORAL')
    await dialog.get('form').trigger('submit')
    await flushPromises()

    expect(wrapper.findComponent(MedicationRouteFormModal).props('open')).toBe(true)
    expect(wrapper.get('[role="dialog"]').text()).toContain('Nama jalur masuk obat wajib diisi.')
    expect(wrapper.findAll('tbody tr')).toHaveLength(2)
  })

  it('mencegah klik ganda saat simpan maupun hapus, lalu memuat ulang daftar', async () => {
    let finishCreate
    let finishDelete
    medicineRoutesService.create.mockReturnValue(new Promise((resolve) => (finishCreate = resolve)))
    medicineRoutesService.remove.mockReturnValue(new Promise((resolve) => (finishDelete = resolve)))

    const wrapper = await mountView()

    await findButtonByText(wrapper, 'Tambah Jalur Masuk Obat').trigger('click')
    await flushPromises()
    const formDialog = wrapper.get('[role="dialog"]')
    await findControlByLabel(formDialog, 'Nama Jalur Masuk Obat').setValue('SUBCUTANEOUS')
    await formDialog.get('form').trigger('submit')
    await formDialog.get('form').trigger('submit')
    await flushPromises()

    expect(medicineRoutesService.create).toHaveBeenCalledTimes(1)
    finishCreate({ data: { id: 3 } })
    await flushPromises()
    expect(medicineRoutesService.list).toHaveBeenCalledTimes(2)
    expect(toastMessages()).toContain('Jalur masuk obat berhasil ditambahkan.')

    await wrapper.get('button[aria-label="Hapus ORAL"]').trigger('click')
    await flushPromises()
    await findButtonByText(wrapper.get('[role="dialog"]'), 'Hapus').trigger('click')
    await findButtonByText(wrapper.get('[role="dialog"]'), 'Hapus').trigger('click')
    await flushPromises()

    expect(medicineRoutesService.remove).toHaveBeenCalledTimes(1)
    finishDelete({})
    await flushPromises()
    expect(medicineRoutesService.list).toHaveBeenCalledTimes(3)
    expect(toastMessages()).toContain('Jalur masuk obat berhasil dihapus.')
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

      medicineRoutesService.create.mockResolvedValue({ data: { id: 3 } })
      medicineRoutesService.update.mockResolvedValue({ data: { id: 1 } })
      medicineRoutesService.remove.mockResolvedValue({})

      const wrapper = await mountView()
      expect(wrapper.classes()).toContain('min-w-0')

      await findButtonByText(wrapper, 'Tambah Jalur Masuk Obat').trigger('click')
      await flushPromises()
      const createDialog = wrapper.get('[role="dialog"]')
      await findControlByLabel(createDialog, 'Nama Jalur Masuk Obat').setValue('SUBCUTANEOUS')
      await findControlByLabel(createDialog, 'Objek').setValue('MDCTx04')
      await createDialog.get('form').trigger('submit')
      await flushPromises()
      expect(medicineRoutesService.create).toHaveBeenCalledWith({
        name: 'SUBCUTANEOUS',
        object_code: 'MDCTx04',
      })

      await wrapper.get('button[aria-label="Edit ORAL"]').trigger('click')
      await flushPromises()
      const editDialog = wrapper.get('[role="dialog"]')
      await findControlByLabel(editDialog, 'Nama Jalur Masuk Obat').setValue('ORAL BARU')
      await editDialog.get('form').trigger('submit')
      await flushPromises()
      expect(medicineRoutesService.update).toHaveBeenCalledWith(1, {
        name: 'ORAL BARU',
        object_code: 'MDCTx000000002',
      })

      await wrapper.get('button[aria-label="Hapus ORAL"]').trigger('click')
      await flushPromises()
      await findButtonByText(wrapper.get('[role="dialog"]'), 'Hapus').trigger('click')
      await flushPromises()
      expect(medicineRoutesService.remove).toHaveBeenCalledWith(1)
    },
  )

  it('memundurkan halaman bila menghapus item terakhir pada halaman ke-2 dan menangani error hapus 409', async () => {
    medicineRoutesService.list
      .mockResolvedValueOnce(
        listResponse([sampleRoutes[0]], {
          current_page: 2,
          last_page: 2,
          per_page: 10,
          total: 11,
          from: 11,
          to: 11,
        }),
      )
      .mockResolvedValueOnce(listResponse([sampleRoutes[1]]))
    medicineRoutesService.remove
      .mockResolvedValueOnce({})
      .mockRejectedValueOnce({
        response: {
          status: 409,
          data: { message: 'Jalur masuk obat tidak dapat dihapus karena masih digunakan pada data obat.' },
        },
      })

    const wrapper = await mountView()
    await wrapper.get('button[aria-label="Hapus ORAL"]').trigger('click')
    await flushPromises()
    await findButtonByText(wrapper.get('[role="dialog"]'), 'Hapus').trigger('click')
    await flushPromises()
    expect(medicineRoutesService.list).toHaveBeenLastCalledWith(expect.objectContaining({ page: 1 }))

    await wrapper.get('button[aria-label="Hapus TOPICAL"]').trigger('click')
    await flushPromises()
    await findButtonByText(wrapper.get('[role="dialog"]'), 'Hapus').trigger('click')
    await flushPromises()
    expect(toastMessages()).toContain(
      'Jalur masuk obat tidak dapat dihapus karena masih digunakan pada data obat.',
    )
  })
})
