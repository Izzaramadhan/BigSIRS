import { beforeEach, describe, expect, it, vi } from 'vitest'
import http from '@/utils/axios'
import { billingService } from '../billing.service'

vi.mock('@/utils/axios', () => ({
  default: {
    get: vi.fn(),
  },
}))

describe('billing.service', () => {
  beforeEach(() => {
    vi.clearAllMocks()
  })

  it('unwraps paginated billing list response cleanly via list and getBillings', async () => {
    http.get.mockResolvedValueOnce({
      data: {
        data: [{ id: 101, visit_id: 101 }],
        meta: { current_page: 1, last_page: 1, per_page: 10, total: 1, from: 1, to: 1 },
      },
    })

    const res = await billingService.getBillings({ page: 1, per_page: 10 })
    expect(http.get).toHaveBeenCalledWith('/billings', { params: { page: 1, per_page: 10 } })
    expect(res.data).toHaveLength(1)
    expect(res.meta.total).toBe(1)
  })

  it('unwraps single visit billing detail response via get and getBilling', async () => {
    http.get.mockResolvedValueOnce({
      data: { data: { visit_id: 2101, verified_subtotal: 150000 } },
    })

    const res = await billingService.getBilling(2101)
    expect(http.get).toHaveBeenCalledWith('/billings/2101')
    expect(res.data.visit_id).toBe(2101)
  })
})
