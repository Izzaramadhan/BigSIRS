<script setup>
import { computed, onMounted, ref } from 'vue';
import { Plus } from 'lucide-vue-next';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseConfirmDialog from '@/components/ui/BaseConfirmDialog.vue';
import BaseListState from '@/components/ui/BaseListState.vue';
import BasePageHeader from '@/components/ui/BasePageHeader.vue';
import BasePagination from '@/components/ui/BasePagination.vue';
import LaboratoryGroupFilters from '@/components/master-data/laboratory-groups/LaboratoryGroupFilters.vue';
import LaboratoryGroupFormModal from '@/components/master-data/laboratory-groups/LaboratoryGroupFormModal.vue';
import LaboratoryGroupTable from '@/components/master-data/laboratory-groups/LaboratoryGroupTable.vue';
import { useToast } from '@/composables/core/useToast';
import { useLaboratoryGroups } from '@/composables/master-data/laboratory/useLaboratoryGroups';
import { laboratoryCategoriesService } from '@/services/master-data/laboratoryCategories.service';
import { laboratoryItemsService } from '@/services/master-data/laboratoryItems.service';
import { formatPageInfo } from '@/utils/pagination';

const {
  items,
  pagination,
  filters,
  sort,
  loading,
  submitting,
  error,
  fetchLaboratoryGroups,
  createLaboratoryGroup,
  updateLaboratoryGroup,
  deleteLaboratoryGroup,
  setPage,
  setSort,
} = useLaboratoryGroups();

const categories = ref([]);
const availableItems = ref([]);
const isLoadingCategories = ref(false);
const isLoadingItems = ref(false);

const toast = useToast();
const formModalOpen = ref(false);
const deleteDialogOpen = ref(false);
const selectedGroup = ref(null);
const groupToDelete = ref(null);
const formErrors = ref({});

const showToast = ({ type = 'success', title, message }) => {
  if (type === 'error') toast.error(message, title);
  else toast.success(message, title);
};

const hasActiveFilter = computed(() => Boolean(filters.search) || filters.is_active !== null);
const pageInfo = computed(() => formatPageInfo(pagination));
const deleteMessage = computed(() => {
  if (!groupToDelete.value) return '';
  return `Apakah Anda yakin ingin menghapus grup lab “${groupToDelete.value.name || ''}”? Tindakan ini tidak dapat dibatalkan.`;
});

const loadLookupData = async () => {
  isLoadingCategories.value = true;
  isLoadingItems.value = true;
  try {
    const fetchCats = typeof laboratoryCategoriesService.getLaboratoryCategories === 'function'
      ? laboratoryCategoriesService.getLaboratoryCategories({ per_page: 100 })
      : (typeof laboratoryCategoriesService.list === 'function'
        ? laboratoryCategoriesService.list({ per_page: 100 })
        : (typeof laboratoryCategoriesService.all === 'function' ? laboratoryCategoriesService.all() : Promise.resolve({ data: [] })));

    const fetchItems = typeof laboratoryItemsService.list === 'function'
      ? laboratoryItemsService.list({ per_page: 500 })
      : (typeof laboratoryItemsService.all === 'function'
        ? laboratoryItemsService.all()
        : Promise.resolve({ data: [] }));

    const [catRes, itemsRes] = await Promise.all([fetchCats, fetchItems]);
    categories.value = catRes?.data || catRes || [];
    availableItems.value = itemsRes?.data || itemsRes || [];
  } catch (err) {
    console.error('Gagal memuat data lookup kategori/item lab:', err);
  } finally {
    isLoadingCategories.value = false;
    isLoadingItems.value = false;
  }
};

const openAddModal = () => {
  selectedGroup.value = null;
  formErrors.value = {};
  formModalOpen.value = true;
};

const openEditModal = (item) => {
  selectedGroup.value = { ...item };
  formErrors.value = {};
  formModalOpen.value = true;
};

const openDeleteDialog = (item) => {
  groupToDelete.value = item;
  deleteDialogOpen.value = true;
};

const closeDeleteDialog = () => {
  if (submitting.value) return;
  deleteDialogOpen.value = false;
  groupToDelete.value = null;
};

