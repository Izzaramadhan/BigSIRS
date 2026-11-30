import { flushPromises, mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import MedicationRouteFormModal from '../MedicationRouteFormModal.vue'

const findControlByLabel = (wrapper, labelText) => {
  const label = wrapper
    .findAll('label')
    .find((node) => node.text().replace('*', '').trim() === labelText)
  return wrapper.get(`[id="${label.attributes('for')}"]`)
}

const findButtonByText = (wrapper, text) =>
  wrapper.findAll('button').find((button) => button.text().trim() === text)

describe('MedicationRouteFormModal.vue', () => {
  const mountModal = (props = {}) =>
    mount(MedicationRouteFormModal, {
      props: {
        open: true,
        route: null,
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
    expect(addWrapper.get('[role="dialog"] h2').text()).toBe('Tambah Jalur Masuk Obat')
    expect(findButtonByText(addWrapper, 'Simpan')).toBeTruthy()
    expect(addWrapper.findAll('input, textarea')).toHaveLength(2)

    const editWrapper = mountModal({
      route: { id: 10, name: 'ORAL', object_code: 'MDCTx000000002' },
    })
    await flushPromises()
    expect(editWrapper.get('[role="dialog"] h2').text()).toBe('Edit Jalur Masuk Obat')
    expect(findButtonByText(editWrapper, 'Simpan Perubahan')).toBeTruthy()
    expect(findControlByLabel(editWrapper, 'Nama Jalur Masuk Obat').element.value).toBe('ORAL')
    expect(findControlByLabel(editWrapper, 'Objek').element.value).toBe('MDCTx000000002')
  })

  it('memvalidasi nama wajib dan memancarkan payload bersih (null pada objek kosong)', async () => {
    const wrapper = mountModal()
    const dialog = wrapper.get('[role="dialog"]')

    await dialog.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.emitted('submit')).toBeFalsy()
    expect(dialog.text()).toContain('Nama jalur masuk obat wajib diisi.')

    await findControlByLabel(dialog, 'Nama Jalur Masuk Obat').setValue('  INTRAVENOUS  ')
    await findControlByLabel(dialog, 'Objek').setValue('   ')
    await dialog.get('form').trigger('submit')
    await flushPromises()

    expect(wrapper.emitted('submit')[0][0]).toEqual({
      name: 'INTRAVENOUS',
      object_code: null,
    })
  })

  it('menampilkan error server per field dan error umum, serta mengunci tombol saat saving', async () => {
    const wrapper = mountModal({
      serverErrors: {
        name: 'Nama jalur masuk obat sudah terdaftar.',
        object_code: 'Kode objek tidak valid.',
      },
      generalError: 'Gagal menyimpan ke server.',
    })
    await flushPromises()

    const dialog = wrapper.get('[role="dialog"]')
    expect(dialog.get('[role="alert"]').text()).toContain('Gagal menyimpan ke server.')
    expect(dialog.text()).toContain('Nama jalur masuk obat sudah terdaftar.')
    expect(dialog.text()).toContain('Kode objek tidak valid.')
    expect(
      findControlByLabel(dialog, 'Nama Jalur Masuk Obat').attributes('aria-invalid'),
    ).toBe('true')

    await findButtonByText(dialog, 'Batal').trigger('click')
    expect(wrapper.emitted('close')).toHaveLength(1)

    const savingWrapper = mountModal({ saving: true })
    expect(findButtonByText(savingWrapper, 'Simpan').attributes('disabled')).toBeDefined()
  })
})
