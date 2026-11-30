import { computed, nextTick, ref, toValue, useId } from 'vue'
import { useBaseFieldContext } from './useBaseFieldContext'

/**
 * Composable pola ARIA combobox bersama (`role="combobox"`, `role="listbox"`,
 * `aria-expanded`, `aria-controls`, `aria-activedescendant`, scroll opsi aktif,
 * navigasi keyboard, dan tautan konteks `BaseField`).
 *
 * @param {object} [config]
 */
export function useCombobox(config = {}) {
  const {
    id = () => '',
    isOpen = () => false,
    optionCount = () => 0,
    disabled = () => false,
    invalid = () => false,
    ariaLabel = () => '',
    ariaLabelledby = () => '',
    ariaDescribedby = () => '',
    placeholder = () => '',
    resolveCustomActiveId = null,
  } = config

  const fieldContext = useBaseFieldContext()

  const matchesFieldContext = computed(() => {
    const resolvedId = toValue(id)
    return fieldContext ? !resolvedId || resolvedId === toValue(fieldContext.controlId) : false
  })

  const effectiveAriaLabelledby = computed(
    () =>
      toValue(ariaLabelledby) ||
      (matchesFieldContext.value ? toValue(fieldContext.labelId) : '') ||
      undefined,
  )

  const effectiveAriaDescribedby = computed(
    () =>
      toValue(ariaDescribedby) ||
      (matchesFieldContext.value ? toValue(fieldContext.describedById) : '') ||
      undefined,
  )

  const effectiveInvalid = computed(
    () =>
      Boolean(toValue(invalid)) ||
      (matchesFieldContext.value && Boolean(toValue(fieldContext.invalid))),
  )

  const effectiveAriaLabel = computed(() =>
    effectiveAriaLabelledby.value ? undefined : toValue(ariaLabel) || toValue(placeholder) || undefined,
  )

  const uid = useId()
  const comboboxId = `${uid}-combobox`
  const listboxId = `${uid}-listbox`
  const optionId = (index) => `${uid}-option-${index}`

  const activeIndex = ref(-1)
  const optionRefs = ref([])

  const activeDescendantId = computed(() => {
    if (!toValue(isOpen) || activeIndex.value < 0) return undefined
    const count = Number(toValue(optionCount)) || 0
    if (activeIndex.value < count) return optionId(activeIndex.value)
    if (typeof resolveCustomActiveId === 'function') {
      return resolveCustomActiveId(activeIndex.value)
    }
    return undefined
  })

  const setOptionRef = (index, el) => {
    if (el) {
      optionRefs.value[index] = el
    }
  }

  const resetOptionRefs = () => {
    optionRefs.value = []
  }

  const scrollActiveOptionIntoView = () => {
    nextTick(() => {
      if (activeIndex.value < 0) return
      const target = optionRefs.value[activeIndex.value]
      if (target && typeof target.scrollIntoView === 'function') {
        target.scrollIntoView({ block: 'nearest' })
      }
    })
  }

  const setHighlight = (index) => {
    activeIndex.value = index
    if (index >= 0) {
      scrollActiveOptionIntoView()
    }
  }

  const resetHighlight = () => {
    activeIndex.value = -1
  }

  const moveHighlight = (delta, explicitTotal) => {
    const count = Number(explicitTotal ?? toValue(optionCount)) || 0
    if (count <= 0) {
      activeIndex.value = -1
      return
    }
    if (activeIndex.value < 0) {
      activeIndex.value = delta > 0 ? 0 : count - 1
    } else {
      activeIndex.value = (activeIndex.value + delta + count) % count
    }
    scrollActiveOptionIntoView()
  }

  const comboboxAriaAttrs = computed(() => ({
    role: 'combobox',
    'aria-expanded': toValue(isOpen) ? 'true' : 'false',
    'aria-controls': listboxId,
    'aria-haspopup': 'listbox',
    'aria-activedescendant': activeDescendantId.value,
    'aria-invalid': effectiveInvalid.value || undefined,
    'aria-disabled': toValue(disabled) || undefined,
    'aria-labelledby': effectiveAriaLabelledby.value,
    'aria-describedby': effectiveAriaDescribedby.value,
    'aria-label': effectiveAriaLabel.value,
  }))

  const inputComboboxAriaAttrs = computed(() => ({
    ...comboboxAriaAttrs.value,
    'aria-autocomplete': 'list',
  }))

  /**
   * Tangani navigasi keyboard untuk inline `<input role="combobox">` editable.
   */
  const handleEditableInputKeydown = (
    event,
    {
      canOpen = false,
      totalCount = Number(toValue(optionCount)) || 0,
      onOpen,
      onClose,
      onSelect,
    } = {},
  ) => {
    if (toValue(disabled)) return

    if (!toValue(isOpen)) {
      if (event.key === 'ArrowDown' && canOpen) {
        event.preventDefault()
        onOpen?.({ preferLast: false })
        if (totalCount > 0 && activeIndex.value < 0) {
          setHighlight(0)
        }
      } else if (event.key === 'ArrowUp' && canOpen) {
        event.preventDefault()
        onOpen?.({ preferLast: true })
        if (totalCount > 0) {
          setHighlight(totalCount - 1)
        }
      }
      return
    }

    switch (event.key) {
      case 'ArrowDown':
        event.preventDefault()
        moveHighlight(1, totalCount)
        break
      case 'ArrowUp':
        event.preventDefault()
        moveHighlight(-1, totalCount)
        break
      case 'Enter':
        if (activeIndex.value >= 0 && activeIndex.value < totalCount) {
          event.preventDefault()
          onSelect?.(activeIndex.value)
        }
        break
      case 'Escape':
        event.preventDefault()
        event.stopPropagation()
        onClose?.()
        break
      case 'Tab':
        onClose?.()
        break
    }
  }

  return {
    effectiveAriaLabelledby,
    effectiveAriaDescribedby,
    effectiveInvalid,
    effectiveAriaLabel,
    uid,
    comboboxId,
    listboxId,
    optionId,
    activeIndex,
    optionRefs,
    activeDescendantId,
    comboboxAriaAttrs,
    inputComboboxAriaAttrs,
    setOptionRef,
    resetOptionRefs,
    scrollActiveOptionIntoView,
    setHighlight,
    resetHighlight,
    moveHighlight,
    handleEditableInputKeydown,
  }
}
