<script setup>
import { computed, onMounted, ref } from 'vue';
import { Plus } from 'lucide-vue-next';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseConfirmDialog from '@/components/ui/BaseConfirmDialog.vue';
import BaseListState from '@/components/ui/BaseListState.vue';
import BasePageHeader from '@/components/ui/BasePageHeader.vue';
import BasePagination from '@/components/ui/BasePagination.vue';
import LaboratoryCategoryFilters from '@/components/master-data/laboratory-categories/LaboratoryCategoryFilters.vue';
import LaboratoryCategoryFormModal from '@/components/master-data/laboratory-categories/LaboratoryCategoryFormModal.vue';
import LaboratoryCategoryTable from '@/components/master-data/laboratory-categories/LaboratoryCategoryTable.vue';
import { useToast } from '@/composables/core/useToast';
import { useLaboratoryCategories } from '@/composables/master-data/laboratory/useLaboratoryCategories';
import { formatPageInfo } from '@/utils/pagination';

const {
  items,
  pagination,
  filters,
  sort,
  loading,
  submitting,
  error,
  fetchLaboratoryCategories,
  createLaboratoryCategory,
  updateLaboratoryCategory,
  deleteLaboratoryCategory,
  setPage,
  setSort,
} = useLaboratoryCategories();

const toast = useToast();
const formModalOpen = ref(false);
const deleteDialogOpen = ref(false);
const selectedCategory = ref(null);
const categoryToDelete = ref(null);
const formErrors = ref({});

const showToast = ({ type = 'success', title, message }) => {
  if (type === 'error') toast.error(message, title);
  else toast.success(message, title);
};

const loadData = () => fetchLaboratoryCategories().catch(() => {});

const hasActiveFilter = computed(() => Boolean(filters.search) || filters.is_active !== null);
const pageInfo = computed(() => formatPageInfo(pagination));
const deleteMessage = computed(() => {
  if (!categoryToDelete.value) return '';
  return `Apakah Anda yakin ingin menghapus kategori lab “${categoryToDelete.value.name || ''}”? Pastikan data yang dipilih sudah benar. Data yang dihapus tidak dapat dikembalikan.`;
});

const openAddModal = () => {
  selectedCategory.value = null;
  formErrors.value = {};
  formModalOpen.value = true;
};

const openEditModal = (item) => {
  selectedCategory.value = { ...item };
  formErrors.value = {};
  formModalOpen.value = true;
};

const openDeleteDialog = (item) => {
  categoryToDelete.value = item;
  deleteDialogOpen.value = true;
};

const closeDeleteDialog = () => {
  if (submitting.value) return;
  deleteDialogOpen.value = false;
  categoryToDelete.value = null;
};

const handleFilter = ({ key, value }) => {
  filters[key] = value;
  pagination.current_page = 1;
  loadData();
};

const handleResetFilters = () => {
  filters.search = '';
  filters.is_active = null;
  pagination.current_page = 1;
  loadData();
};

const handleFormSubmit = async (payload) => {
  formErrors.value = {};

  const isEditing = Boolean(selectedCategory.value);
  const result = isEditing
    ? await updateLaboratoryCategory(selectedCategory.value.id, payload)
    : await createLaboratoryCategory(payload);

  if (result.success) {
    formModalOpen.value = false;
    showToast({
      type: 'success',
      title: 'Berhasil',
      message: isEditing
        ? 'Kategori lab berhasil diperbarui.'
        : 'Kategori lab berhasil ditambahkan.',
    });
    loadData();
    return;
  }

  if (result.error?.response?.status === 422) {
    formErrors.value = result.error.response.data.errors || {};
    showToast({
      type: 'error',
      title: isEditing ? 'Gagal Memperbarui' : 'Gagal Menambahkan',
      message: result.error.response.data.message || 'Silakan periksa kembali data yang dimasukkan.',
    });
  } else {
    showToast({
      type: 'error',
      title: isEditing ? 'Gagal Memperbarui' : 'Gagal Menambahkan',
      message: result.error?.response?.data?.message || 'Terjadi kesalahan sistem. Silakan coba lagi.',
    });
  }
};

const handleDeleteConfirm = async () => {
  if (!categoryToDelete.value) return;

  const result = await deleteLaboratoryCategory(categoryToDelete.value.id);

  if (result.success) {
    deleteDialogOpen.value = false;
    categoryToDelete.value = null;
    showToast({
      type: 'success',
      title: 'Berhasil',
      message: 'Kategori lab berhasil dihapus.',
    });

    if (items.value.length === 1 && pagination.current_page > 1) {
      pagination.current_page--;
    }

    loadData();
  } else {
    showToast({
      type: 'error',
      title: 'Gagal Menghapus',
      message: result.error?.response?.data?.message || 'Kategori lab gagal dihapus. Silakan coba lagi.',
    });
  }
};

onMounted(() => {
  loadData();
});
</script>

<template>
  <div class="flex flex-col gap-6">
    <BasePageHeader
      title="Kategori Lab"
      description="Kelola master data kategori laboratorium."
      :breadcrumbs="['Dashboard', 'Master Data', 'Data Lab', 'Kategori Lab']"
    >
      <template #actions>
        <BaseButton @click="openAddModal">
          <template #icon><Plus class="size-4" aria-hidden="true" /></template>
          Tambah Kategori Lab
        </BaseButton>
      </template>
    </BasePageHeader>

    <LaboratoryCategoryFilters
      :filters="filters"
      :loading="loading"
      @filter="handleFilter"
      @refresh="loadData"
    />

    <BaseListState
      v-if="(error && !items.length) || (!loading && items.length === 0)"
      :error="error && !items.length ? error : ''"
      :filtered="hasActiveFilter"
      empty-title="Belum ada data kategori lab"
      add-text="Tambah Kategori Lab"
      @retry="loadData"
      @reset="handleResetFilters"
      @add="openAddModal"
    />

    <template v-else>
      <LaboratoryCategoryTable
        :items="items"
        :pagination="pagination"
        :sort="sort"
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

    <LaboratoryCategoryFormModal
      :is-open="formModalOpen"
      :category="selectedCategory"
      :is-submitting="submitting"
      :errors="formErrors"
      @close="formModalOpen = false"
      @submit="handleFormSubmit"
    />

    <BaseConfirmDialog
      :open="deleteDialogOpen"
      title="Hapus Kategori Lab"
      :message="deleteMessage"
      confirm-text="Ya, Hapus"
      :loading="submitting"
      @close="closeDeleteDialog"
      @confirm="handleDeleteConfirm"
    />
  </div>
</template>
