import { computed, inject, provide, toValue } from 'vue'

export const TYPOGRAPHY_SCOPE_KEY = Symbol('bigsirsTypographyScope')

/**
 * Meneruskan scope tipografi (mis. 'pilot') ke subtree komponen UI tanpa mengubah
 * styling default halaman lain.
 *
 * @param {'default'|'pilot'} scope
 */
export function provideTypographyScope(scope = 'pilot') {
  provide(TYPOGRAPHY_SCOPE_KEY, scope)
}

/**
 * Menyelesaikan apakah komponen memakai mode tipografi pilot (opt-in via prop atau provide).
 * Menerima getter reaktif `() => props.typography` atau string agar tracking & lint bersih.
 *
 * @param {import('vue').MaybeRefOrGetter<string>} [typographyProp]
 */
export function useTypographyScope(typographyProp = '') {
  const inheritedScope = inject(TYPOGRAPHY_SCOPE_KEY, 'default')
  const scope = computed(() => toValue(typographyProp) || inheritedScope || 'default')
  const isPilot = computed(() => scope.value === 'pilot')

  return {
    scope,
    isPilot,
  }
}
