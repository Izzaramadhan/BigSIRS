import { nextTick } from 'vue'
import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import MedicationSignaFormModal from '@/components/master-data/logistics/MedicationSignaFormModal.vue'
import { useToast } from '@/composables/core/useToast'
import { medicationSignasService } from '@/services/master-data/medicationSignas.service'
import MedicationSignasView from '../../logistics/MedicationSignasView.vue'

vi.mock('@/services/master-data/medicationSignas.service', async (importOriginal) => {
  const actual = await importOriginal()
  return {
    medicationSignasService: {
      ...actual.medicationSignasService,
      list: vi.fn(),
      get: vi.fn(),
      create: vi.fn(),
      update: vi.fn(),
      remove: vi.fn(),
    },
  }
})

const sampleSignas = [
  { id: 1, name: '3 x 1 sehari' },
  { id: 2, name: '1 x 1 sehari sesudah makan' },
]

const listResponse = (data = sampleSignas, metaOverrides = {}) => ({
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
  const wrapper = mount(MedicationSignasView, {
    global: {
      stubs: {
        Teleport: true,
      },
    },
  })
  await flushPromises()
  return wrapper
}

describe('MedicationSignasView.vue', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    toast.clear()
    medicationSignasService.list.mockReset()
    medicationSignasService.list.mockResolvedValue(listResponse())
  })

  afterEach(() => {
    vi.useRealTimers()
  })

  it('menampilkan header, breadcrumbs, dan 3 kolom tabel', async () => {
    const wrapper = await mountView()

    expect(wrapper.get('h1').text()).toBe('Signa Obat')
    expect(wrapper.get('nav[aria-label="Breadcrumb"]').text()).toContain('Signa Obat')
    expect(wrapper.findAll('thead th').map((th) => th.text().trim())).toEqual(['No', 'Nama', 'Aksi'])

    expect(tableCells(wrapper)).toEqual([
      ['1', '3 x 1 sehari', ''],
      ['2', '1 x 1 sehari sesudah makan', ''],
    ])
  })

  it('menangani pencarian, reset filter, sorting keyboard, dan paginasi', async () => {
    vi.useFakeTimers()
    const pagedMeta = { current_page: 1, last_page: 2, per_page: 10, total: 12, from: 1, to: 10 }
    medicationSignasService.list
      .mockResolvedValueOnce(listResponse([sampleSignas[0]], pagedMeta))
      .mockResolvedValueOnce(listResponse([]))
      .mockResolvedValueOnce(listResponse([sampleSignas[0]], pagedMeta))
      .mockResolvedValueOnce(listResponse([sampleSignas[1]], pagedMeta))
      .mockResolvedValueOnce(
        listResponse([{ id: 11, name: '2 x 1 sendok teh' }], {
          current_page: 2,
          last_page: 2,
          per_page: 10,
          total: 12,
          from: 11,
          to: 12,
        }),
      )

    const wrapper = await mountView()

    await wrapper.get('input[aria-label="Cari signa obat"]').setValue('Zzz')
    await nextTick()
    vi.advanceTimersByTime(400)
    await nextTick()
    await flushPromises()
    expect(wrapper.text()).toContain('Signa obat tidak ditemukan')

    await findButtonByText(wrapper, 'Reset Filter').trigger('click')
    await flushPromises()

    const nameSortBtn = wrapper.findAll('thead button').find((btn) => btn.text().trim() === 'Nama')
    await nameSortBtn.trigger('keydown.space')
    await flushPromises()
    expect(medicationSignasService.list).toHaveBeenLastCalledWith(
      expect.objectContaining({ sort: 'name', direction: 'desc', page: 1 }),
    )

    await wrapper.get('button[aria-label="Halaman berikutnya"]').trigger('click')
    await flushPromises()
    expect(medicationSignasService.list).toHaveBeenLastCalledWith(expect.objectContaining({ page: 2 }))
    expect(tableCells(wrapper)[0][0]).toBe('11')
  })

  it('mengabaikan respons pencarian lama saat request lebih baru selesai duluan (race condition)', async () => {
    vi.useFakeTimers()
    const wrapper = await mountView()

    let resolveSlow
    let resolveFast
    medicationSignasService.list
      .mockImplementationOnce(() => new Promise((resolve) => (resolveSlow = resolve)))
      .mockImplementationOnce(() => new Promise((resolve) => (resolveFast = resolve)))

    const searchInput = wrapper.get('input[aria-label="Cari signa obat"]')
    await searchInput.setValue('Lama')
    await nextTick()
    vi.advanceTimersByTime(400)
    await nextTick()

    await searchInput.setValue('Baru')
    await nextTick()
    vi.advanceTimersByTime(400)
    await nextTick()

    resolveFast(listResponse([{ id: 9, name: 'Signa Terbaru' }]))
    await flushPromises()

    resolveSlow(listResponse([{ id: 8, name: 'Signa Usang' }]))
    await flushPromises()

    expect(tableCells(wrapper)[0][1]).toBe('Signa Terbaru')
  })

  it('validasi 422 menampilkan error pada field form sementara tabel tetap tampil', async () => {
    medicationSignasService.create.mockRejectedValue({
      response: {
        status: 422,
        data: {
          message: 'Data tidak valid.',
          errors: { name: ['Nama signa obat sudah terdaftar.'] },
        },
      },
    })
    const wrapper = await mountView()

    await findButtonByText(wrapper, 'Tambah Signa Obat').trigger('click')
    await flushPromises()

    const dialog = wrapper.get('[role="dialog"]')
    await findControlByLabel(dialog, 'Nama Signa Obat').setValue('3 x 1 sehari')
    await dialog.get('form').trigger('submit')
    await flushPromises()

    expect(wrapper.findComponent(MedicationSignaFormModal).props('open')).toBe(true)
    expect(wrapper.get('[role="dialog"]').text()).toContain('Nama signa obat sudah terdaftar.')
    expect(wrapper.findAll('tbody tr')).toHaveLength(2)
  })

  it('mencegah klik ganda saat simpan maupun hapus, lalu memuat ulang daftar', async () => {
    let finishCreate
    let finishDelete
    medicationSignasService.create.mockReturnValue(new Promise((resolve) => (finishCreate = resolve)))
    medicationSignasService.remove.mockReturnValue(new Promise((resolve) => (finishDelete = resolve)))

    const wrapper = await mountView()

    await findButtonByText(wrapper, 'Tambah Signa Obat').trigger('click')
    await flushPromises()
    const formDialog = wrapper.get('[role="dialog"]')
    await findControlByLabel(formDialog, 'Nama Signa Obat').setValue('2 x 1 kapsul')
    await formDialog.get('form').trigger('submit')
    await formDialog.get('form').trigger('submit')
    await flushPromises()

    expect(medicationSignasService.create).toHaveBeenCalledTimes(1)
    finishCreate({ data: { id: 3 } })
    await flushPromises()
    expect(medicationSignasService.list).toHaveBeenCalledTimes(2)
    expect(toastMessages()).toContain('Signa obat berhasil ditambahkan.')

    await wrapper.get('button[aria-label="Hapus 3 x 1 sehari"]').trigger('click')
    await flushPromises()
    await findButtonByText(wrapper.get('[role="dialog"]'), 'Hapus').trigger('click')
    await findButtonByText(wrapper.get('[role="dialog"]'), 'Hapus').trigger('click')
    await flushPromises()

    expect(medicationSignasService.remove).toHaveBeenCalledTimes(1)
    finishDelete({})
    await flushPromises()
    expect(medicationSignasService.list).toHaveBeenCalledTimes(3)
    expect(toastMessages()).toContain('Signa obat berhasil dihapus.')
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

      medicationSignasService.create.mockResolvedValue({ data: { id: 3 } })
      medicationSignasService.update.mockResolvedValue({ data: { id: 1 } })
      medicationSignasService.remove.mockResolvedValue({})

      const wrapper = await mountView()
      expect(wrapper.classes()).toContain('min-w-0')

      await findButtonByText(wrapper, 'Tambah Signa Obat').trigger('click')
      await flushPromises()
      const createDialog = wrapper.get('[role="dialog"]')
      await findControlByLabel(createDialog, 'Nama Signa Obat').setValue('2 x 1 sendok teh')
      await createDialog.get('form').trigger('submit')
      await flushPromises()
      expect(medicationSignasService.create).toHaveBeenCalledWith({ name: '2 x 1 sendok teh' })

      await wrapper.get('button[aria-label="Edit 3 x 1 sehari"]').trigger('click')
      await flushPromises()
      const editDialog = wrapper.get('[role="dialog"]')
      await findControlByLabel(editDialog, 'Nama Signa Obat').setValue('3 x 1 tablet')
      await editDialog.get('form').trigger('submit')
      await flushPromises()
      expect(medicationSignasService.update).toHaveBeenCalledWith(1, { name: '3 x 1 tablet' })

      await wrapper.get('button[aria-label="Hapus 3 x 1 sehari"]').trigger('click')
      await flushPromises()
      await findButtonByText(wrapper.get('[role="dialog"]'), 'Hapus').trigger('click')
      await flushPromises()
      expect(medicationSignasService.remove).toHaveBeenCalledWith(1)
    },
  )

  it('memundurkan halaman bila menghapus item terakhir pada halaman ke-2 dan menangani error hapus 409', async () => {
    medicationSignasService.list
      .mockResolvedValueOnce(
        listResponse([sampleSignas[0]], {
          current_page: 2,
          last_page: 2,
          per_page: 10,
          total: 11,
          from: 11,
          to: 11,
        }),
      )
      .mockResolvedValueOnce(listResponse([sampleSignas[1]]))
    medicationSignasService.remove
      .mockResolvedValueOnce({})
      .mockRejectedValueOnce({
        response: {
          status: 409,
          data: { message: 'Signa obat tidak dapat dihapus karena masih digunakan pada data resep obat.' },
        },
      })

    const wrapper = await mountView()
    await wrapper.get('button[aria-label="Hapus 3 x 1 sehari"]').trigger('click')
    await flushPromises()
    await findButtonByText(wrapper.get('[role="dialog"]'), 'Hapus').trigger('click')
    await flushPromises()
    expect(medicationSignasService.list).toHaveBeenLastCalledWith(expect.objectContaining({ page: 1 }))

    await wrapper.get('button[aria-label="Hapus 1 x 1 sehari sesudah makan"]').trigger('click')
    await flushPromises()
    await findButtonByText(wrapper.get('[role="dialog"]'), 'Hapus').trigger('click')
    await flushPromises()
    expect(toastMessages()).toContain(
      'Signa obat tidak dapat dihapus karena masih digunakan pada data resep obat.',
    )
  })
})
