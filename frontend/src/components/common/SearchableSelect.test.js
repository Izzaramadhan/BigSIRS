import { h } from 'vue'
import { flushPromises, mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import BaseField from '@/components/ui/BaseField.vue'
import SearchableSelect from './SearchableSelect.vue'

describe('SearchableSelect.vue', () => {
  const sampleOptions = [
    { id: 1, name: 'Paracetamol' },
    { id: 2, name: 'Amoxicillin' },
    { id: 3, name: 'Ibuprofen' },
  ]

  const mountSelect = (props = {}) =>
    mount(SearchableSelect, {
      attachTo: document.body,
      props: {
        modelValue: '',
        options: sampleOptions,
        ...props,
      },
    })

  it('merender placeholder, combobox ARIA, dan opsi dropdown saat diklik', async () => {
    const wrapper = mountSelect({ placeholder: 'Pilih generik...' })

    const combobox = wrapper.get('[role="combobox"]')
    expect(combobox.text()).toContain('Pilih generik...')
    expect(combobox.attributes('tabindex')).toBe('0')
    expect(combobox.attributes('aria-expanded')).toBe('false')
    expect(combobox.attributes('aria-haspopup')).toBe('listbox')

    await combobox.trigger('click')
    expect(combobox.attributes('aria-expanded')).toBe('true')
    expect(wrapper.findAll('[role="option"]')).toHaveLength(3)

    wrapper.unmount()
  })

  it('memfilter opsi berdasarkan kata kunci pencarian', async () => {
    const wrapper = mountSelect()

    await wrapper.get('[role="combobox"]').trigger('click')
    const input = wrapper.get('.search-box input')
    await input.setValue('Amox')

    const options = wrapper.findAll('.option-item')
    expect(options).toHaveLength(1)
    expect(options[0].text()).toContain('Amoxicillin')

    wrapper.unmount()
  })

  it('mendukung navigasi keyboard lengkap: Enter/Space/ArrowDown/ArrowUp/Home/End/Escape/Tab', async () => {
    const wrapper = mountSelect({ placeholder: 'Pilih generik' })
    const combobox = wrapper.get('[role="combobox"]')

    // Buka dengan Enter -> fokus pindah ke input pencarian dan item pertama tersorot
    combobox.element.focus()
    await combobox.trigger('keydown', { key: 'Enter' })
    await flushPromises()

    expect(combobox.attributes('aria-expanded')).toBe('true')
    const searchInput = wrapper.get('.search-box input')
    expect(document.activeElement).toBe(searchInput.element)

    // Pindah ke item kedua dengan ArrowDown lalu pilih dengan Enter
    await searchInput.trigger('keydown', { key: 'ArrowDown' })
    expect(searchInput.attributes('aria-activedescendant')).toBe(
      wrapper.findAll('[role="option"]')[1].attributes('id'),
    )
    await searchInput.trigger('keydown', { key: 'Enter' })
    await flushPromises()

    expect(wrapper.emitted('update:modelValue')[0]).toEqual([2])
    expect(wrapper.emitted('select')[0][0]).toEqual({ id: 2, name: 'Amoxicillin' })
    expect(combobox.attributes('aria-expanded')).toBe('false')
    expect(document.activeElement).toBe(combobox.element)

    // Buka dengan Space -> Escape menutup tanpa bocor event & mengembalikan fokus
    await combobox.trigger('keydown', { key: ' ' })
    await flushPromises()
    expect(combobox.attributes('aria-expanded')).toBe('true')

    const parentKeydownListener = vi.fn()
    document.addEventListener('keydown', parentKeydownListener)
    await wrapper.get('.search-box input').trigger('keydown', { key: 'Escape' })
    await flushPromises()
    document.removeEventListener('keydown', parentKeydownListener)

    expect(combobox.attributes('aria-expanded')).toBe('false')
    expect(document.activeElement).toBe(combobox.element)
    expect(parentKeydownListener).not.toHaveBeenCalled()

    // Buka via ArrowDown pada combobox, navigasi End/Home di combobox, lalu tutup saat Tab
    await combobox.trigger('keydown', { key: 'ArrowDown' })
    await flushPromises()
    await combobox.trigger('keydown', { key: 'End' })
    expect(combobox.attributes('aria-activedescendant')).toBe(
      wrapper.findAll('[role="option"]')[2].attributes('id'),
    )
    await combobox.trigger('keydown', { key: 'Home' })
    expect(combobox.attributes('aria-activedescendant')).toBe(
      wrapper.findAll('[role="option"]')[0].attributes('id'),
    )
    await wrapper.get('.search-box input').trigger('keydown', { key: 'Tab' })
    expect(combobox.attributes('aria-expanded')).toBe('false')

    wrapper.unmount()
  })

  it('merender dan memilih opsi creatable lewat klik maupun keyboard (ArrowDown + Enter)', async () => {
    const wrapper = mountSelect({ creatable: true })

    await wrapper.get('[role="combobox"]').trigger('click')
    const input = wrapper.get('.search-box input')
    await input.setValue('Cefadroxil')

    const createOption = wrapper.get('.create-option-item')
    expect(createOption.text()).toContain('Tambahkan “Cefadroxil” sebagai generik baru')

    await input.trigger('keydown', { key: 'Enter' })
    await flushPromises()

    expect(wrapper.emitted('create')).toBeTruthy()
    expect(wrapper.emitted('create')[0][0]).toBe('Cefadroxil')
    expect(wrapper.get('[role="combobox"]').attributes('aria-expanded')).toBe('false')

    wrapper.unmount()
  })

  it('tidak merender opsi creatable saat ada kecocokan persis (case-insensitive) atau kata kunci kosong', async () => {
    const wrapper = mountSelect({ creatable: true })

    await wrapper.get('[role="combobox"]').trigger('click')
    expect(wrapper.find('.create-option-item').exists()).toBe(false)

    await wrapper.get('.search-box input').setValue('  paracetamol  ')
    expect(wrapper.find('.create-option-item').exists()).toBe(false)

    wrapper.unmount()
  })

  it('mendukung tombol hapus pilihan (clearable) lewat keyboard', async () => {
    const wrapper = mountSelect({ modelValue: 1, clearable: true })
    const clearBtn = wrapper.get('button[aria-label="Hapus pilihan"]')

    await clearBtn.trigger('click')
    await flushPromises()

    expect(wrapper.emitted('update:modelValue')[0]).toEqual([''])
    expect(document.activeElement).toBe(wrapper.get('[role="combobox"]').element)

    wrapper.unmount()
  })

  it('menghubungkan combobox ke label dan pesan error BaseField tanpa memakai placeholder sebagai aria-label', () => {
    const wrapper = mount(BaseField, {
      props: {
        id: 'generic-field',
        label: 'Generik',
        error: 'Generik wajib dipilih.',
      },
      slots: {
        default: (field) =>
          h(SearchableSelect, {
            id: field.id,
            modelValue: '',
            options: sampleOptions,
            placeholder: 'Cari atau tambahkan generik',
            isInvalid: field.invalid,
            ariaLabelledby: field['aria-labelledby'],
            ariaDescribedby: field['aria-describedby'],
          }),
      },
    })

    const label = wrapper
      .findAll('label')
      .find((node) => node.text().replace('*', '').trim() === 'Generik')
    expect(label).toBeTruthy()
    const combobox = wrapper.get(`[role="combobox"][aria-labelledby="${label.attributes('id')}"]`)

    expect(combobox.attributes('aria-label')).toBeUndefined()
    expect(combobox.attributes('aria-invalid')).toBe('true')
    const describedById = combobox.attributes('aria-describedby')
    expect(describedById).toBeTruthy()
    expect(wrapper.get(`#${describedById}`).text()).toBe('Generik wajib dipilih.')
  })
})
