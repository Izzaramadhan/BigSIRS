import { nextTick } from 'vue'
import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import MedicineCategoryFormModal from '@/components/master-data/logistics/MedicineCategoryFormModal.vue'
import { useToast } from '@/composables/core/useToast'
import { medicineCategoriesService } from '@/services/master-data/medicineCategories.service'
import MedicineCategoriesView from '../../logistics/MedicineCategoriesView.vue'

vi.mock('@/services/master-data/medicineCategories.service', async (importOriginal) => {
  const actual = await importOriginal()
  return {
    medicineCategoriesService: {
      ...actual.medicineCategoriesService,
      list: vi.fn(),
      get: vi.fn(),
      create: vi.fn(),
      update: vi.fn(),
      remove: vi.fn(),
    },
  }
})

const sampleCategories = [
  { id: 1, name: 'Analgesik', description: 'Obat pereda nyeri' },
  { id: 2, name: 'Antibiotik', description: null },
]

const listResponse = (data = sampleCategories, metaOverrides = {}) => ({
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
  const wrapper = mount(MedicineCategoriesView, {
    global: {
      stubs: {
        Teleport: true,
      },
    },
  })
  await flushPromises()
  return wrapper
}

describe('MedicineCategoriesView.vue', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    toast.clear()
    medicineCategoriesService.list.mockReset()
    medicineCategoriesService.list.mockResolvedValue(listResponse())
  })

  afterEach(() => {
    vi.useRealTimers()
  })

  it('menampilkan header, breadcrumbs, 4 kolom tabel, dan fallback tanda —', async () => {
    const wrapper = await mountView()

    expect(wrapper.get('h1').text()).toBe('Kategori Obat')
    expect(wrapper.get('nav[aria-label="Breadcrumb"]').text()).toContain('Kategori Obat')
    expect(wrapper.findAll('thead th').map((th) => th.text().trim())).toEqual([
      'No',
      'Nama',
      'Deskripsi',
      'Aksi',
    ])

    const rows = tableCells(wrapper)
    expect(rows).toEqual([
      ['1', 'Analgesik', 'Obat pereda nyeri', ''],
      ['2', 'Antibiotik', '—', ''],
    ])
  })

  it('menangani pencarian, reset filter, sorting keyboard, paginasi, dan tombol muat ulang', async () => {
    vi.useFakeTimers()
    const pagedMeta = { current_page: 1, last_page: 2, per_page: 10, total: 12, from: 1, to: 10 }
    medicineCategoriesService.list
      .mockResolvedValueOnce(listResponse([sampleCategories[0]], pagedMeta))
      .mockResolvedValueOnce(listResponse([]))
      .mockResolvedValueOnce(listResponse([sampleCategories[0]], pagedMeta))
      .mockResolvedValueOnce(listResponse([sampleCategories[1]], pagedMeta))
      .mockResolvedValueOnce(
        listResponse([{ id: 11, name: 'Vitamin', description: null }], {
          current_page: 2,
          last_page: 2,
          per_page: 10,
          total: 12,
          from: 11,
          to: 12,
        }),
      )

    const wrapper = await mountView()

    await wrapper.get('input[aria-label="Cari kategori obat"]').setValue('Zzz')
    await nextTick()
    vi.advanceTimersByTime(400)
    await flushPromises()
    expect(wrapper.text()).toContain('Kategori obat tidak ditemukan')

    await findButtonByText(wrapper, 'Reset Filter').trigger('click')
    await flushPromises()
    expect(medicineCategoriesService.list).toHaveBeenLastCalledWith(
      expect.objectContaining({ page: 1, sort: 'name', direction: 'asc' }),
    )

    const nameSortBtn = wrapper.findAll('thead button').find((btn) => btn.text().trim() === 'Nama')
    await nameSortBtn.trigger('keydown.enter')
    await flushPromises()
    expect(medicineCategoriesService.list).toHaveBeenLastCalledWith(
      expect.objectContaining({ sort: 'name', direction: 'desc', page: 1 }),
    )

    await wrapper.get('button[aria-label="Halaman berikutnya"]').trigger('click')
    await flushPromises()
    expect(medicineCategoriesService.list).toHaveBeenLastCalledWith(expect.objectContaining({ page: 2 }))
    expect(tableCells(wrapper)[0][0]).toBe('11')
  })

  it('mengabaikan respons pencarian lama saat request lebih baru selesai duluan (race condition)', async () => {
    vi.useFakeTimers()
    const wrapper = await mountView()

    let resolveSlow
    let resolveFast
    medicineCategoriesService.list
      .mockImplementationOnce(() => new Promise((resolve) => (resolveSlow = resolve)))
      .mockImplementationOnce(() => new Promise((resolve) => (resolveFast = resolve)))

    const searchInput = wrapper.get('input[aria-label="Cari kategori obat"]')
    await searchInput.setValue('Lama')
    await nextTick()
    vi.advanceTimersByTime(400)
    await nextTick()

    await searchInput.setValue('Baru')
    await nextTick()
    vi.advanceTimersByTime(400)
    await nextTick()

    resolveFast(listResponse([{ id: 9, name: 'Kategori Terbaru', description: null }]))
    await flushPromises()

    resolveSlow(listResponse([{ id: 8, name: 'Kategori Usang', description: null }]))
    await flushPromises()

    expect(tableCells(wrapper)[0][1]).toBe('Kategori Terbaru')
  })

  it('validasi 422 menampilkan error pada field form sementara tabel tetap tampil', async () => {
    medicineCategoriesService.create.mockRejectedValue({
      response: {
        status: 422,
        data: {
          message: 'Nama kategori obat sudah terdaftar.',
          errors: {
            name: ['Nama kategori obat sudah terdaftar.'],
          },
        },
      },
    })
    const wrapper = await mountView()

    await findButtonByText(wrapper, 'Tambah Kategori Obat').trigger('click')
    await flushPromises()

    const dialog = wrapper.get('[role="dialog"]')
    await findControlByLabel(dialog, 'Nama').setValue('Analgesik')
    await dialog.get('form').trigger('submit')
    await flushPromises()

    expect(wrapper.findComponent(MedicineCategoryFormModal).props('open')).toBe(true)
    const activeDialog = wrapper.get('[role="dialog"]')
    expect(activeDialog.text()).toContain('Nama kategori obat sudah terdaftar.')
    expect(wrapper.findAll('tbody tr')).toHaveLength(2)
    expect(toastMessages()).toContain('Nama kategori obat sudah terdaftar.')
  })

  it('mencegah klik ganda saat simpan maupun hapus, lalu memuat ulang daftar', async () => {
    let finishCreate
    let finishDelete
    medicineCategoriesService.create.mockReturnValue(new Promise((resolve) => (finishCreate = resolve)))
    medicineCategoriesService.remove.mockReturnValue(new Promise((resolve) => (finishDelete = resolve)))

    const wrapper = await mountView()

    await findButtonByText(wrapper, 'Tambah Kategori Obat').trigger('click')
    await flushPromises()
    const formDialog = wrapper.get('[role="dialog"]')
    await findControlByLabel(formDialog, 'Nama').setValue('Antasida')
    await formDialog.get('form').trigger('submit')
    await formDialog.get('form').trigger('submit')
    await flushPromises()

    expect(medicineCategoriesService.create).toHaveBeenCalledTimes(1)
    finishCreate({ data: { id: 3, name: 'Antasida' } })
    await flushPromises()
    expect(medicineCategoriesService.list).toHaveBeenCalledTimes(2)
    expect(toastMessages()).toContain('Kategori obat berhasil ditambahkan.')

    await wrapper.get('button[aria-label="Hapus Analgesik"]').trigger('click')
    await flushPromises()
    await findButtonByText(wrapper.get('[role="dialog"]'), 'Hapus').trigger('click')
    await findButtonByText(wrapper.get('[role="dialog"]'), 'Hapus').trigger('click')
    await flushPromises()

    expect(medicineCategoriesService.remove).toHaveBeenCalledTimes(1)
    finishDelete({})
    await flushPromises()
    expect(medicineCategoriesService.list).toHaveBeenCalledTimes(3)
    expect(toastMessages()).toContain('Kategori obat berhasil dihapus.')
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

      medicineCategoriesService.create.mockResolvedValue({ data: { id: 3 } })
      medicineCategoriesService.update.mockResolvedValue({ data: { id: 1 } })
      medicineCategoriesService.remove.mockResolvedValue({})

      const wrapper = await mountView()
      expect(wrapper.classes()).toContain('min-w-0')

      await findButtonByText(wrapper, 'Tambah Kategori Obat').trigger('click')
      await flushPromises()
      const createDialog = wrapper.get('[role="dialog"]')
      await findControlByLabel(createDialog, 'Nama').setValue('Antasida')
      await createDialog.get('form').trigger('submit')
      await flushPromises()
      expect(medicineCategoriesService.create).toHaveBeenCalledWith({
        name: 'Antasida',
        description: null,
      })

      await wrapper.get('button[aria-label="Edit Analgesik"]').trigger('click')
      await flushPromises()
      const editDialog = wrapper.get('[role="dialog"]')
      expect(editDialog.get('h2').text()).toBe('Edit Kategori Obat')
      await findControlByLabel(editDialog, 'Nama').setValue('Analgesik Forte')
      await editDialog.get('form').trigger('submit')
      await flushPromises()
      expect(medicineCategoriesService.update).toHaveBeenCalledWith(1, {
        name: 'Analgesik Forte',
        description: 'Obat pereda nyeri',
      })

      await wrapper.get('button[aria-label="Hapus Analgesik"]').trigger('click')
      await flushPromises()
      await findButtonByText(wrapper.get('[role="dialog"]'), 'Hapus').trigger('click')
      await flushPromises()
      expect(medicineCategoriesService.remove).toHaveBeenCalledWith(1)
    },
  )

  it('memundurkan halaman bila menghapus item terakhir pada halaman ke-2 dan menangani error hapus 409', async () => {
    medicineCategoriesService.list
      .mockResolvedValueOnce(
        listResponse([sampleCategories[0]], {
          current_page: 2,
          last_page: 2,
          per_page: 10,
          total: 11,
          from: 11,
          to: 11,
        }),
      )
      .mockResolvedValueOnce(listResponse([sampleCategories[1]]))
    medicineCategoriesService.remove
      .mockResolvedValueOnce({})
      .mockRejectedValueOnce({
        response: {
          status: 409,
          data: { message: 'Kategori obat tidak dapat dihapus karena masih digunakan pada data obat.' },
        },
      })

    const wrapper = await mountView()
    await wrapper.get('button[aria-label="Hapus Analgesik"]').trigger('click')
    await flushPromises()
    await findButtonByText(wrapper.get('[role="dialog"]'), 'Hapus').trigger('click')
    await flushPromises()
    expect(medicineCategoriesService.list).toHaveBeenLastCalledWith(expect.objectContaining({ page: 1 }))

    await wrapper.get('button[aria-label="Hapus Antibiotik"]').trigger('click')
    await flushPromises()
    await findButtonByText(wrapper.get('[role="dialog"]'), 'Hapus').trigger('click')
    await flushPromises()
    expect(toastMessages()).toContain(
      'Kategori obat tidak dapat dihapus karena masih digunakan pada data obat.',
    )
  })
})
