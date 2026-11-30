import { flushPromises, mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import MedicationSignaFormModal from '../MedicationSignaFormModal.vue'

const findControlByLabel = (wrapper, labelText) => {
  const label = wrapper
    .findAll('label')
    .find((node) => node.text().replace('*', '').trim() === labelText)
  return wrapper.get(`[id="${label.attributes('for')}"]`)
}

const findButtonByText = (wrapper, text) =>
  wrapper.findAll('button').find((button) => button.text().trim() === text)

describe('MedicationSignaFormModal.vue', () => {
  const mountModal = (props = {}) =>
    mount(MedicationSignaFormModal, {
      props: {
        open: true,
        signa: null,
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

  it('merender mode Tambah dan Edit dengan 1 field Nama Signa Obat via label', async () => {
    const addWrapper = mountModal()
    expect(addWrapper.get('[role="dialog"] h2').text()).toBe('Tambah Signa Obat')
    expect(findButtonByText(addWrapper, 'Simpan')).toBeTruthy()
    expect(addWrapper.findAll('input, textarea')).toHaveLength(1)

    const editWrapper = mountModal({
      signa: { id: 10, name: '3 x 1 sehari' },
    })
    await flushPromises()
    expect(editWrapper.get('[role="dialog"] h2').text()).toBe('Edit Signa Obat')
    expect(findButtonByText(editWrapper, 'Simpan Perubahan')).toBeTruthy()
    expect(findControlByLabel(editWrapper, 'Nama Signa Obat').element.value).toBe('3 x 1 sehari')
  })

  it('memvalidasi nama wajib dan memancarkan payload bersih', async () => {
    const wrapper = mountModal()
    const dialog = wrapper.get('[role="dialog"]')

    await dialog.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.emitted('submit')).toBeFalsy()
    expect(dialog.text()).toContain('Nama signa obat wajib diisi.')

    await findControlByLabel(dialog, 'Nama Signa Obat').setValue('  3 x 1 sehari sesudah makan  ')
    await dialog.get('form').trigger('submit')
    await flushPromises()

    expect(wrapper.emitted('submit')[0][0]).toEqual({
      name: '3 x 1 sehari sesudah makan',
    })
  })

  it('menampilkan error server dan error umum, serta mengunci tombol saat saving', async () => {
    const wrapper = mountModal({
      serverErrors: { name: 'Nama signa obat sudah terdaftar.' },
      generalError: 'Gagal menyimpan ke server.',
    })
    await flushPromises()

    const dialog = wrapper.get('[role="dialog"]')
    expect(dialog.get('[role="alert"]').text()).toContain('Gagal menyimpan ke server.')
    expect(dialog.text()).toContain('Nama signa obat sudah terdaftar.')
    expect(findControlByLabel(dialog, 'Nama Signa Obat').attributes('aria-invalid')).toBe('true')

    await findButtonByText(dialog, 'Batal').trigger('click')
    expect(wrapper.emitted('close')).toHaveLength(1)

    const savingWrapper = mountModal({ saving: true })
    expect(findButtonByText(savingWrapper, 'Simpan').attributes('disabled')).toBeDefined()
  })
})
