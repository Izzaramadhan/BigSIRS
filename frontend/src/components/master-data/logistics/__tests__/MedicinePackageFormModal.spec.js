import { nextTick } from 'vue'
import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import BaseDataTable from '@/components/ui/BaseDataTable.vue'
import { medicinesService } from '@/services/master-data/medicines.service'
import MedicinePackageFormModal from '../MedicinePackageFormModal.vue'

vi.mock('@/services/master-data/medicines.service', () => ({
  medicinesService: {
    getMedicines: vi.fn(),
  },
}))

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

const findButtonByText = (wrapper, text) =>
  wrapper.findAll('button').find((button) => button.text().trim() === text)

describe('MedicinePackageFormModal.vue', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    medicinesService.getMedicines.mockReset()
    medicinesService.getMedicines.mockResolvedValue({
      data: [
        {
          id: 1,
          name: 'Paracetamol 500mg',
          code: 'MED001',
          selling_price_per_unit: 5000,
          unit: { name: 'Tablet' },
        },
        {
          id: 2,
          name: 'Amoxicillin 500mg',
          code: 'MED002',
          selling_price_per_unit: 10000,
          unit: { name: 'Kapsul' },
        },
      ],
    })
  })

  afterEach(() => {
    vi.useRealTimers()
  })

  const mountModal = (props = {}) =>
    mount(MedicinePackageFormModal, {
      props: {
        open: true,
        packageData: null,
        saving: false,
        serverErrors: {},
        generalError: '',
        ...props,
      },
      global: {
        stubs: {
          Teleport: true,
        },
      },
    })

  it('merender mode Tambah & Edit serta mengisi nilai awal pada mode edit', async () => {
    const addWrapper = mountModal()
    expect(addWrapper.get('[role="dialog"] h2').text()).toBe('Tambah Paket Obat')
    expect(findButtonByText(addWrapper, 'Simpan')).toBeTruthy()
    expect(addWrapper.findComponent(BaseDataTable).exists()).toBe(true)
    expect(addWrapper.findComponent(BaseDataTable).props('rowKey')).toBe('medicine_id')

    const editWrapper = mountModal({
      packageData: {
        id: 10,
        name: 'Paket Anak Sehat',
        price: 25000,
        quantity: 5,
        description: 'Paket multivitamin anak',
        items: [
          {
            medicine_id: 1,
            medicine: { id: 1, name: 'Paracetamol Drop', unit: { name: 'Botol' } },
            quantity: 2,
            unit_price: 12500,
            subtotal: 25000,
          },
        ],
      },
    })
    await flushPromises()

    const dialog = editWrapper.get('[role="dialog"]')
    expect(dialog.get('h2').text()).toBe('Edit Paket Obat')
    expect(findButtonByText(dialog, 'Simpan Perubahan')).toBeTruthy()
    expect(findControlByLabel(dialog, 'Nama Paket').element.value).toBe('Paket Anak Sehat')
    expect(findControlByLabel(dialog, 'Harga Paket').element.value).toBe('25000')
    expect(findControlByLabel(dialog, 'Jumlah').element.value).toBe('5')
    expect(findControlByLabel(dialog, 'Deskripsi').element.value).toBe('Paket multivitamin anak')
    expect(dialog.text()).toContain('Paracetamol Drop')
  })

  it('memvalidasi nama wajib, minimal 1 item obat, dan memancarkan payload bersih', async () => {
    const wrapper = mountModal()
    const dialog = wrapper.get('[role="dialog"]')

    await dialog.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.emitted('submit')).toBeFalsy()
    expect(dialog.text()).toContain('Nama paket obat wajib diisi.')
    expect(dialog.text()).toContain('Paket obat harus memiliki minimal satu item obat.')

    const editWrapper = mountModal({
      packageData: {
        id: 5,
        name: '  Paket Bersih  ',
        price: 10000,
        quantity: 2,
        description: '   ',
        items: [
          {
            medicine_id: 1,
            medicine: { id: 1, name: 'Paracetamol' },
            quantity: 2,
            unit_price: 5000,
            subtotal: 10000,
          },
        ],
      },
    })
    await flushPromises()
    await editWrapper.get('form').trigger('submit')
    await flushPromises()

    expect(editWrapper.emitted('submit')[0][0]).toEqual({
      name: 'Paket Bersih',
      price: 10000,
      quantity: 2,
      description: null,
      items: [
        {
          medicine_id: 1,
          quantity: 2,
          unit_price: 5000,
          subtotal: 10000,
        },
      ],
    })
  })

  it('menghitung ulang subtotal & total saat qty diubah atau item dihapus, dan mencegah duplikasi', async () => {
    const wrapper = mountModal({
      packageData: {
        id: 1,
        name: 'Paket Test',
        price: 15000,
        quantity: 1,
        items: [
          {
            medicine_id: 1,
            medicine: { id: 1, name: 'Paracetamol' },
            quantity: 1,
            unit_price: 5000,
            subtotal: 5000,
          },
          {
            medicine_id: 2,
            medicine: { id: 2, name: 'Amoxicillin' },
            quantity: 1,
            unit_price: 10000,
            subtotal: 10000,
          },
        ],
      },
    })
    await flushPromises()

    const qtyInput = wrapper.get('input[aria-label="Jumlah Paracetamol"]')
    await qtyInput.setValue(3)
    await flushPromises()
    expect(wrapper.text()).toContain('15.000')
    expect(findControlByLabel(wrapper, 'Harga Paket').element.value).toBe('25000')

    await wrapper.get('button[aria-label="Hapus Paracetamol"]').trigger('click')
    await flushPromises()
    expect(wrapper.findAll('tbody tr')).toHaveLength(1)
    expect(findControlByLabel(wrapper, 'Harga Paket').element.value).toBe('10000')
  })

  it('memilih obat lewat SearchableSelect (termasuk keyboard ArrowDown + Enter) dan mengisi harga otomatis', async () => {
    vi.useFakeTimers()
    medicinesService.getMedicines.mockResolvedValueOnce({
      data: [
        {
          id: 303,
          name: 'Amoxan Drop',
          code: 'DRG000002151',
          selling_price_per_unit: 2251.7,
          unit: { name: 'Botol 15 ml' },
        },
      ],
    })

    const wrapper = mountModal()
    const combobox = findComboboxByLabel(wrapper, 'Pencarian Obat')
    await combobox.trigger('keydown', { key: 'Enter' })
    await flushPromises()

    const searchInput = wrapper.get('input[aria-label="Ketik minimal 2 huruf nama atau kode obat…"]')
    await searchInput.setValue('Amoxan')
    await nextTick()
    vi.advanceTimersByTime(300)
    await flushPromises()

    expect(medicinesService.getMedicines).toHaveBeenCalledWith({ search: 'Amoxan', per_page: 8 })
    expect(wrapper.text()).toContain('Amoxan Drop')
    expect(wrapper.text()).toContain('2.251,7')

    await searchInput.trigger('keydown', { key: 'Enter' })
    await flushPromises()

    expect(wrapper.text()).toContain('Amoxan Drop')
    expect(wrapper.text()).toContain('Satuan: Botol 15 ml')
    expect(findControlByLabel(wrapper, 'Harga Paket').element.value).toBe('2251.7')
  })

  it('menangani obat tanpa harga hingga diisi manual serta menampilkan error server', async () => {
    vi.useFakeTimers()
    medicinesService.getMedicines.mockResolvedValueOnce({
      data: [
        {
          id: 99,
          name: 'Obat Tanpa Harga',
          code: 'MED-NOL',
          selling_price_per_unit: null,
          unit: { name: 'Vial' },
        },
      ],
    })

    const wrapper = mountModal()
    await wrapper.get('[role="combobox"]').trigger('click')
    await flushPromises()

    const searchInput = wrapper.get('input[aria-label="Ketik minimal 2 huruf nama atau kode obat…"]')
    await searchInput.setValue('Obat')
    await nextTick()
    vi.advanceTimersByTime(300)
    await flushPromises()

    expect(wrapper.text()).toContain('Harga belum tersedia')
    await wrapper.get('[role="option"]').trigger('click')
    await flushPromises()

    await findControlByLabel(wrapper, 'Nama Paket').setValue('Paket Baru')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(wrapper.emitted('submit')).toBeFalsy()
    expect(wrapper.text()).toContain('Harga satuan obat belum tersedia atau wajib diisi.')
    const unitPriceInput = wrapper.get('input[aria-label="Harga satuan Obat Tanpa Harga"]')
    expect(unitPriceInput.attributes('aria-invalid')).toBe('true')
    const unitPriceDescribedBy = unitPriceInput.attributes('aria-describedby')
    expect(unitPriceDescribedBy).toBeTruthy()
    expect(wrapper.get(`#${unitPriceDescribedBy}`).text()).toBe(
      'Harga satuan obat belum tersedia atau wajib diisi.',
    )

    await unitPriceInput.setValue(5000)
    await flushPromises()
    expect(findControlByLabel(wrapper, 'Harga Paket').element.value).toBe('5000')

    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.emitted('submit')[0][0].items[0].unit_price).toBe(5000)

    const errorModal = mountModal({
      packageData: {
        id: 1,
        name: 'Paket Uji 422',
        price: 5000,
        quantity: 1,
        items: [
          {
            medicine_id: 1,
            medicine: { id: 1, name: 'Paracetamol' },
            quantity: 1,
            unit_price: 5000,
            subtotal: 5000,
          },
        ],
      },
      serverErrors: {
        name: 'Nama paket sudah ada.',
        price: 'Harga tidak valid.',
        'items.0.quantity': 'Jumlah minimal 1.',
        'items.0.unit_price': 'Harga satuan wajib diisi.',
      },
      generalError: 'Gagal menyimpan.',
      saving: true,
    })
    await flushPromises()
    expect(errorModal.get('[role="alert"]').text()).toContain('Gagal menyimpan.')
    expect(errorModal.text()).toContain('Nama paket sudah ada.')

    const qty422Input = errorModal.get('input[aria-label="Jumlah Paracetamol"]')
    expect(qty422Input.attributes('aria-invalid')).toBe('true')
    const qtyErrorId = qty422Input.attributes('aria-describedby')
    expect(qtyErrorId).toBeTruthy()
    expect(errorModal.get(`#${qtyErrorId}`).text()).toBe('Jumlah minimal 1.')

    const price422Input = errorModal.get('input[aria-label="Harga satuan Paracetamol"]')
    expect(price422Input.attributes('aria-invalid')).toBe('true')
    const priceErrorId = price422Input.attributes('aria-describedby')
    expect(priceErrorId).toBeTruthy()
    expect(errorModal.get(`#${priceErrorId}`).text()).toBe('Harga satuan wajib diisi.')

    expect(findButtonByText(errorModal, 'Simpan Perubahan').attributes('disabled')).toBeDefined()
  })
})
