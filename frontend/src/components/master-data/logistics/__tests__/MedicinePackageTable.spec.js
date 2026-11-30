import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import MedicinePackageTable from '../MedicinePackageTable.vue'

describe('MedicinePackageTable.vue', () => {
  const defaultProps = {
    items: [
      {
        id: 1,
        name: 'Paket Flu & Batuk',
        price: 35000,
        items: [
          { id: 101, medicine: { id: 1, name: 'Paracetamol 500mg' } },
          { id: 102, medicine: { id: 2, name: 'Dextromethorphan' } },
          { id: 103, medicine: { id: 3, name: 'Vitamin C 500mg' } },
          { id: 104, medicine: { id: 4, name: 'CTM 4mg' } },
        ],
      },
      {
        id: 2,
        name: 'Paket Kosong',
        price: 0,
        items: [],
      },
    ],
    offset: 10,
    sort: { column: 'name', direction: 'asc' },
    loading: false,
  }

  it('merender tepat 5 kolom standar, format Rupiah, chip obat +N lainnya, dan fallback —', () => {
    const wrapper = mount(MedicinePackageTable, { props: defaultProps })

    const headers = wrapper.findAll('thead th').map((th) => th.text().trim())
    expect(headers).toEqual(['No', 'Nama', 'Harga', 'Obat', 'Aksi'])

    const rows = wrapper.findAll('tbody tr')
    expect(rows[0].findAll('td')[0].text()).toBe('11')
    expect(rows[0].findAll('td')[1].text()).toBe('Paket Flu & Batuk')
    expect(rows[0].findAll('td')[2].text()).toContain('35.000')
    expect(rows[0].findAll('td')[3].text()).toContain('Paracetamol 500mg')
    expect(rows[0].findAll('td')[3].text()).toContain('+1 lainnya')

    expect(rows[1].findAll('td')[2].text()).toBe('Rp0')
    expect(rows[1].findAll('td')[3].text()).toBe('—')
  })

  it('mendukung sorting kolom Nama dan Harga lewat klik maupun keyboard (Enter / Space)', async () => {
    const wrapper = mount(MedicinePackageTable, { props: defaultProps })

    const nameTh = wrapper.findAll('thead th')[1]
    const priceTh = wrapper.findAll('thead th')[2]
    expect(nameTh.attributes('aria-sort')).toBe('ascending')
    expect(priceTh.attributes('aria-sort')).toBe('none')

    await nameTh.get('button').trigger('keydown.enter')
    await priceTh.get('button').trigger('keydown.space')

    expect(wrapper.emitted('sort')).toEqual([['name'], ['price']])
  })

  it('memancarkan edit dan delete dengan label aksesibilitas serta merender skeleton/slot kosong', async () => {
    const wrapper = mount(MedicinePackageTable, { props: defaultProps })

    await wrapper.get('button[aria-label="Edit Paket Flu & Batuk"]').trigger('click')
    await wrapper.get('button[aria-label="Hapus Paket Flu & Batuk"]').trigger('click')

    expect(wrapper.emitted('edit')[0][0]).toEqual(defaultProps.items[0])
    expect(wrapper.emitted('delete')[0][0]).toEqual(defaultProps.items[0])

    const loadingWrapper = mount(MedicinePackageTable, {
      props: { ...defaultProps, loading: true },
    })
    expect(loadingWrapper.findAll('tbody tr')).toHaveLength(5)

    const emptyWrapper = mount(MedicinePackageTable, {
      props: { ...defaultProps, items: [] },
      slots: { empty: '<p>Paket kosong</p>' },
    })
    expect(emptyWrapper.text()).toContain('Paket kosong')
  })
})
