import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import MedicineCategoryTable from '../MedicineCategoryTable.vue'

describe('MedicineCategoryTable.vue', () => {
  const defaultProps = {
    items: [
      { id: 1, name: 'Analgesik', description: 'Obat pereda nyeri' },
      { id: 2, name: 'Antibiotik', description: null },
      { id: 3, name: 'Antipiretik', description: '' },
    ],
    offset: 10,
    sort: { column: 'name', direction: 'asc' },
    loading: false,
  }

  it('merender tepat 4 kolom standar dan fallback tanda — untuk deskripsi kosong', () => {
    const wrapper = mount(MedicineCategoryTable, { props: defaultProps })

    const headers = wrapper.findAll('thead th').map((th) => th.text().trim())
    expect(headers).toEqual(['No', 'Nama', 'Deskripsi', 'Aksi'])

    const rows = wrapper.findAll('tbody tr').map((tr) => tr.findAll('td').map((td) => td.text()))
    expect(rows[0]).toEqual(['11', 'Analgesik', 'Obat pereda nyeri', ''])
    expect(rows[1]).toEqual(['12', 'Antibiotik', '—', ''])
    expect(rows[2]).toEqual(['13', 'Antipiretik', '—', ''])
  })

  it('mendukung sorting kolom Nama lewat klik dan keyboard (Enter / Space)', async () => {
    const wrapper = mount(MedicineCategoryTable, { props: defaultProps })

    const nameTh = wrapper.findAll('thead th')[1]
    expect(nameTh.attributes('aria-sort')).toBe('ascending')

    const sortBtn = nameTh.get('button')
    await sortBtn.trigger('click')
    await sortBtn.trigger('keydown.enter')
    await sortBtn.trigger('keydown.space')

    expect(wrapper.emitted('sort')).toEqual([['name'], ['name'], ['name']])
  })

  it('memancarkan edit dan delete dengan label aksesibilitas dan merender skeleton/slot kosong', async () => {
    const wrapper = mount(MedicineCategoryTable, { props: defaultProps })

    await wrapper.get('button[aria-label="Edit Analgesik"]').trigger('click')
    await wrapper.get('button[aria-label="Hapus Analgesik"]').trigger('click')

    expect(wrapper.emitted('edit')[0][0]).toEqual(defaultProps.items[0])
    expect(wrapper.emitted('delete')[0][0]).toEqual(defaultProps.items[0])

    const loadingWrapper = mount(MedicineCategoryTable, {
      props: { ...defaultProps, loading: true },
    })
    expect(loadingWrapper.findAll('tbody tr')).toHaveLength(5)
    expect(loadingWrapper.get('tbody').attributes('aria-busy')).toBe('true')

    const emptyWrapper = mount(MedicineCategoryTable, {
      props: { ...defaultProps, items: [] },
      slots: { empty: '<p>Kategori kosong</p>' },
    })
    expect(emptyWrapper.text()).toContain('Kategori kosong')
  })
})
