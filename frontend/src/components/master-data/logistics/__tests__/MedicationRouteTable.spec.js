import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import MedicationRouteTable from '../MedicationRouteTable.vue'

describe('MedicationRouteTable.vue', () => {
  const defaultProps = {
    items: [
      { id: 1, name: 'ORAL', object_code: 'MDCTx000000002' },
      { id: 2, name: 'INTRAVENOUS', object_code: null },
      { id: 3, name: 'TOPICAL', object_code: '\\N' },
    ],
    offset: 10,
    sort: { column: 'name', direction: 'asc' },
    loading: false,
  }

  it('merender tepat 4 kolom standar dan fallback tanda — untuk objek kosong/legacy', () => {
    const wrapper = mount(MedicationRouteTable, { props: defaultProps })

    const headers = wrapper.findAll('thead th').map((th) => th.text().trim())
    expect(headers).toEqual(['No', 'Nama Jalur Masuk', 'Objek', 'Aksi'])

    const rows = wrapper.findAll('tbody tr').map((tr) => tr.findAll('td').map((td) => td.text()))
    expect(rows[0]).toEqual(['11', 'ORAL', 'MDCTx000000002', ''])
    expect(rows[1]).toEqual(['12', 'INTRAVENOUS', '—', ''])
    expect(rows[2]).toEqual(['13', 'TOPICAL', '—', ''])
  })

  it('mendukung sorting kolom Nama Jalur Masuk dan Objek lewat klik & keyboard', async () => {
    const wrapper = mount(MedicationRouteTable, { props: defaultProps })

    const nameTh = wrapper.findAll('thead th')[1]
    const objTh = wrapper.findAll('thead th')[2]
    expect(nameTh.attributes('aria-sort')).toBe('ascending')
    expect(objTh.attributes('aria-sort')).toBe('none')

    await nameTh.get('button').trigger('keydown.enter')
    await objTh.get('button').trigger('keydown.space')

    expect(wrapper.emitted('sort')).toEqual([['name'], ['object_code']])
  })

  it('memancarkan edit/delete dengan label aksesibilitas dan merender skeleton/empty slot', async () => {
    const wrapper = mount(MedicationRouteTable, { props: defaultProps })

    await wrapper.get('button[aria-label="Edit ORAL"]').trigger('click')
    await wrapper.get('button[aria-label="Hapus ORAL"]').trigger('click')

    expect(wrapper.emitted('edit')[0][0]).toEqual(defaultProps.items[0])
    expect(wrapper.emitted('delete')[0][0]).toEqual(defaultProps.items[0])

    const loadingWrapper = mount(MedicationRouteTable, {
      props: { ...defaultProps, loading: true },
    })
    expect(loadingWrapper.findAll('tbody tr')).toHaveLength(5)

    const emptyWrapper = mount(MedicationRouteTable, {
      props: { ...defaultProps, items: [] },
      slots: { empty: '<p>Rute kosong</p>' },
    })
    expect(emptyWrapper.text()).toContain('Rute kosong')
  })
})
