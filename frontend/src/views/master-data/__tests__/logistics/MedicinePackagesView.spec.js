import { nextTick } from 'vue'
import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import MedicinePackageFormModal from '@/components/master-data/logistics/MedicinePackageFormModal.vue'
import { useToast } from '@/composables/core/useToast'
import { medicinePackagesService } from '@/services/master-data/medicinePackages.service'
import { medicinesService } from '@/services/master-data/medicines.service'
import MedicinePackagesView from '../../logistics/MedicinePackagesView.vue'

vi.mock('@/services/master-data/medicinePackages.service', async (importOriginal) => {
  const actual = await importOriginal()
  return {
    medicinePackagesService: {
      ...actual.medicinePackagesService,
      list: vi.fn(),
      get: vi.fn(),
      create: vi.fn(),
      update: vi.fn(),
      remove: vi.fn(),
    },
  }
})

vi.mock('@/services/master-data/medicines.service', () => ({
  medicinesService: {
    getMedicines: vi.fn(),
  },
}))

const samplePackages = [
  {
    id: 1,
    name: 'Paket Flu Dewasa',
    price: 35000,
    quantity: 10,
    description: 'Paket obat flu',
    items: [
      {
        id: 10,
        medicine_id: 1,
        medicine: { id: 1, name: 'Paracetamol', unit: { name: 'Tablet' } },
        quantity: 1,
        unit_price: 5000,
        subtotal: 5000,
      },
      {
        id: 11,
        medicine_id: 2,
        medicine: { id: 2, name: 'Pseudoephedrine', unit: { name: 'Tablet' } },
        quantity: 1,
        unit_price: 30000,
        subtotal: 30000,
      },
    ],
  },
  {
    id: 2,
    name: 'Paket Batuk Kering',
    price: 20000,
    quantity: 5,
    description: null,
    items: [
      {
        id: 12,
        medicine_id: 3,
        medicine: { id: 3, name: 'Dextromethorphan' },
        quantity: 1,
        unit_price: 20000,
        subtotal: 20000,
      },
    ],
  },
]

