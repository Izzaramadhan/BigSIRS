import { computed, ref } from 'vue'
import { useToast } from '@/composables/core/useToast'
import { formatPageInfo } from '@/utils/pagination'

/**
 * Mengelola state modal form, dialog konfirmasi hapus, filter, paginasi,
 * dan notifikasi toast bersama untuk view CRUD master data.
 */
export function useMasterDataModalCrud({
  items,
  pagination,
  filters,
  submitting,
  fetchList,
  createItem,
  updateItem,
  deleteItem,
  messages,
  cloneOnEdit = (item) => ({ ...item }),
  formatDeleteName = (item) => item?.name || '',
}) {
  const toast = useToast()
  const formModalOpen = ref(false)
  const deleteDialogOpen = ref(false)
  const selectedItem = ref(null)
  const itemToDelete = ref(null)
  const formErrors = ref({})

  const showToast = ({ type = 'success', title, message }) => {
    if (type === 'error') toast.error(message, title || 'Gagal')
    else toast.success(message, title || 'Berhasil')
  }

  const hasActiveFilter = computed(() =>
    Object.values(filters).some((value) =>
      typeof value === 'string' ? Boolean(value) : value !== null && value !== undefined,
    ),
  )

  const pageInfo = computed(() => formatPageInfo(pagination))

  const deleteMessage = computed(() => {
    if (!itemToDelete.value) return ''
    const label = formatDeleteName(itemToDelete.value)
    return `Apakah Anda yakin ingin menghapus ${messages.deleteSubject} “${label}”? Pastikan data yang dipilih sudah benar. Data yang dihapus tidak dapat dikembalikan.`
  })

  function openAddModal() {
    selectedItem.value = null
    formErrors.value = {}
    formModalOpen.value = true
  }

  function openEditModal(item) {
    selectedItem.value = cloneOnEdit(item)
    formErrors.value = {}
    formModalOpen.value = true
  }

  function closeFormModal() {
    if (submitting.value) return
    formModalOpen.value = false
    selectedItem.value = null
    formErrors.value = {}
  }

  function openDeleteDialog(item) {
    itemToDelete.value = item
    deleteDialogOpen.value = true
  }

  function closeDeleteDialog() {
    if (submitting.value) return
    deleteDialogOpen.value = false
    itemToDelete.value = null
  }

  function handleFilter({ key, value }) {
    filters[key] = value
    pagination.current_page = 1
    fetchList()
  }

  function handleResetFilters() {
    Object.keys(filters).forEach((key) => {
      filters[key] = typeof filters[key] === 'string' ? '' : null
    })
    pagination.current_page = 1
    fetchList()
  }

  async function handleFormSubmit(payload) {
    formErrors.value = {}

    const isEditing = Boolean(selectedItem.value)
    const result = isEditing
      ? await updateItem(selectedItem.value.id, payload)
      : await createItem(payload)

    if (result.success) {
      formModalOpen.value = false
      selectedItem.value = null
      showToast({
        type: 'success',
        title: 'Berhasil',
        message: isEditing ? messages.updateSuccess : messages.createSuccess,
      })
      fetchList()
      return
    }

    const actionTitle = isEditing ? 'Gagal Memperbarui' : 'Gagal Menambahkan'
    if (result.errors || result.error?.response?.status === 422) {
      formErrors.value = result.errors || result.error?.response?.data?.errors || {}
      const fallback =
        typeof result.error === 'string'
          ? result.error
          : 'Silakan periksa kembali data yang dimasukkan.'
      showToast({
        type: 'error',
        title: actionTitle,
        message: result.error?.response?.data?.message || fallback,
      })
      return
    }

    const msg =
      typeof result.error === 'string'
        ? result.error
        : (result.error?.response?.data?.message || 'Terjadi kesalahan sistem. Silakan coba lagi.')
    formErrors.value = { general: msg }
    showToast({ type: 'error', title: actionTitle, message: msg })
  }

  async function handleDeleteConfirm() {
    if (!itemToDelete.value || submitting.value) return

    const result = await deleteItem(itemToDelete.value.id)
    if (result.success) {
      deleteDialogOpen.value = false
      itemToDelete.value = null
      showToast({
        type: 'success',
        title: 'Berhasil',
        message: messages.deleteSuccess,
      })

      if (items.value.length === 1 && pagination.current_page > 1) {
        pagination.current_page--
      }

      fetchList()
      return
    }

    const errorMessage =
      typeof result.error === 'string'
        ? result.error
        : (result.error?.response?.data?.message || messages.deleteError)
    showToast({ type: 'error', title: 'Gagal Menghapus', message: errorMessage })
  }

  return {
    formModalOpen,
    deleteDialogOpen,
    selectedItem,
    formErrors,
    hasActiveFilter,
    pageInfo,
    deleteMessage,
    showToast,
    openAddModal,
    openEditModal,
    closeFormModal,
    openDeleteDialog,
    closeDeleteDialog,
    handleFilter,
    handleResetFilters,
    handleFormSubmit,
    handleDeleteConfirm,
  }
}
