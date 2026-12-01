import { mount } from '@vue/test-utils'
import { afterEach, describe, expect, it } from 'vitest'
import { h } from 'vue'
import { Inbox } from 'lucide-vue-next'
import BaseBadge from '../BaseBadge.vue'
import BaseButton from '../BaseButton.vue'
import BaseDataTable from '../BaseDataTable.vue'
import BaseEmptyState from '../BaseEmptyState.vue'
import BaseField from '../BaseField.vue'
import BaseInput from '../BaseInput.vue'
import BaseListState from '../BaseListState.vue'
import BaseModal from '../BaseModal.vue'
import BasePageHeader from '../BasePageHeader.vue'
import BaseRowActions from '../BaseRowActions.vue'
import BaseSearchToolbar from '../BaseSearchToolbar.vue'
import ToastViewport from '../ToastViewport.vue'
import { useToast } from '@/composables/core/useToast'

afterEach(() => {
  document.body.innerHTML = ''
})

describe('BaseButton', () => {
  it('default type="button" agar tidak men-submit form secara tidak sengaja', () => {
    const wrapper = mount(BaseButton, { slots: { default: 'Simpan' } })
    expect(wrapper.attributes('type')).toBe('button')
  })

  it('terkunci dan aria-busy saat loading', () => {
    const wrapper = mount(BaseButton, { props: { loading: true }, slots: { default: 'Simpan' } })
    expect(wrapper.attributes('disabled')).toBeDefined()
    expect(wrapper.attributes('aria-busy')).toBe('true')
  })
})

describe('BaseField', () => {
  const mountField = (props) =>
    mount(BaseField, {
      props: { label: 'Nama Bed', ...props },
      slots: { default: (field) => h(BaseInput, field) },
    })

  it('menghubungkan label ke input dan mengekspor aria-labelledby', () => {
    const wrapper = mountField({ id: 'bed-name' })
    expect(wrapper.find('label').attributes('id')).toBe('bed-name-label')
    expect(wrapper.find('label').attributes('for')).toBe('bed-name')
    expect(wrapper.find('input').attributes('id')).toBe('bed-name')
    expect(wrapper.find('input').attributes('aria-labelledby')).toBe('bed-name-label')
  })

  it('menandai input invalid dan menautkan pesan error untuk pembaca layar', () => {
    const wrapper = mountField({ id: 'bed-name', error: 'Nama bed wajib diisi.' })
    const input = wrapper.find('input')

    expect(input.attributes('aria-invalid')).toBe('true')
    expect(input.attributes('aria-describedby')).toBe('bed-name-message')
    expect(wrapper.find('#bed-name-message').text()).toBe('Nama bed wajib diisi.')
  })
})

describe('BaseModal', () => {
  const mountModal = (props) =>
    mount(BaseModal, {
      props: { open: true, title: 'Tambah Bed', ...props },
      global: { stubs: { teleport: true } },
      attachTo: document.body,
    })

  it('dialog berlabel judulnya', () => {
    const wrapper = mountModal()
    const dialog = wrapper.find('[role="dialog"]')
    expect(wrapper.find(`#${dialog.attributes('aria-labelledby')}`).text()).toBe('Tambah Bed')
  })

  it('menutup dengan tombol Escape', async () => {
    const wrapper = mountModal()
    document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }))
    expect(wrapper.emitted('close')).toHaveLength(1)
  })

  it('persistent: Escape dan tombol tutup tidak menutup modal', async () => {
    const wrapper = mountModal({ persistent: true })
    document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }))
    await wrapper.find('button[aria-label="Tutup"]').trigger('click')
    expect(wrapper.emitted('close')).toBeUndefined()
  })
})

describe('BaseEmptyState', () => {
  it('menambahkan bingkai card hanya saat prop framed aktif', () => {
    const unframed = mount(BaseEmptyState, {
      props: { icon: Inbox, title: 'Kosong' },
    })
    expect(unframed.classes()).not.toContain('border-line')

    const framed = mount(BaseEmptyState, {
      props: { icon: Inbox, title: 'Kosong', framed: true },
    })
    expect(framed.classes()).toContain('rounded-xl')
    expect(framed.classes()).toContain('border-line')
    expect(framed.classes()).toContain('bg-surface')
  })
})

