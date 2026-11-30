<script setup>
import { Plus } from 'lucide-vue-next';
import BaseButton from '@/components/ui/BaseButton.vue';
import BasePageHeader from '@/components/ui/BasePageHeader.vue';
import BasePagination from '@/components/ui/BasePagination.vue';
import BaseListState from '@/components/ui/BaseListState.vue';
import BaseConfirmDialog from '@/components/ui/BaseConfirmDialog.vue';
import { ref, computed, onMounted } from 'vue';
import { useProcedureCategories } from '@/composables/master-data/procedure/useProcedureCategories';
import ProcedureCategoryTable from '@/components/master-data/procedures/ProcedureCategoryTable.vue';
import ProcedureCategoryFilters from '@/components/master-data/procedures/ProcedureCategoryFilters.vue';
import ProcedureCategoryFormModal from '@/components/master-data/procedures/ProcedureCategoryFormModal.vue';
import { useToast } from '@/composables/core/useToast';

const {
  items,
  pagination,
  filters,
  sort,
  loading,
  submitting,
  error,
  fetchProcedureCategories,
  createProcedureCategory,
  updateProcedureCategory,
  archiveProcedureCategory,
  setPage,
  setSort
} = useProcedureCategories();

const formModalOpen = ref(false);
const deleteDialogOpen = ref(false);
const selectedCategory = ref(null);
const formErrors = ref({});
const toast = useToast();

const showToast = ({ type = 'success', title, message }) => {
  if (type === 'error') toast.error(message, title);
  else toast.success(message, title);
};

const openAddModal = () => {
  selectedCategory.value = null;
  formErrors.value = {};
  formModalOpen.value = true;
};

const openEditModal = (item) => {
  selectedCategory.value = item;
  formErrors.value = {};
  formModalOpen.value = true;
};

const openDeleteDialog = (item) => {
  selectedCategory.value = item;
  deleteDialogOpen.value = true;
};

const handleFilter = ({ key, value }) => {
  filters[key] = value;
  pagination.current_page = 1;
  fetchProcedureCategories();
};

const handleFormSubmit = async (payload) => {
  formErrors.value = {};
  
  const isEditing = Boolean(selectedCategory.value);
  let result;
  
  if (isEditing) {
    result = await updateProcedureCategory(selectedCategory.value.id, payload);
  } else {
    result = await createProcedureCategory(payload);
  }
  
  if (result.success) {
    formModalOpen.value = false;
    showToast({
      type: 'success',
      title: 'Berhasil',
      message: isEditing 
        ? 'Kategori tindakan berhasil diperbarui.' 
        : 'Kategori tindakan berhasil ditambahkan.'
    });
    fetchProcedureCategories();
  } else {
    if (result.error.response?.status === 422) {
      formErrors.value = result.error.response.data.errors || {};
      showToast({
        type: 'error',
        title: 'Validasi Gagal',
        message: 'Mohon periksa kembali form pengisian.'
      });
    } else {
      showToast({
        type: 'error',
        title: 'Gagal',
        message: result.error.response?.data?.message || `Gagal ${isEditing ? 'memperbarui' : 'menambahkan'} kategori tindakan.`
      });
    }
  }
};

const handleDeleteConfirm = async () => {
  const result = await archiveProcedureCategory(selectedCategory.value.id);
  
  if (result.success) {
    deleteDialogOpen.value = false;
    
    // Pagination adjustment
    if (items.value.length === 1 && pagination.current_page > 1) {
      pagination.current_page--;
    }
    
    showToast({
      type: 'success',
      title: 'Berhasil',
      message: 'Kategori tindakan berhasil dihapus.'
    });
    fetchProcedureCategories();
  } else {
    let errorMessage = 'Gagal menghapus kategori tindakan.';
    
    if (result.error.response?.status === 422 || result.error.response?.status === 409) {
      errorMessage = result.error.response.data.message || 'Kategori tindakan tidak dapat dihapus karena masih digunakan oleh data tindakan.';
    } else if (result.error.response?.data?.message) {
      errorMessage = result.error.response.data.message;
    }
    
    showToast({
      type: 'error',
      title: 'Gagal Menghapus',
      message: errorMessage
    });
    deleteDialogOpen.value = false;
  }
};

onMounted(() => {
  fetchProcedureCategories();
});
const pageInfo = computed(() => {
  const data = pagination;
  const page = Number(data.current_page) || 1;
  const perPage = Number(data.per_page) || 10;
  const total = Number(data.total) || 0;
  return {
    page,
    total,
    lastPage: Math.max(1, Number(data.last_page) || Math.ceil(total / perPage)),
    from: total ? (data.from ?? ((page - 1) * perPage + 1)) : 0,
    to: total ? (data.to ?? Math.min(page * perPage, total)) : 0,
  };
});

const deleteMessage = computed(() => {
  if (!selectedCategory.value) return '';
  return `Apakah Anda yakin ingin menghapus kategori tindakan “${selectedCategory.value.name || ''}”? Kategori ini mungkin terkait dengan data tindakan lainnya.`;
});
</script>

<template>
  <div class="flex flex-col gap-6">
    <BasePageHeader
      title="Kategori Tindakan"
      description="Kelola master data kategori tindakan."
      :breadcrumbs="['Dashboard', 'Master Data', 'Tindakan', 'Kategori']"
    >
      <template #actions>
        <BaseButton @click="openAddModal">
          <template #icon><Plus class="size-4" aria-hidden="true" /></template>
          Tambah Kategori Tindakan
        </BaseButton>
      </template>
    </BasePageHeader>

    <ProcedureCategoryFilters
      :filters="filters"
      :loading="loading"
      @filter="handleFilter"
      @refresh="fetchProcedureCategories"
    />

    <BaseListState
      v-if="error || (!loading && items.length === 0)"
      :error="error || ''"
      :filtered="Boolean(filters.search)"
      empty-title="Belum ada data kategori tindakan"
      add-text="Tambah Kategori Tindakan"
      @retry="fetchProcedureCategories"
      @reset="handleFilter({ key: 'search', value: '' })"
      @add="openAddModal"
    />
    <template v-else>
      <ProcedureCategoryTable
        :items="items"
        :pagination="pagination"
        :sort-config="sort"
        :loading="loading"
        @sort="setSort"
        @edit="openEditModal"
        @delete="openDeleteDialog"
      />
      <BasePagination
        :page="pageInfo.page"
        :last-page="pageInfo.lastPage"
        :total="pageInfo.total"
        :from="pageInfo.from"
        :to="pageInfo.to"
        :disabled="loading"
        @change="setPage"
      />
    </template>

    <ProcedureCategoryFormModal
      :is-open="formModalOpen"
      :category="selectedCategory"
      :is-submitting="submitting"
      :errors="formErrors"
      @close="formModalOpen = false"
      @submit="handleFormSubmit"
    />

    <BaseConfirmDialog
      :open="deleteDialogOpen"
      title="Hapus Kategori Tindakan?"
      :message="deleteMessage"
      confirm-text="Ya, Hapus"
      :loading="submitting"
      @close="deleteDialogOpen = false"
      @confirm="handleDeleteConfirm"
    />
  </div>
</template>