const listResponse = (data = samplePackages, metaOverrides = {}) => ({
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
  const wrapper = mount(MedicinePackagesView, {
    global: {
      stubs: {
        Teleport: true,
      },
    },
  })
  await flushPromises()
  return wrapper
}

describe('MedicinePackagesView.vue', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    toast.clear()
    medicinePackagesService.list.mockReset()
    medicinePackagesService.list.mockResolvedValue(listResponse())
    medicinesService.getMedicines.mockResolvedValue({
      data: [
        {
          id: 99,
          name: 'Salbutamol Inhaler',
          code: 'OBT99',
          selling_price_per_unit: 50000,
          unit: { name: 'Botol' },
        },
      ],
    })
  })

  afterEach(() => {
    vi.useRealTimers()
  })

  it('menampilkan header, breadcrumbs, dan 5 kolom tabel dengan format harga & obat', async () => {
    const wrapper = await mountView()

    expect(wrapper.get('h1').text()).toBe('Master Paket Obat')
    expect(wrapper.get('nav[aria-label="Breadcrumb"]').text()).toContain('Master Paket Obat')
    expect(wrapper.findAll('thead th').map((th) => th.text().trim())).toEqual([
      'No',
      'Nama',
      'Harga',
      'Obat',
      'Aksi',
    ])

    const rows = tableCells(wrapper)
    expect(rows[0][1]).toBe('Paket Flu Dewasa')
    expect(rows[0][2]).toContain('35.000')
    expect(rows[0][3]).toContain('Paracetamol')
    expect(rows[1][1]).toBe('Paket Batuk Kering')
  })

  it('menangani pencarian, reset filter, sorting keyboard Nama & Harga, dan paginasi', async () => {
    vi.useFakeTimers()
    const pagedMeta = { current_page: 1, last_page: 2, per_page: 10, total: 12, from: 1, to: 10 }
    medicinePackagesService.list
      .mockResolvedValueOnce(listResponse([samplePackages[0]], pagedMeta))
      .mockResolvedValueOnce(listResponse([]))
      .mockResolvedValueOnce(listResponse([samplePackages[0]], pagedMeta))
      .mockResolvedValueOnce(listResponse([samplePackages[1]], pagedMeta))
      .mockResolvedValueOnce(
        listResponse([{ ...samplePackages[1], id: 11, name: 'Paket Halaman 2' }], {
          current_page: 2,
          last_page: 2,
          per_page: 10,
          total: 12,
          from: 11,
          to: 12,
        }),
      )

    const wrapper = await mountView()

    await wrapper.get('input[aria-label="Cari paket obat"]').setValue('Zzz')
    await nextTick()
    vi.advanceTimersByTime(400)
    await nextTick()
    await flushPromises()
    expect(wrapper.text()).toContain('Paket obat tidak ditemukan')

    await findButtonByText(wrapper, 'Reset Filter').trigger('click')
    await flushPromises()

    const priceSortBtn = wrapper
      .findAll('thead button')
      .find((btn) => btn.text().trim() === 'Harga')
    await priceSortBtn.trigger('keydown.enter')
    await flushPromises()
    expect(medicinePackagesService.list).toHaveBeenLastCalledWith(
      expect.objectContaining({ sort: 'price', direction: 'asc', page: 1 }),
    )

    await wrapper.get('button[aria-label="Halaman berikutnya"]').trigger('click')
    await flushPromises()
    expect(medicinePackagesService.list).toHaveBeenLastCalledWith(expect.objectContaining({ page: 2 }))
    expect(tableCells(wrapper)[0][0]).toBe('11')
  })

  it('mengabaikan respons pencarian lama saat request lebih baru selesai duluan (race condition)', async () => {
    vi.useFakeTimers()
    const wrapper = await mountView()

    let resolveSlow
    let resolveFast
    medicinePackagesService.list
      .mockImplementationOnce(() => new Promise((resolve) => (resolveSlow = resolve)))
      .mockImplementationOnce(() => new Promise((resolve) => (resolveFast = resolve)))

    const searchInput = wrapper.get('input[aria-label="Cari paket obat"]')
    await searchInput.setValue('Lama')
    await nextTick()
    vi.advanceTimersByTime(400)
    await nextTick()

    await searchInput.setValue('Baru')
    await nextTick()
    vi.advanceTimersByTime(400)
    await nextTick()

    resolveFast(listResponse([{ ...samplePackages[0], id: 9, name: 'Paket Terbaru' }]))
    await flushPromises()

    resolveSlow(listResponse([{ ...samplePackages[1], id: 8, name: 'Paket Usang' }]))
    await flushPromises()

    expect(tableCells(wrapper)[0][1]).toBe('Paket Terbaru')
  })

  it('validasi 422 menampilkan error pada field form sementara tabel tetap tampil', async () => {
    medicinePackagesService.create.mockRejectedValue({
      response: {
        status: 422,
        data: {
          message: 'Data tidak valid.',
          errors: {
            name: ['Nama paket obat sudah digunakan.'],
            'items.0.quantity': ['Jumlah item minimal 1.'],
            'items.0.unit_price': ['Harga satuan item tidak valid.'],
          },
        },
      },
    })
    const wrapper = await mountView()

    await wrapper.get('button[aria-label="Edit Paket Flu Dewasa"]').trigger('click')
    await flushPromises()
    // Gunakan alur tambah dengan memilih obat terlebih dulu atau klik Tambah Paket Obat
    await findButtonByText(wrapper.get('[role="dialog"]'), 'Batal').trigger('click')
    await flushPromises()

    vi.useFakeTimers()
    await findButtonByText(wrapper, 'Tambah Paket Obat').trigger('click')
    await flushPromises()
    const dialog = wrapper.get('[role="dialog"]')
    await findControlByLabel(dialog, 'Nama Paket').setValue('Paket Flu Dewasa')
    await dialog.get('[role="combobox"]').trigger('click')
    await flushPromises()
    const searchInput = dialog.get('input[aria-label="Ketik minimal 2 huruf nama atau kode obat…"]')
    await searchInput.setValue('Salbutamol')
    await nextTick()
    vi.advanceTimersByTime(300)
    await flushPromises()
    await dialog.get('[role="option"]').trigger('click')
    await flushPromises()

    await dialog.get('form').trigger('submit')
    await flushPromises()

    expect(wrapper.findComponent(MedicinePackageFormModal).props('open')).toBe(true)
    const activeDialog = wrapper.get('[role="dialog"]')
    expect(activeDialog.text()).toContain('Nama paket obat sudah digunakan.')

    const qtyInput = activeDialog.get('input[aria-label="Jumlah Salbutamol Inhaler"]')
    expect(qtyInput.attributes('aria-invalid')).toBe('true')
    const qtyDescribedBy = qtyInput.attributes('aria-describedby')
    expect(qtyDescribedBy).toBeTruthy()
    expect(activeDialog.get(`#${qtyDescribedBy}`).text()).toBe('Jumlah item minimal 1.')

    const unitPriceInput = activeDialog.get('input[aria-label="Harga satuan Salbutamol Inhaler"]')
    expect(unitPriceInput.attributes('aria-invalid')).toBe('true')
    const unitPriceDescribedBy = unitPriceInput.attributes('aria-describedby')
    expect(unitPriceDescribedBy).toBeTruthy()
    expect(activeDialog.get(`#${unitPriceDescribedBy}`).text()).toBe(
      'Harga satuan item tidak valid.',
    )

    expect(wrapper.findAll('div > div > div > table tbody tr').length).toBeGreaterThanOrEqual(2)
  })

  it('mencegah klik ganda saat simpan maupun hapus, lalu memuat ulang daftar', async () => {
    let finishCreate
    let finishDelete
    medicinePackagesService.create.mockReturnValue(new Promise((resolve) => (finishCreate = resolve)))
    medicinePackagesService.remove.mockReturnValue(new Promise((resolve) => (finishDelete = resolve)))

    const wrapper = await mountView()
    vi.useFakeTimers()

    await findButtonByText(wrapper, 'Tambah Paket Obat').trigger('click')
    await flushPromises()
    const formDialog = wrapper.get('[role="dialog"]')
    await findControlByLabel(formDialog, 'Nama Paket').setValue('Paket Asma')
    await formDialog.get('[role="combobox"]').trigger('click')
    await flushPromises()
    const searchInput = formDialog.get(
      'input[aria-label="Ketik minimal 2 huruf nama atau kode obat…"]',
    )
    await searchInput.setValue('Salbutamol')
    await nextTick()
    vi.advanceTimersByTime(300)
    await flushPromises()
    await formDialog.get('[role="option"]').trigger('click')
    await flushPromises()

    await formDialog.get('form').trigger('submit')
    await formDialog.get('form').trigger('submit')
    await flushPromises()

    expect(medicinePackagesService.create).toHaveBeenCalledTimes(1)
    finishCreate({ data: { id: 3 } })
    await flushPromises()
    expect(medicinePackagesService.list).toHaveBeenCalledTimes(2)
    expect(toastMessages()).toContain('Paket obat berhasil ditambahkan.')

    await wrapper.get('button[aria-label="Hapus Paket Flu Dewasa"]').trigger('click')
    await flushPromises()
    await findButtonByText(wrapper.get('[role="dialog"]'), 'Hapus').trigger('click')
    await findButtonByText(wrapper.get('[role="dialog"]'), 'Hapus').trigger('click')
    await flushPromises()

    expect(medicinePackagesService.remove).toHaveBeenCalledTimes(1)
    finishDelete({})
    await flushPromises()
    expect(medicinePackagesService.list).toHaveBeenCalledTimes(3)
    expect(toastMessages()).toContain('Paket obat berhasil dihapus.')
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
      vi.useFakeTimers()

      medicinePackagesService.create.mockResolvedValue({ data: { id: 3 } })
      medicinePackagesService.update.mockResolvedValue({ data: { id: 1 } })
      medicinePackagesService.remove.mockResolvedValue({})

      const wrapper = await mountView()
      expect(wrapper.classes()).toContain('min-w-0')

      await findButtonByText(wrapper, 'Tambah Paket Obat').trigger('click')
      await flushPromises()
      const createDialog = wrapper.get('[role="dialog"]')
      await findControlByLabel(createDialog, 'Nama Paket').setValue('Paket Asma')
      await createDialog.get('[role="combobox"]').trigger('click')
      await flushPromises()
      const searchInput = createDialog.get(
        'input[aria-label="Ketik minimal 2 huruf nama atau kode obat…"]',
      )
      await searchInput.setValue('Salbutamol')
      await nextTick()
      vi.advanceTimersByTime(300)
      await flushPromises()
      await searchInput.trigger('keydown', { key: 'Enter' })
      await flushPromises()
      await createDialog.get('form').trigger('submit')
      await flushPromises()
      expect(medicinePackagesService.create).toHaveBeenCalledWith(
        expect.objectContaining({ name: 'Paket Asma', price: 50000 }),
      )

      await wrapper.get('button[aria-label="Edit Paket Flu Dewasa"]').trigger('click')
      await flushPromises()
      const editDialog = wrapper.get('[role="dialog"]')
      await findControlByLabel(editDialog, 'Nama Paket').setValue('Paket Flu Terbaru')
      await editDialog.get('form').trigger('submit')
      await flushPromises()
      expect(medicinePackagesService.update).toHaveBeenCalledWith(
        1,
        expect.objectContaining({ name: 'Paket Flu Terbaru' }),
      )

      await wrapper.get('button[aria-label="Hapus Paket Flu Dewasa"]').trigger('click')
      await flushPromises()
      await findButtonByText(wrapper.get('[role="dialog"]'), 'Hapus').trigger('click')
      await flushPromises()
      expect(medicinePackagesService.remove).toHaveBeenCalledWith(1)
    },
  )

  it('memundurkan halaman bila menghapus item terakhir pada halaman ke-2 dan menangani error hapus 409', async () => {
    medicinePackagesService.list
      .mockResolvedValueOnce(
        listResponse([samplePackages[0]], {
          current_page: 2,
          last_page: 2,
          per_page: 10,
          total: 11,
          from: 11,
          to: 11,
        }),
      )
      .mockResolvedValueOnce(listResponse([samplePackages[1]]))
    medicinePackagesService.remove
      .mockResolvedValueOnce({})
      .mockRejectedValueOnce({
        response: {
          status: 409,
          data: {
            message: 'Paket obat tidak dapat dihapus karena masih digunakan pada data transaksi.',
          },
        },
      })

    const wrapper = await mountView()
    await wrapper.get('button[aria-label="Hapus Paket Flu Dewasa"]').trigger('click')
    await flushPromises()
    await findButtonByText(wrapper.get('[role="dialog"]'), 'Hapus').trigger('click')
    await flushPromises()
    expect(medicinePackagesService.list).toHaveBeenLastCalledWith(expect.objectContaining({ page: 1 }))

    await wrapper.get('button[aria-label="Hapus Paket Batuk Kering"]').trigger('click')
    await flushPromises()
    await findButtonByText(wrapper.get('[role="dialog"]'), 'Hapus').trigger('click')
    await flushPromises()
    expect(toastMessages()).toContain(
      'Paket obat tidak dapat dihapus karena masih digunakan pada data transaksi.',
    )
  })
})