const handleFilter = ({ key, value }) => {
  filters[key] = value;
  pagination.current_page = 1;
  fetchLaboratoryGroups();
};

const handleResetFilters = () => {
  filters.search = '';
  filters.is_active = null;
  pagination.current_page = 1;
  fetchLaboratoryGroups();
};

const handleFormSubmit = async (payload) => {
  formErrors.value = {};

  const isEditing = Boolean(selectedGroup.value);
  const result = isEditing
    ? await updateLaboratoryGroup(selectedGroup.value.id, payload)
    : await createLaboratoryGroup(payload);

  if (result.success) {
    formModalOpen.value = false;
    showToast({
      type: 'success',
      title: 'Berhasil',
      message: isEditing
        ? 'Grup lab berhasil diperbarui.'
        : 'Grup lab berhasil ditambahkan.',
    });
    fetchLaboratoryGroups();
    return;
  }

  if (result.error?.response?.status === 422) {
    formErrors.value = result.error.response.data.errors || {};
    showToast({
      type: 'error',
      title: isEditing ? 'Gagal Memperbarui' : 'Gagal Menambahkan',
      message: 'Silakan periksa kembali data yang dimasukkan.',
    });
  } else {
    const msg = result.error?.response?.data?.message || 'Terjadi kesalahan sistem. Silakan coba lagi.';
    formErrors.value = { general: msg };
    showToast({
      type: 'error',
      title: isEditing ? 'Gagal Memperbarui' : 'Gagal Menambahkan',
      message: msg,
    });
  }
};

const handleDeleteConfirm = async () => {
  if (!groupToDelete.value) return;

  const result = await deleteLaboratoryGroup(groupToDelete.value.id);

  if (result.success) {
    deleteDialogOpen.value = false;
    groupToDelete.value = null;
    showToast({
      type: 'success',
      title: 'Berhasil',
      message: 'Grup lab berhasil dihapus.',
    });

    if (items.value.length === 1 && pagination.current_page > 1) {
      pagination.current_page--;
    }

    fetchLaboratoryGroups();
  } else {
    showToast({
      type: 'error',
      title: 'Gagal Menghapus',
      message: result.error?.response?.data?.message || 'Grup lab gagal dihapus. Silakan coba lagi.',
    });
  }
};

onMounted(() => {
  fetchLaboratoryGroups();
  loadLookupData();
});
</script>

<template>
  <div class="flex flex-col gap-6">
    <BasePageHeader
      title="Grup Lab"
      description="Kelola master data grup laboratorium dan item di dalamnya."
      :breadcrumbs="['Dashboard', 'Master Data', 'Data Lab', 'Grup Lab']"
    >
      <template #actions>
        <BaseButton @click="openAddModal">
          <template #icon><Plus class="size-4" aria-hidden="true" /></template>
          Tambah Grup Lab
        </BaseButton>
      </template>
    </BasePageHeader>

    <LaboratoryGroupFilters
      :filters="filters"
      :loading="loading"
      @filter="handleFilter"
      @refresh="fetchLaboratoryGroups"
    />

    <BaseListState
      v-if="error || (!loading && items.length === 0)"
      :error="error || ''"
      :filtered="hasActiveFilter"
      empty-title="Belum ada data grup lab"
      add-text="Tambah Grup Lab"
      @retry="fetchLaboratoryGroups"
      @reset="handleResetFilters"
      @add="openAddModal"
    />

    <template v-else>
      <LaboratoryGroupTable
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

    <LaboratoryGroupFormModal
      :is-open="formModalOpen"
      :group="selectedGroup"
      :categories="categories"
      :available-items="availableItems"
      :is-loading-categories="isLoadingCategories"
      :is-loading-items="isLoadingItems"
      :is-submitting="submitting"
      :errors="formErrors"
      @close="formModalOpen = false"
      @submit="handleFormSubmit"
    />

    <BaseConfirmDialog
      :open="deleteDialogOpen"
      title="Hapus Grup Lab?"
      :message="deleteMessage"
      confirm-text="Ya, Hapus"
      :loading="submitting"
      @close="closeDeleteDialog"
      @confirm="handleDeleteConfirm"
    />
  </div>
</template>
