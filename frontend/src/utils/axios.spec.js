// @vitest-environment-options {"url": "https://bigsirs.ngrok-free.dev/"}
import { afterEach, describe, expect, it, vi } from 'vitest'

vi.mock('../router', () => ({ default: {} }))
vi.mock('../stores/auth', () => ({ useAuthStore: vi.fn() }))

afterEach(() => {
  vi.unstubAllEnvs()
  vi.resetModules()
})

describe('ngrok API requests', () => {
  it('asks ngrok to pass through API requests on the same domain', async () => {
    vi.stubEnv('VITE_API_BASE_URL', '/api/v1')
    const { default: api } = await import('./axios')

    expect(api.defaults.headers['ngrok-skip-browser-warning']).toBe('1')
  })

  it('omits the ngrok header when the API has a separate origin', async () => {
    vi.stubEnv('VITE_API_BASE_URL', 'https://api.example.test/api/v1')
    const { default: api } = await import('./axios')

    expect(api.defaults.headers['ngrok-skip-browser-warning']).toBeUndefined()
  })
})
