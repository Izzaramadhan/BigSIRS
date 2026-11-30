import { computed, ref, watch } from 'vue'
import { useDebouncedRef } from '@/composables/core/useDebouncedRef'
import { useToast } from '@/composables/core/useToast'
import { formatPageInfo } from '@/utils/pagination'

/**
 * Mengelola state daftar terpaginasi, pencarian debounce, modal form eksternal,
 * dialog hapus, dan notifikasi toast untuk view wilayah data dasar.
 */
export function useLocationViewCrud({
  items,
  meta,
  loading,
  fetchList,
  deleteItem,
  messages,
}) {
  const toast = useToast()
  const searchQuery = ref('')
  const perPage = ref(10)
  const currentPage = ref(1)
  const debouncedSearch = useDebouncedRef(searchQuery, 300)
  let lastLoadedSearch = ''

  const isFormModalOpen = ref(false)
  const selectedItem = ref(null)
  const isDeleteModalOpen = ref(false)
  const itemToDelete = ref(null)

  const pageInfo = computed(() =>
    formatPageInfo({
      ...meta.value,
      current_page: currentPage.value,
      per_page: perPage.value,
    }),
  )

  const deleteMessage = computed(() => {
    if (!itemToDelete.value) return ''
    return `Apakah Anda yakin ingin menghapus ${messages.deleteSubject} “${itemToDelete.value.name || ''}”?`
  })

  async function loadData() {
    lastLoadedSearch = searchQuery.value
    try {
      await fetchList({
        page: currentPage.value,
        per_page: perPage.value,
        search: searchQuery.value,
      })
    } catch (err) {
      console.error(`Failed to load ${messages.deleteSubject}:`, err)
    }
  }

  function handleSearch() {
    currentPage.value = 1
    loadData()
  }

  function handleRefresh() {
    loadData()
  }

  function handleResetFilters() {
    searchQuery.value = ''
    handleSearch()
  }

  function handlePageChange(page) {
    if (page < 1 || page > pageInfo.value.lastPage) return
    currentPage.value = page
    loadData()
  }

  function openAddModal() {
    selectedItem.value = null
    isFormModalOpen.value = true
  }

  function openEditModal(item) {
    selectedItem.value = { ...item }
    isFormModalOpen.value = true
  }

  function onFormSuccess() {
    const isEditing = Boolean(selectedItem.value)
    isFormModalOpen.value = false
    selectedItem.value = null
    loadData()
    toast.success(isEditing ? messages.updateSuccess : messages.createSuccess)
  }

  function confirmDelete(item) {
    itemToDelete.value = item
    isDeleteModalOpen.value = true
  }

  function closeDeleteDialog() {
    if (loading.value) return
    isDeleteModalOpen.value = false
    itemToDelete.value = null
  }

  async function handleDelete() {
    if (loading.value || !itemToDelete.value) return

    try {
      await deleteItem(itemToDelete.value.id)
      isDeleteModalOpen.value = false
      itemToDelete.value = null
      if (items.value.length === 1 && currentPage.value > 1) {
        currentPage.value--
      }
      await loadData()
      toast.success(messages.deleteSuccess)
    } catch (err) {
      toast.error(err.response?.data?.message || messages.deleteError, 'Gagal Menghapus')
      isDeleteModalOpen.value = false
      itemToDelete.value = null
    }
  }

  const getRowNumber = (index) => (currentPage.value - 1) * perPage.value + index + 1

  watch(debouncedSearch, (value) => {
    if (value !== lastLoadedSearch) {
      handleSearch()
    }
  })

  return {
    searchQuery,
    pageInfo,
    isFormModalOpen,
    selectedItem,
    isDeleteModalOpen,
    deleteMessage,
    loadData,
    handleRefresh,
    handleResetFilters,
    handlePageChange,
    openAddModal,
    openEditModal,
    onFormSuccess,
    confirmDelete,
    closeDeleteDialog,
    handleDelete,
    getRowNumber,
  }
}
