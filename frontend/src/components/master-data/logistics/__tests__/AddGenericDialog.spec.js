import { flushPromises, mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import AddGenericDialog from '../AddGenericDialog.vue'

const findButtonByText = (wrapper, text) =>
  wrapper.findAll('button').find((btn) => btn.text().trim() === text)

const findInputByLabel = (wrapper, labelText) => {
  const label = wrapper
    .findAll('label')
    .find((node) => node.text().replace('*', '').trim() === labelText)
  return wrapper.get(`[id="${label.attributes('for')}"]`)
}

describe('AddGenericDialog.vue', () => {
  const mountDialog = (props = {}) =>
    mount(AddGenericDialog, {
      props: {
        open: true,
        initialName: 'Amoxicillin Forte',
        saving: false,
        errorMessage: '',
        ...props,
      },
      global: {
        stubs: {
          Teleport: true,
        },
      },
    })

  it('merender judul dialog, informasi nama awal, dan input berlabel Nama Generik', async () => {
    const wrapper = mountDialog({ initialName: 'Paracetamol Drop' })
    await flushPromises()

    const dialog = wrapper.get('[role="dialog"]')
    expect(dialog.get('h2').text()).toBe('Tambah Generik Baru')
    expect(dialog.text()).toContain(
      'Data generik “Paracetamol Drop” belum tersedia. Tambahkan sebagai data generik baru?',
    )
    expect(findInputByLabel(dialog, 'Nama Generik').element.value).toBe('Paracetamol Drop')
  })

  it('memancarkan close saat tombol Batal atau tombol Tutup diklik', async () => {
    const wrapper = mountDialog()
    await flushPromises()

    await findButtonByText(wrapper, 'Batal').trigger('click')
    await wrapper.get('button[aria-label="Tutup"]').trigger('click')

    expect(wrapper.emitted('close')).toHaveLength(2)
  })

  it('memvalidasi nama kosong dan menampilkan pesan error tanpa submit', async () => {
    const wrapper = mountDialog()
    await flushPromises()

    await findInputByLabel(wrapper, 'Nama Generik').setValue('   ')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(wrapper.emitted('submit')).toBeFalsy()
    expect(wrapper.text()).toContain('Nama generik wajib diisi.')
  })

  it('menormalkan spasi dan memancarkan submit', async () => {
    const wrapper = mountDialog({ initialName: '  Asam   Mefenamat  ' })
    await flushPromises()

    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(wrapper.emitted('submit')).toEqual([['Asam Mefenamat']])
  })

  it('menampilkan error backend dan mengunci tombol selama proses saving', async () => {
    const errorWrapper = mountDialog({
      errorMessage: 'Nama generik sudah terdaftar.',
    })
    await flushPromises()

    expect(errorWrapper.text()).toContain('Nama generik sudah terdaftar.')
    expect(findInputByLabel(errorWrapper, 'Nama Generik').attributes('aria-invalid')).toBe('true')

    const savingWrapper = mountDialog({ saving: true })
    await flushPromises()

    expect(findButtonByText(savingWrapper, 'Menyimpan…').attributes('disabled')).toBeDefined()
    expect(findButtonByText(savingWrapper, 'Batal').attributes('disabled')).toBeDefined()
  })
})
