import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import MedicineTable from '../MedicineTable.vue'

describe('MedicineTable.vue', () => {
  const defaultProps = {
    items: [
      {
        id: 1,
        code: 'OBT001',
        name: 'Paracetamol 500mg',
        kfa_code: '930001',
        description: 'Obat penurun panas',
        unit: { id: 1, name: 'Tablet' },
        category: { id: 1, name: 'Analgesik' },
        classification: { id: 1, name: 'Obat Bebas' },
        route: { id: 1, name: 'Oral' },
        generic: { id: 1, name: 'Paracetamol' },
      },
      {
        id: 2,
        code: null,
        name: 'Amoxicillin 500mg',
        kfa_code: null,
        description: null,
        unit: null,
        category: null,
        classification: null,
        route: null,
        generic: null,
      },
    ],
    offset: 10,
    sort: { column: 'name', direction: 'asc' },
    loading: false,
  }

  it('merender 11 kolom standar sesuai urutan dan menghitung nomor urut dari offset', () => {
    const wrapper = mount(MedicineTable, { props: defaultProps })

    const ths = wrapper.findAll('thead th')
    expect(ths.map((th) => th.text().trim())).toEqual([
      'No',
      'Kode',
      'Nama',
      'Satuan',
      'Kategori',
      'Golongan',
      'Rute',
      'Generik',
      'Kode KFA',
      'Deskripsi',
      'Aksi',
    ])

    const rows = wrapper.findAll('tbody tr')
    expect(rows).toHaveLength(2)
    expect(rows[0].findAll('td').map((td) => td.text())).toEqual([
      '11',
      'OBT001',
      'Paracetamol 500mg',
      'Tablet',
      'Analgesik',
      'Obat Bebas',
      'Oral',
      'Paracetamol',
      '930001',
      'Obat penurun panas',
      '',
    ])
    expect(rows[1].findAll('td').map((td) => td.text())).toEqual([
      '12',
      '—',
      'Amoxicillin 500mg',
      '—',
      '—',
      '—',
      '—',
      '—',
      '—',
      '—',
      '',
    ])
  })

  it('mendukung pengurutan kolom Kode dan Nama lewat klik maupun keyboard Enter dan Space', async () => {
    const wrapper = mount(MedicineTable, { props: defaultProps })

    const codeSortBtn = wrapper
      .findAll('thead button')
      .find((btn) => btn.text().trim() === 'Kode')
    const nameSortBtn = wrapper
      .findAll('thead button')
      .find((btn) => btn.text().trim() === 'Nama')

    expect(codeSortBtn).toBeTruthy()
    expect(nameSortBtn).toBeTruthy()

    await codeSortBtn.trigger('keydown.enter')
    await nameSortBtn.trigger('keydown.space')
    await nameSortBtn.trigger('click')

    expect(wrapper.emitted('sort')).toEqual([['code'], ['name'], ['name']])
  })

  it('memancarkan event edit dan delete saat tombol aksi diklik berdasarkan aria-label', async () => {
    const wrapper = mount(MedicineTable, { props: defaultProps })

    await wrapper.get('button[aria-label="Edit Paracetamol 500mg"]').trigger('click')
    await wrapper.get('button[aria-label="Hapus Paracetamol 500mg"]').trigger('click')

    expect(wrapper.emitted('edit')[0][0]).toEqual(defaultProps.items[0])
    expect(wrapper.emitted('delete')[0][0]).toEqual(defaultProps.items[0])
  })

  it('menandai aria-busy saat loading dan merender slot empty saat data kosong', () => {
    const loadingWrapper = mount(MedicineTable, {
      props: { ...defaultProps, loading: true },
    })
    expect(loadingWrapper.get('tbody').attributes('aria-busy')).toBe('true')

    const emptyWrapper = mount(MedicineTable, {
      props: { ...defaultProps, items: [] },
      slots: { empty: '<div>Slot kosong uji</div>' },
    })
    expect(emptyWrapper.text()).toContain('Slot kosong uji')
  })
})
