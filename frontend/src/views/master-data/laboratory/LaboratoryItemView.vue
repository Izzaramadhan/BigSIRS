<script setup>
import { computed, onMounted, ref } from 'vue';
import { Plus } from 'lucide-vue-next';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseConfirmDialog from '@/components/ui/BaseConfirmDialog.vue';
import BaseListState from '@/components/ui/BaseListState.vue';
import BasePageHeader from '@/components/ui/BasePageHeader.vue';
import BasePagination from '@/components/ui/BasePagination.vue';
import LaboratoryItemFilters from '@/components/master-data/laboratory-items/LaboratoryItemFilters.vue';
import LaboratoryItemFormModal from '@/components/master-data/laboratory-items/LaboratoryItemFormModal.vue';
import LaboratoryItemTable from '@/components/master-data/laboratory-items/LaboratoryItemTable.vue';
import { useToast } from '@/composables/core/useToast';
import { useLaboratoryItems } from '@/composables/master-data/laboratory/useLaboratoryItems';
import { formatPageInfo } from '@/utils/pagination';

const {
  items,
  pagination,
  filters,
  sort,
  loading,
  submitting,
  error,
  fetchLaboratoryItems,
  createLaboratoryItem,
  updateLaboratoryItem,
  deleteLaboratoryItem,
  setPage,
  setSort,
} = useLaboratoryItems();

const toast = useToast();
const formModalOpen = ref(false);
const deleteDialogOpen = ref(false);
const selectedItem = ref(null);
const itemToDelete = ref(null);
const formErrors = ref({});

const showToast = ({ type = 'success', title, message }) => {
  if (type === 'error') toast.error(message, title);
  else toast.success(message, title);
};

const hasActiveFilter = computed(() => Boolean(filters.search));
const pageInfo = computed(() => formatPageInfo(pagination));
const deleteMessage = computed(() => {
  if (!itemToDelete.value) return '';
  return `Apakah Anda yakin ingin menghapus item lab “${itemToDelete.value.name || ''}”? Pastikan data yang dipilih sudah benar. Data yang dihapus tidak dapat dikembalikan.`;
});

const openAddModal = () => {
  selectedItem.value = null;
  formErrors.value = {};
  formModalOpen.value = true;
};

const openEditModal = (item) => {
  selectedItem.value = { ...item };
  formErrors.value = {};
  formModalOpen.value = true;
};

const openDeleteDialog = (item) => {
  itemToDelete.value = item;
  deleteDialogOpen.value = true;
};

const closeDeleteDialog = () => {
  if (submitting.value) return;
  deleteDialogOpen.value = false;
  itemToDelete.value = null;
};

const handleFilter = ({ key, value }) => {
  filters[key] = value;
  pagination.current_page = 1;
  fetchLaboratoryItems();
};

const handleResetFilters = () => {
  filters.search = '';
  pagination.current_page = 1;
  fetchLaboratoryItems();
};

const handleFormSubmit = async (payload) => {
  formErrors.value = {};

  const isEditing = Boolean(selectedItem.value);
  const result = isEditing
    ? await updateLaboratoryItem(selectedItem.value.id, payload)
    : await createLaboratoryItem(payload);

  if (result.success) {
    formModalOpen.value = false;
    showToast({
      type: 'success',
      title: 'Berhasil',
      message: isEditing
        ? 'Item lab berhasil diperbarui.'
        : 'Item lab berhasil ditambahkan.',
    });
    fetchLaboratoryItems();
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
  if (!itemToDelete.value) return;

  const result = await deleteLaboratoryItem(itemToDelete.value.id);

  if (result.success) {
    deleteDialogOpen.value = false;
    itemToDelete.value = null;
    showToast({
      type: 'success',
      title: 'Berhasil',
      message: 'Item lab berhasil dihapus.',
    });

    if (items.value.length === 1 && pagination.current_page > 1) {
      pagination.current_page--;
    }

    fetchLaboratoryItems();
  } else {
    showToast({
      type: 'error',
      title: 'Gagal Menghapus',
      message: result.error?.response?.data?.message || 'Item lab gagal dihapus. Silakan coba lagi.',
    });
  }
};

onMounted(() => {
  fetchLaboratoryItems();
});
</script>

<template>
  <div class="flex flex-col gap-6">
    <BasePageHeader
      title="Item Lab"
      description="Kelola master data item dan nilai rujukan pemeriksaan laboratorium."
      :breadcrumbs="['Dashboard', 'Master Data', 'Data Lab', 'Item Lab']"
    >
      <template #actions>
        <BaseButton @click="openAddModal">
          <template #icon><Plus class="size-4" aria-hidden="true" /></template>
          Tambah Item Lab
        </BaseButton>
      </template>
    </BasePageHeader>

    <LaboratoryItemFilters
      :filters="filters"
      :loading="loading"
      @filter="handleFilter"
      @refresh="fetchLaboratoryItems"
    />

    <BaseListState
      v-if="error || (!loading && items.length === 0)"
      :error="error || ''"
      :filtered="hasActiveFilter"
      empty-title="Belum ada data item lab"
      add-text="Tambah Item Lab"
      @retry="fetchLaboratoryItems"
      @reset="handleResetFilters"
      @add="openAddModal"
    />

    <template v-else>
      <LaboratoryItemTable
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

    <LaboratoryItemFormModal
      :is-open="formModalOpen"
      :item="selectedItem"
      :is-submitting="submitting"
      :errors="formErrors"
      @close="formModalOpen = false"
      @submit="handleFormSubmit"
    />

    <BaseConfirmDialog
      :open="deleteDialogOpen"
      title="Hapus Item Lab"
      :message="deleteMessage"
      confirm-text="Ya, Hapus"
      :loading="submitting"
      @close="closeDeleteDialog"
      @confirm="handleDeleteConfirm"
    />
  </div>
</template>