describe('BaseBadge', () => {
  it('merender slot teks dan tone warna sesuai token', () => {
    const wrapper = mount(BaseBadge, {
      props: { tone: 'success' },
      slots: { default: 'Aktif' },
    })
    expect(wrapper.text()).toBe('Aktif')
    expect(wrapper.classes()).toContain('bg-success-subtle')
    expect(wrapper.classes()).toContain('text-success-strong')
  })
})

describe('BaseSearchToolbar', () => {
  it('meneruskan v-model search dan memancarkan refresh saat tombol diklik', async () => {
    const wrapper = mount(BaseSearchToolbar, {
      props: {
        modelValue: '',
        placeholder: 'Cari kode...',
        loading: false,
      },
    })

    await wrapper.get('input[type="search"]').setValue('A00')
    expect(wrapper.emitted('update:modelValue')).toEqual([['A00']])

    await wrapper.get('button[aria-label="Muat ulang data"]').trigger('click')
    expect(wrapper.emitted('refresh')).toHaveLength(1)
  })
})

describe('BaseRowActions', () => {
  it('merender tombol edit/hapus dengan aria-label unik dan memancarkan event', async () => {
    const wrapper = mount(BaseRowActions, {
      props: {
        itemLabel: 'Poli Umum',
        showView: true,
      },
    })

    await wrapper.get('button[aria-label="Lihat Detail Poli Umum"]').trigger('click')
    await wrapper.get('button[aria-label="Edit Poli Umum"]').trigger('click')
    await wrapper.get('button[aria-label="Hapus Poli Umum"]').trigger('click')

    expect(wrapper.emitted('view')).toHaveLength(1)
    expect(wrapper.emitted('edit')).toHaveLength(1)
    expect(wrapper.emitted('delete')).toHaveLength(1)
  })
})

describe('BaseListState', () => {
  it('menampilkan error, filter kosong, dan empty awal beserta aksinya', async () => {
    const errWrapper = mount(BaseListState, {
      props: { error: 'Koneksi putus', filtered: false, emptyTitle: 'Belum ada data', addText: 'Tambah' },
    })
    expect(errWrapper.text()).toContain('Gagal memuat data')
    await errWrapper.get('button').trigger('click')
    expect(errWrapper.emitted('retry')).toHaveLength(1)

    const filterWrapper = mount(BaseListState, {
      props: { error: '', filtered: true },
    })
    expect(filterWrapper.text()).toContain('Pencarian tidak ditemukan')
    await filterWrapper.get('button').trigger('click')
    expect(filterWrapper.emitted('reset')).toHaveLength(1)

    const emptyWrapper = mount(BaseListState, {
      props: {
        error: '',
        filtered: false,
        emptyIcon: Inbox,
        emptyTitle: 'Belum ada data bed',
        addText: 'Tambah Bed',
      },
    })
    expect(emptyWrapper.text()).toContain('Belum ada data bed')
    expect(emptyWrapper.findComponent(Inbox).exists()).toBe(true)
    await emptyWrapper.get('button').trigger('click')
    expect(emptyWrapper.emitted('add')).toHaveLength(1)
  })
})

