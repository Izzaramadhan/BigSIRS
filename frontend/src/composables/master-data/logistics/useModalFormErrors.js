import { computed, ref, watch } from 'vue'

/**
 * Menggabungkan validasi sisi klien dan error 422 dari server pada form modal,
 * serta membersihkan error per field saat pengguna menyunting nilainya.
 *
 * @param {object} form reactive form object
 * @param {() => Record<string, string>|undefined} serverErrorsGetter
 */
export function useModalFormErrors(form, serverErrorsGetter) {
  const clientErrors = ref({})
  const serverFieldErrors = ref({})
  let isSyncing = false

  const errors = computed(() => ({
    ...serverFieldErrors.value,
    ...clientErrors.value,
  }))

  function clearFieldError(field) {
    if (isSyncing) return
    if (clientErrors.value[field]) {
      const next = { ...clientErrors.value }
      delete next[field]
      clientErrors.value = next
    }
    if (serverFieldErrors.value[field]) {
      const nextServer = { ...serverFieldErrors.value }
      delete nextServer[field]
      serverFieldErrors.value = nextServer
    }
  }

  function clearErrors() {
    clientErrors.value = {}
    const current = serverErrorsGetter()
    serverFieldErrors.value = current ? { ...current } : {}
  }

  function syncForm(assignFn) {
    isSyncing = true
    try {
      assignFn()
    } finally {
      isSyncing = false
    }
    clearErrors()
  }

  function setClientErrors(nextErrors) {
    clientErrors.value = nextErrors ? { ...nextErrors } : {}
  }

  watch(
    serverErrorsGetter,
    (nextErrors) => {
      serverFieldErrors.value = nextErrors ? { ...nextErrors } : {}
    },
    { immediate: true, deep: true },
  )

  for (const field of Object.keys(form)) {
    watch(
      () => form[field],
      () => clearFieldError(field),
      { flush: 'sync' },
    )
  }

  return {
    clientErrors,
    serverFieldErrors,
    errors,
    setClientErrors,
    clearErrors,
    clearFieldError,
    syncForm,
  }
}
