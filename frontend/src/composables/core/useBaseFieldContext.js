import { inject } from 'vue'

export const BASE_FIELD_CONTEXT_KEY = Symbol('baseFieldContext')

/**
 * Mengambil konteks BaseField terdekat (jika kontrol dirender di dalam slot BaseField).
 */
export function useBaseFieldContext() {
  return inject(BASE_FIELD_CONTEXT_KEY, null)
}