describe('Opt-in typography pilot isolation', () => {
  it('menjaga styling default saat prop typography tidak disetel', () => {
    const header = mount(BasePageHeader, {
      props: { title: 'Bed', breadcrumbs: ['Dashboard', 'Bed'] },
    })
    expect(header.classes()).not.toContain('font-nhs-pilot')
    expect(header.get('h1').classes()).toContain('text-2xl')

    const btn = mount(BaseButton, { slots: { default: 'Simpan' } })
    expect(btn.classes()).toContain('font-sans')
    expect(btn.classes()).toContain('text-sm')
    expect(btn.classes()).not.toContain('font-nhs-pilot')

    const table = mount(BaseDataTable, {
      props: {
        columns: [{ key: 'name', label: 'Nama' }],
        rows: [{ id: 1, name: 'Test' }],
        caption: 'Tabel default',
      },
    })
    expect(table.classes()).not.toContain('font-nhs-pilot')
    expect(table.get('thead th').classes()).toContain('uppercase')
  })

  it('menerapkan scope pilot termasuk ke modal Teleported dan toast opt-in saja', () => {
    const toastPilot = useToast({ typography: 'pilot' })
    const toastDefault = useToast()
    toastDefault.clear()

    toastDefault.success('Info default')
    toastPilot.success('Info pilot')

    const viewport = mount(ToastViewport)
    const toastCards = viewport.findAll('[role="status"]')
    expect(toastCards).toHaveLength(2)
    expect(toastCards[0].classes()).not.toContain('font-nhs-pilot')
    expect(toastCards[1].classes()).toContain('font-nhs-pilot')
    expect(toastCards[1].find('p').classes()).toContain('text-type-ui')

    const modal = mount(BaseModal, {
      props: { open: true, title: 'Judul Pilot', typography: 'pilot' },
      attachTo: document.body,
    })
    const dialog = document.body.querySelector('[role="dialog"]')
    expect(dialog.parentElement.className).toContain('font-nhs-pilot')
    expect(dialog.querySelector('h2').className).toContain('text-type-section')
    modal.unmount()
    toastDefault.clear()
  })
})

describe('BaseDataTable sorting', () => {
  it('mendukung pengurutan kolom via klik maupun keyboard Enter dan Space dengan aria-sort', async () => {
    const wrapper = mount(BaseDataTable, {
      props: {
        columns: [
          { key: 'code', label: 'Kode', sortable: true },
          { key: 'name', label: 'Nama', sortable: true },
          { key: 'desc', label: 'Deskripsi' },
        ],
        rows: [{ id: 1, code: 'OBT01', name: 'Paracetamol', desc: 'Demam' }],
        caption: 'Daftar uji sort',
        sortColumn: 'name',
        sortDirection: 'asc',
      },
    })

    const headers = wrapper.findAll('thead th')
    expect(headers[0].attributes('aria-sort')).toBe('none')
    expect(headers[1].attributes('aria-sort')).toBe('ascending')
    expect(headers[2].attributes('aria-sort')).toBeUndefined()

    const codeButton = wrapper.findAll('thead button').find((btn) => btn.text().includes('Kode'))
    const nameButton = wrapper.findAll('thead button').find((btn) => btn.text().includes('Nama'))

    await codeButton.trigger('keydown.enter')
    await nameButton.trigger('keydown.space')
    await codeButton.trigger('click')

    expect(wrapper.emitted('sort')).toEqual([['code'], ['name'], ['code']])

    await wrapper.setProps({ sortColumn: 'code', sortDirection: 'desc' })
    expect(wrapper.findAll('thead th')[0].attributes('aria-sort')).toBe('descending')
  })

  it('supports size="sm", hideHeader, and conditional #footer slot', async () => {
    const wrapper = mount(BaseDataTable, {
      props: {
        columns: [{ key: 'name', label: 'Nama' }],
        rows: [{ id: 1, name: 'Item A' }],
        caption: 'Tabel ringkas',
        size: 'sm',
        hideHeader: true,
      },
      slots: {
        footer: '<tr><td>Total: Rp 50.000</td></tr>',
      },
    })

    expect(wrapper.find('thead').exists()).toBe(false)
    expect(wrapper.find('table').classes()).toContain('text-xs')
    expect(wrapper.find('tfoot').text()).toContain('Total: Rp 50.000')

    await wrapper.setProps({ rows: [] })
    expect(wrapper.find('tfoot').exists()).toBe(false)
  })
})

describe('BaseModal xl size', () => {
  it('supports size="xl" with max-w-6xl panel styling', () => {
    const modal = mount(BaseModal, {
      props: { open: true, title: 'Faktur XL', size: 'xl' },
      attachTo: document.body,
    })
    const dialog = document.body.querySelector('[role="dialog"]')
    expect(dialog).not.toBeNull()
    expect(dialog.className).toContain('max-w-6xl')
    modal.unmount()
  })
})
