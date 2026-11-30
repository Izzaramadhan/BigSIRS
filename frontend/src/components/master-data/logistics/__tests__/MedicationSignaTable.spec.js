import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import MedicationSignaTable from '../MedicationSignaTable.vue'

describe('MedicationSignaTable.vue', () => {
  const defaultProps = {
    items: [
      { id: 1, name: '3 x 1 sehari' },
      { id: 2, name: '' },
    ],
    offset: 10,
    sort: { column: 'name', direction: 'asc' },
    loading: false,
  }

  it('merender tepat 3 kolom standar dan fallback tanda — untuk nama kosong', () => {
    const wrapper = mount(MedicationSignaTable, { props: defaultProps })

    const headers = wrapper.findAll('thead th').map((th) => th.text().trim())
    expect(headers).toEqual(['No', 'Nama', 'Aksi'])

    const rows = wrapper.findAll('tbody tr').map((tr) => tr.findAll('td').map((td) => td.text()))
    expect(rows[0]).toEqual(['11', '3 x 1 sehari', ''])
    expect(rows[1]).toEqual(['12', '—', ''])
  })

  it('mendukung sorting kolom Nama lewat klik dan keyboard (Enter / Space)', async () => {
    const wrapper = mount(MedicationSignaTable, { props: defaultProps })

    const nameTh = wrapper.findAll('thead th')[1]
    expect(nameTh.attributes('aria-sort')).toBe('ascending')

    const sortBtn = nameTh.get('button')
    await sortBtn.trigger('click')
    await sortBtn.trigger('keydown.enter')
    await sortBtn.trigger('keydown.space')

    expect(wrapper.emitted('sort')).toEqual([['name'], ['name'], ['name']])
  })

  it('memancarkan edit dan delete serta merender skeleton/slot kosong', async () => {
    const wrapper = mount(MedicationSignaTable, { props: defaultProps })

    await wrapper.get('button[aria-label="Edit 3 x 1 sehari"]').trigger('click')
    await wrapper.get('button[aria-label="Hapus 3 x 1 sehari"]').trigger('click')

    expect(wrapper.emitted('edit')[0][0]).toEqual(defaultProps.items[0])
    expect(wrapper.emitted('delete')[0][0]).toEqual(defaultProps.items[0])

    const loadingWrapper = mount(MedicationSignaTable, {
      props: { ...defaultProps, loading: true },
    })
    expect(loadingWrapper.findAll('tbody tr')).toHaveLength(5)

    const emptyWrapper = mount(MedicationSignaTable, {
      props: { ...defaultProps, items: [] },
      slots: { empty: '<p>Signa kosong</p>' },
    })
    expect(emptyWrapper.text()).toContain('Signa kosong')
  })
})
