import { flushPromises, mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import MedicineUnitFormModal from '../MedicineUnitFormModal.vue'

const findControlByLabel = (wrapper, labelText) => {
  const label = wrapper
    .findAll('label')
    .find((node) => node.text().replace('*', '').trim() === labelText)
  return wrapper.get(`[id="${label.attributes('for')}"]`)
}

const findButtonByText = (wrapper, text) =>
  wrapper.findAll('button').find((button) => button.text().trim() === text)

describe('MedicineUnitFormModal.vue', () => {
  const mountModal = (props = {}) =>
    mount(MedicineUnitFormModal, {
      props: {
        open: true,
        unit: null,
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

  it('merender mode Tambah dan Edit dengan 2 field standar via label', async () => {
    const addWrapper = mountModal()
    expect(addWrapper.get('[role="dialog"] h2').text()).toBe('Tambah Satuan Obat')
    expect(findButtonByText(addWrapper, 'Simpan')).toBeTruthy()
    expect(addWrapper.findAll('input, textarea')).toHaveLength(2)

    const editWrapper = mountModal({
      unit: { id: 10, name: 'Tablet', description: 'Bentuk sediaan tablet oral' },
    })
    await flushPromises()
    expect(editWrapper.get('[role="dialog"] h2').text()).toBe('Edit Satuan Obat')
    expect(findButtonByText(editWrapper, 'Simpan Perubahan')).toBeTruthy()
    expect(findControlByLabel(editWrapper, 'Nama').element.value).toBe('Tablet')
    expect(findControlByLabel(editWrapper, 'Deskripsi').element.value).toBe(
      'Bentuk sediaan tablet oral',
    )
  })

  it('memvalidasi nama wajib dan memancarkan payload bersih (null pada deskripsi kosong)', async () => {
    const wrapper = mountModal()
    const dialog = wrapper.get('[role="dialog"]')

    await dialog.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.emitted('submit')).toBeFalsy()
    expect(dialog.text()).toContain('Nama satuan obat wajib diisi.')

    await findControlByLabel(dialog, 'Nama').setValue('  Kapsul  ')
    await findControlByLabel(dialog, 'Deskripsi').setValue('   ')
    await dialog.get('form').trigger('submit')
    await flushPromises()

    expect(wrapper.emitted('submit')[0][0]).toEqual({
      name: 'Kapsul',
      description: null,
    })
  })

  it('menampilkan error server per field dan error umum, serta mengunci kontrol saat saving', async () => {
    const wrapper = mountModal({
      serverErrors: {
        name: 'Nama satuan obat sudah terdaftar.',
        description: 'Deskripsi terlalu panjang.',
      },
      generalError: 'Gagal menyimpan ke server.',
    })
    await flushPromises()

    const dialog = wrapper.get('[role="dialog"]')
    expect(dialog.get('[role="alert"]').text()).toContain('Gagal menyimpan ke server.')
    expect(dialog.text()).toContain('Nama satuan obat sudah terdaftar.')
    expect(dialog.text()).toContain('Deskripsi terlalu panjang.')
    expect(findControlByLabel(dialog, 'Nama').attributes('aria-invalid')).toBe('true')

    await findButtonByText(dialog, 'Batal').trigger('click')
    expect(wrapper.emitted('close')).toHaveLength(1)

    const savingWrapper = mountModal({ saving: true })
    expect(findButtonByText(savingWrapper, 'Simpan').attributes('disabled')).toBeDefined()
  })
})
