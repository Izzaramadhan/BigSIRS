import { describe, expect, it } from 'vitest'
import { EMPTY } from '../logistics.helpers'
import {
  calculatePackageTotal,
  createMedicinePackageForm,
  createPackageItemFromMedicine,
  formatPackageName,
  formatPackagePrice,
  formatPackageSummary,
  getPackageMedicineNames,
  normalizePackageItems,
  PACKAGE_NAME_MAX_LENGTH,
  recalculatePackageItem,
  resolveMedicinePrice,
  toMedicinePackagePayload,
  validateMedicinePackageForm,
} from '../medicine-package.helpers'

describe('medicine-package.helpers', () => {
  it('memformat nama, harga Rupiah, dan daftar nama obat dalam paket', () => {
    const pkg = {
      name: '  Paket Flu Dewasa  ',
      price: 35000,
      items: [
        { medicine: { name: 'Paracetamol' } },
        { medicine_name: 'Vitamin C' },
        { medicine: null },
      ],
    }

    expect(formatPackageName(pkg)).toBe('Paket Flu Dewasa')
    expect(formatPackageName({})).toBe(EMPTY)
    expect(formatPackageSummary(pkg)).toBe('Paket Flu Dewasa')
    expect(formatPackagePrice(pkg)).toBe('Rp35.000')
    expect(getPackageMedicineNames(pkg)).toEqual(['Paracetamol', 'Vitamin C'])
    expect(getPackageMedicineNames(null)).toEqual([])
  })

  it('menyelesaikan harga satuan, normalisasi item edit, dan kalkulasi subtotal/total paket', () => {
    expect(resolveMedicinePrice({ selling_price_per_unit: 2251.7 })).toEqual({
      hasValidPrice: true,
      value: 2251.7,
    })
    expect(resolveMedicinePrice({ unit_price: null, price: 4500 })).toEqual({
      hasValidPrice: true,
      value: 4500,
    })
    expect(resolveMedicinePrice({ selling_price_per_unit: null })).toEqual({
      hasValidPrice: false,
      value: null,
    })

    // Saat edit, snapshot unit_price item diprioritaskan daripada harga master medicine
    expect(
      resolveMedicinePrice(
        { unit_price: 5000, medicine: { selling_price_per_unit: 9000 } },
        { preferSnapshot: true },
      ),
    ).toEqual({ hasValidPrice: true, value: 5000 })

    const normalized = normalizePackageItems([
      {
        medicine_id: 1,
        medicine: { name: 'Amoxan Drop', unit: { name: 'Botol' } },
        quantity: 2,
        unit_price: 2251.7,
        subtotal: 4503.4,
      },
      {
        medicine_id: 2,
        quantity: 0,
      },
    ])
    expect(normalized).toEqual([
      {
        medicine_id: 1,
        medicine_name: 'Amoxan Drop',
        medicine_unit: 'Botol',
        quantity: 2,
        unit_price: 2251.7,
        subtotal: 4503.4,
        has_no_price: false,
      },
      {
        medicine_id: 2,
        medicine_name: 'Obat #2',
        medicine_unit: '',
        quantity: 1,
        unit_price: 0,
        subtotal: 0,
        has_no_price: true,
      },
    ])

    const added = createPackageItemFromMedicine({
      id: 7,
      name: 'Ibuprofen',
      selling_price_per_unit: null,
      unit: { name: 'Tablet' },
    })
    expect(added).toEqual({
      medicine_id: 7,
      medicine_name: 'Ibuprofen',
      medicine_unit: 'Tablet',
      quantity: 1,
      unit_price: null,
      subtotal: 0,
      has_no_price: true,
    })

    added.quantity = 3
    added.unit_price = 1500.25
    recalculatePackageItem(added)
    expect(added.subtotal).toBe(4500.75)
    expect(added.has_no_price).toBe(false)
    expect(calculatePackageTotal([added, { subtotal: 1000 }])).toBe(5500.75)
  })

  it('menginisialisasi form paket, memvalidasi item/harga, dan menyusun payload bersih', () => {
    expect(createMedicinePackageForm()).toEqual({
      name: '',
      price: 0,
      quantity: 0,
      description: '',
      items: [],
    })

    expect(
      validateMedicinePackageForm({
        name: '  ',
        price: -100,
        items: [],
      }),
    ).toEqual({
      name: 'Nama paket obat wajib diisi.',
      items: 'Paket obat harus memiliki minimal satu item obat.',
      price: 'Harga paket tidak boleh negatif.',
    })

    expect(
      validateMedicinePackageForm({
        name: 'p'.repeat(PACKAGE_NAME_MAX_LENGTH + 1),
        price: 1000,
        items: [
          { medicine_id: 1, quantity: 0, unit_price: null },
          { medicine_id: 2, quantity: 2, unit_price: -50 },
        ],
      }),
    ).toEqual({
      name: `Nama paket obat maksimal ${PACKAGE_NAME_MAX_LENGTH} karakter.`,
      'items.0.quantity': 'Jumlah obat harus lebih dari 0.',
      'items.0.unit_price': 'Harga satuan obat belum tersedia atau wajib diisi.',
      'items.1.unit_price': 'Harga satuan tidak boleh negatif.',
    })

    expect(
      toMedicinePackagePayload({
        name: '  Paket Sehat  ',
        price: 15000,
        quantity: '',
        description: '  ',
        items: [
          { medicine_id: 1, quantity: 3, unit_price: 5000, subtotal: 15000 },
        ],
      }),
    ).toEqual({
      name: 'Paket Sehat',
      price: 15000,
      quantity: 0,
      description: null,
      items: [{ medicine_id: 1, quantity: 3, unit_price: 5000, subtotal: 15000 }],
    })
  })
})
