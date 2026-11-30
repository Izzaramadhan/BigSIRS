import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { useToast } from '@/composables/core/useToast'
import lookupService from '@/services/core/lookup.service'
import genericMedicinesService from '@/services/master-data/genericMedicines.service'
import AddGenericDialog from '../AddGenericDialog.vue'
import MedicineFormModal from '../MedicineFormModal.vue'

vi.mock('@/services/core/lookup.service', () => ({
  default: {
    getMedicineUnits: vi.fn(),
    getMedicineCategories: vi.fn(),
    getMedicineClassifications: vi.fn(),
    getMedicineRoutes: vi.fn(),
    getGenericMedicines: vi.fn(),
  },
}))

vi.mock('@/services/master-data/genericMedicines.service', () => ({
  default: {
    getGenericMedicines: vi.fn(),
    createGenericMedicine: vi.fn(),
  },
}))

const findButtonByText = (wrapper, text) =>
  wrapper.findAll('button').find((button) => button.text().trim() === text)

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

describe('MedicineFormModal.vue', () => {
  const toast = useToast()

  beforeEach(() => {
    vi.clearAllMocks()
    toast.clear()
    lookupService.getMedicineUnits.mockResolvedValue([{ id: 1, name: 'Tablet' }])
    lookupService.getMedicineCategories.mockResolvedValue([{ id: 1, name: 'Analgesik' }])
    lookupService.getMedicineClassifications.mockResolvedValue([{ id: 1, name: 'Obat Bebas' }])
    lookupService.getMedicineRoutes.mockResolvedValue([{ id: 1, name: 'Oral' }])
    lookupService.getGenericMedicines.mockResolvedValue([{ id: 1, name: 'Paracetamol' }])
    genericMedicinesService.createGenericMedicine.mockReset()
  })

  const mountModal = (props = {}) =>
    mount(MedicineFormModal, {
      props: {
        open: true,
        medicine: null,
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

  it('merender judul Tambah Obat dan Edit Obat serta mengisi ke-10 field lewat label', async () => {
    const addWrapper = mountModal()
    await flushPromises()
    expect(addWrapper.get('[role="dialog"] h2').text()).toBe('Tambah Obat')
    expect(findButtonByText(addWrapper, 'Simpan')).toBeTruthy()

    const editWrapper = mountModal({
      medicine: {
        id: 10,
        code: 'OBT010',
        name: 'Paracetamol 500mg',
        kfa_code: '930010',
        function: 'Antipiretik',
        medicine_unit_id: 1,
        medicine_category_id: 1,
        medicine_classification_id: 1,
        medicine_route_id: 1,
        generic_medicine_id: 1,
        description: 'Obat sakit kepala',
        generic: { id: 1, name: 'Paracetamol' },
      },
    })
    await flushPromises()

    const dialog = editWrapper.get('[role="dialog"]')
    expect(dialog.get('h2').text()).toBe('Edit Obat')
    expect(findButtonByText(dialog, 'Simpan Perubahan')).toBeTruthy()
    expect(findControlByLabel(dialog, 'Kode').element.value).toBe('OBT010')
    expect(findControlByLabel(dialog, 'Nama').element.value).toBe('Paracetamol 500mg')
    expect(findControlByLabel(dialog, 'Kode KFA').element.value).toBe('930010')
    expect(findControlByLabel(dialog, 'Fungsi Obat').element.value).toBe('Antipiretik')
    expect(findControlByLabel(dialog, 'Satuan').element.value).toBe('1')
    expect(findControlByLabel(dialog, 'Kategori').element.value).toBe('1')
    expect(findControlByLabel(dialog, 'Golongan').element.value).toBe('1')
    expect(findControlByLabel(dialog, 'Jalur Masuk Obat').element.value).toBe('1')
    expect(findControlByLabel(dialog, 'Generik').element.value).toBe('1')
    expect(findControlByLabel(dialog, 'Deskripsi').element.value).toBe('Obat sakit kepala')
  })

  it('memvalidasi nama wajib dan memancarkan payload bersih (termasuk null pada field opsional)', async () => {
    const wrapper = mountModal()
    await flushPromises()

    const dialog = wrapper.get('[role="dialog"]')
    await dialog.get('form').trigger('submit')
    await flushPromises()

    expect(wrapper.emitted('submit')).toBeFalsy()
    expect(dialog.text()).toContain('Nama obat wajib diisi.')
    expect(findControlByLabel(dialog, 'Nama').attributes('aria-invalid')).toBe('true')

    await findControlByLabel(dialog, 'Nama').setValue('Amoxicillin')
    await dialog.get('form').trigger('submit')
    await flushPromises()

    expect(wrapper.emitted('submit')[0][0]).toEqual({
      code: null,
      name: 'Amoxicillin',
      kfa_code: null,
      function: null,
      medicine_unit_id: null,
      medicine_category_id: null,
      medicine_classification_id: null,
      medicine_route_id: null,
      generic_medicine_id: null,
      description: null,
    })

    await findControlByLabel(dialog, 'Kode').setValue('OBT001')
    await findControlByLabel(dialog, 'Nama').setValue('Paracetamol 500mg')
    await findControlByLabel(dialog, 'Kode KFA').setValue('930001')
    await findControlByLabel(dialog, 'Fungsi Obat').setValue('Pereda Demam')
    await findControlByLabel(dialog, 'Satuan').setValue('1')
    await findControlByLabel(dialog, 'Kategori').setValue('1')
    await findControlByLabel(dialog, 'Golongan').setValue('1')
    await findControlByLabel(dialog, 'Jalur Masuk Obat').setValue('1')
    await findControlByLabel(dialog, 'Generik').setValue('1')
    await findControlByLabel(dialog, 'Deskripsi').setValue('Keterangan obat')

    await dialog.get('form').trigger('submit')
    await flushPromises()

    expect(wrapper.emitted('submit')[1][0]).toEqual({
      code: 'OBT001',
      name: 'Paracetamol 500mg',
      kfa_code: '930001',
      function: 'Pereda Demam',
      medicine_unit_id: 1,
      medicine_category_id: 1,
      medicine_classification_id: 1,
      medicine_route_id: 1,
      generic_medicine_id: 1,
      description: 'Keterangan obat',
    })
  })

  it('menampilkan error server per field dan error umum, serta mengunci tombol saat saving', async () => {
    const wrapper = mountModal({
      serverErrors: {
        code: 'Kode obat sudah digunakan.',
        name: 'Nama obat tidak valid.',
        generic_medicine_id: 'Generik wajib dipilih.',
      },
      generalError: 'Terjadi kesalahan server.',
    })
    await flushPromises()

    const dialog = wrapper.get('[role="dialog"]')
    expect(dialog.get('[role="alert"]').text()).toContain('Terjadi kesalahan server.')
    expect(dialog.text()).toContain('Kode obat sudah digunakan.')
    expect(dialog.text()).toContain('Nama obat tidak valid.')
    expect(findControlByLabel(dialog, 'Kode').attributes('aria-invalid')).toBe('true')

    const genericCombobox = findComboboxByLabel(dialog, 'Generik')
    expect(genericCombobox.attributes('aria-label')).toBeUndefined()
    expect(genericCombobox.attributes('aria-invalid')).toBe('true')
    const genericDescribedBy = genericCombobox.attributes('aria-describedby')
    expect(genericDescribedBy).toBeTruthy()
    expect(dialog.get(`#${genericDescribedBy}`).text()).toBe('Generik wajib dipilih.')

    await findButtonByText(dialog, 'Batal').trigger('click')
    expect(wrapper.emitted('close')).toHaveLength(1)

    const savingWrapper = mountModal({ saving: true })
    await flushPromises()
    expect(findButtonByText(savingWrapper, 'Simpan').attributes('disabled')).toBeDefined()
  })

  it('mendukung pembuatan generik baru dari SearchableSelect dan menangani gagal muat lookup', async () => {
    lookupService.getGenericMedicines.mockResolvedValueOnce([])
    genericMedicinesService.createGenericMedicine.mockResolvedValue({
      data: { id: 999, name: 'Cefixime Trihydrate' },
    })

    const wrapper = mountModal()
    await flushPromises()

    const genericCombobox = findComboboxByLabel(wrapper, 'Generik')
    expect(genericCombobox.attributes('aria-label')).toBeUndefined()
    await genericCombobox.trigger('click')
    await flushPromises()

    const searchInput = wrapper.get('input[placeholder="Cari generik..."]')
    await searchInput.setValue('Cefixime Trihydrate')
    await searchInput.trigger('input')
    await flushPromises()

    const createOpt = wrapper
      .findAll('[role="dialog"] div')
      .filter((el) => el.text().includes('Tambahkan “Cefixime Trihydrate” sebagai generik baru'))
      .at(-1)
    await createOpt.trigger('click')
    await flushPromises()

    const genericDialog = wrapper.findComponent(AddGenericDialog)
    expect(genericDialog.props('open')).toBe(true)
    expect(genericDialog.props('initialName')).toBe('Cefixime Trihydrate')

    await genericDialog.vm.$emit('submit', 'Cefixime Trihydrate')
    await flushPromises()

    expect(genericMedicinesService.createGenericMedicine).toHaveBeenCalledWith({
      name: 'Cefixime Trihydrate',
    })
    expect(findControlByLabel(wrapper, 'Generik').element.value).toBe('999')
    expect(toast.toasts.value.map((t) => t.message)).toContain('Data generik berhasil ditambahkan.')
    expect(genericDialog.props('open')).toBe(false)

    lookupService.getMedicineUnits.mockRejectedValueOnce({ response: { status: 500, data: {} } })
    const failedLookupWrapper = mountModal()
    await flushPromises()
    expect(failedLookupWrapper.text()).toContain('Gagal memuat referensi obat.')
    await findButtonByText(failedLookupWrapper, 'Coba lagi').trigger('click')
    await flushPromises()
    expect(failedLookupWrapper.text()).not.toContain('Gagal memuat referensi obat.')
  })
})
