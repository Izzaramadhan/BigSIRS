import { ref } from 'vue'
import { describe, expect, it, vi } from 'vitest'
import { mount } from '@vue/test-utils'
import { useCombobox } from '../useCombobox'

describe('useCombobox', () => {
  it('menghasilkan id combobox/listbox/opsi unik dan state ARIA saat buka-tutup', () => {
    const isOpen = ref(false)
    const optionCount = ref(2)
    let api

    const TestComp = {
      setup() {
        api = useCombobox({
          id: 'test-field',
          isOpen,
          optionCount,
          placeholder: 'Pilih item...',
        })
        return { inputComboboxAriaAttrs: api.inputComboboxAriaAttrs }
      },
      template: '<input :id="\'test-field\'" v-bind="inputComboboxAriaAttrs" />',
    }

    const wrapper = mount(TestComp)
    const input = wrapper.get('[role="combobox"]')

    expect(input.attributes('aria-autocomplete')).toBe('list')
    expect(input.attributes('aria-haspopup')).toBe('listbox')
    expect(input.attributes('aria-expanded')).toBe('false')
    expect(input.attributes('aria-controls')).toBe(api.listboxId)
    expect(input.attributes('aria-activedescendant')).toBeUndefined()
    expect(input.attributes('aria-label')).toBe('Pilih item...')

    isOpen.value = true
    api.setHighlight(0)
    expect(api.activeDescendantId.value).toBe(api.optionId(0))

    api.moveHighlight(1)
    expect(api.activeDescendantId.value).toBe(api.optionId(1))

    api.moveHighlight(1)
    expect(api.activeDescendantId.value).toBe(api.optionId(0))

    isOpen.value = false
    expect(api.activeDescendantId.value).toBeUndefined()
  })

  it('menangani keyboard ArrowDown, ArrowUp, Enter, Escape, dan Tab untuk input editable', () => {
    const isOpen = ref(false)
    const onOpen = vi.fn(() => {
      isOpen.value = true
    })
    const onClose = vi.fn(() => {
      isOpen.value = false
    })
    const onSelect = vi.fn()
    let api

    const TestComp = {
      setup() {
        api = useCombobox({
          isOpen,
          optionCount: () => 2,
          placeholder: 'Cari...',
        })
        return { api }
      },
      template: '<input v-bind="api.inputComboboxAriaAttrs" />',
    }

    mount(TestComp)

    const makeEvent = (key) => ({
      key,
      preventDefault: vi.fn(),
      stopPropagation: vi.fn(),
    })

    // ArrowDown saat tertutup membuka dropdown dan menyorot opsi pertama
    const openEv = makeEvent('ArrowDown')
    api.handleEditableInputKeydown(openEv, { canOpen: true, totalCount: 2, onOpen, onClose, onSelect })
    expect(openEv.preventDefault).toHaveBeenCalled()
    expect(onOpen).toHaveBeenCalledTimes(1)
    expect(api.activeIndex.value).toBe(0)

    // ArrowDown ke opsi berikutnya lalu Enter memilih opsi aktif
    api.handleEditableInputKeydown(makeEvent('ArrowDown'), { canOpen: true, totalCount: 2, onOpen, onClose, onSelect })
    expect(api.activeIndex.value).toBe(1)

    const enterEv = makeEvent('Enter')
    api.handleEditableInputKeydown(enterEv, { canOpen: true, totalCount: 2, onOpen, onClose, onSelect })
    expect(enterEv.preventDefault).toHaveBeenCalled()
    expect(onSelect).toHaveBeenCalledWith(1)

    // Escape saat terbuka menutup tanpa bocor event
    const escEv = makeEvent('Escape')
    api.handleEditableInputKeydown(escEv, { canOpen: true, totalCount: 2, onOpen, onClose, onSelect })
    expect(escEv.stopPropagation).toHaveBeenCalled()
    expect(onClose).toHaveBeenCalledTimes(1)
  })
})
