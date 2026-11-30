<script setup>
import { Plus } from 'lucide-vue-next';
import BaseButton from '@/components/ui/BaseButton.vue';
import BasePageHeader from '@/components/ui/BasePageHeader.vue';
import BasePagination from '@/components/ui/BasePagination.vue';
import BaseListState from '@/components/ui/BaseListState.vue';
import BaseConfirmDialog from '@/components/ui/BaseConfirmDialog.vue';
import { ref, computed, onMounted } from 'vue';
import { useTariffTypes } from '@/composables/master-data/procedure/useTariffTypes';
import TariffTypeTable from '@/components/master-data/procedures/TariffTypeTable.vue';
import TariffTypeFilters from '@/components/master-data/procedures/TariffTypeFilters.vue';
import TariffTypeFormModal from '@/components/master-data/procedures/TariffTypeFormModal.vue';
import { useToast } from '@/composables/core/useToast';

const {
  tariffTypes,
  totalItems,
  currentPage,
  perPage,
  loading,
  error,
  fetchTariffTypes,
  createTariffType,
  updateTariffType,
  deleteTariffType
} = useTariffTypes();

const formModalOpen = ref(false);
const deleteDialogOpen = ref(false);
const selectedItem = ref(null);
const formErrors = ref({});
const isSubmitting = ref(false);
const toast = useToast();

const filters = ref({
  search: ''
});

const sort = ref({
  column: 'created_at',
  direction: 'desc'
});

const showToast = ({ type = 'success', title, message }) => {
  if (type === 'error') toast.error(message, title);
  else toast.success(message, title);
};

const openAddModal = () => {
  selectedItem.value = null;
  formErrors.value = {};
  formModalOpen.value = true;
};

const openEditModal = (item) => {
  selectedItem.value = item;
  formErrors.value = {};
  formModalOpen.value = true;
};

const openDeleteDialog = (item) => {
  selectedItem.value = item;
  deleteDialogOpen.value = true;
};

const handleFilter = ({ key, value }) => {
  filters.value[key] = value;
  currentPage.value = 1;
  loadData();
};

const handleSort = ({ column, direction }) => {
  sort.value.column = column;
  sort.value.direction = direction;
  loadData();
};

const setPage = (page) => {
  if (page >= 1 && page <= Math.ceil(totalItems.value / perPage.value)) {
    currentPage.value = page;
    loadData();
  }
};

const loadData = () => {
  fetchTariffTypes({
    search: filters.value.search,
    sort_by: sort.value.column,
    sort_dir: sort.value.direction
  });
};

const handleFormSubmit = async (payload) => {
  formErrors.value = {};
  isSubmitting.value = true;
  
  const isEditing = Boolean(selectedItem.value);
  
  try {
    if (isEditing) {
      await updateTariffType(selectedItem.value.id, payload);
    } else {
      await createTariffType(payload);
    }
    
    formModalOpen.value = false;
    showToast({
      type: 'success',
      title: 'Berhasil',
      message: isEditing 
        ? 'Jenis tarif berhasil diperbarui.' 
        : 'Jenis tarif berhasil ditambahkan.'
    });
    loadData();
  } catch (err) {
    if (err.response?.status === 422) {
      formErrors.value = err.response.data.errors || {};
      showToast({
        type: 'error',
        title: 'Validasi Gagal',
        message: 'Mohon periksa kembali form pengisian.'
      });
    } else {
      showToast({
        type: 'error',
        title: 'Gagal',
        message: err.response?.data?.message || `Gagal ${isEditing ? 'memperbarui' : 'menambahkan'} jenis tarif.`
      });
    }
  } finally {
    isSubmitting.value = false;
  }
};

const handleDeleteConfirm = async () => {
  isSubmitting.value = true;
  try {
    await deleteTariffType(selectedItem.value.id);
    deleteDialogOpen.value = false;
    
    // Pagination adjustment
    if (tariffTypes.value.length === 1 && currentPage.value > 1) {
      currentPage.value--;
    }
    
    showToast({
      type: 'success',
      title: 'Berhasil',
      message: 'Jenis tarif berhasil dihapus.'
    });
    loadData();
  } catch (err) {
    let errorMessage = 'Gagal menghapus jenis tarif.';
    
    if (err.response?.status === 409 || err.response?.status === 422) {
      errorMessage = err.response?.data?.message || 'Jenis tarif tidak dapat dihapus karena masih digunakan.';
    } else if (err.response?.data?.message) {
      errorMessage = err.response.data.message;
    }
    
    showToast({
      type: 'error',
      title: 'Gagal Menghapus',
      message: errorMessage
    });
    deleteDialogOpen.value = false;
  } finally {
    isSubmitting.value = false;
  }
};

onMounted(() => {
  loadData();
});
const pageInfo = computed(() => {
  const data = ({ current_page: currentPage.value, per_page: perPage.value, total: totalItems.value, last_page: Math.ceil(totalItems.value / perPage.value) });
  const page = Number(data.current_page) || 1;
  const pageSize = Number(data.per_page) || 10;
  const total = Number(data.total) || 0;
  return {
    page,
    total,
    lastPage: Math.max(1, Number(data.last_page) || Math.ceil(total / pageSize)),
    from: total ? (data.from ?? ((page - 1) * pageSize + 1)) : 0,
    to: total ? (data.to ?? Math.min(page * pageSize, total)) : 0,
  };
});

const deleteMessage = computed(() => {
  if (!selectedItem.value) return '';
  return `Apakah Anda yakin ingin menghapus jenis tarif “${selectedItem.value.name || ''}”? Pastikan jenis tarif ini tidak terhubung dengan tindakan lain.`;
});
</script>

<template>
  <div class="flex flex-col gap-6">
    <BasePageHeader
      title="Jenis Tarif"
      description="Kelola master data jenis tarif dan persentase komponennya."
      :breadcrumbs="['Dashboard', 'Master Data', 'Tindakan', 'Jenis Tarif']"
    >
      <template #actions>
        <BaseButton @click="openAddModal">
          <template #icon><Plus class="size-4" aria-hidden="true" /></template>
          Tambah Jenis Tarif
        </BaseButton>
      </template>
    </BasePageHeader>

    <TariffTypeFilters
      :filters="filters"
      :loading="loading"
      @filter="handleFilter"
      @refresh="loadData"
    />

    <BaseListState
      v-if="error || (!loading && tariffTypes.length === 0)"
      :error="error || ''"
      :filtered="Boolean(filters.search)"
      empty-title="Belum ada data jenis tarif"
      add-text="Tambah Jenis Tarif"
      @retry="loadData"
      @reset="handleFilter({ key: 'search', value: '' })"
      @add="openAddModal"
    />
    <template v-else>
      <TariffTypeTable
        :items="tariffTypes"
        :pagination="{ current_page: currentPage, per_page: perPage, total: totalItems }"
        :sort-config="sort"
        :loading="loading"
        @sort="handleSort"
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

    <TariffTypeFormModal
      :is-open="formModalOpen"
      :edit-data="selectedItem"
      :is-submitting="isSubmitting"
      :errors="formErrors"
      @close="formModalOpen = false"
      @submit="handleFormSubmit"
    />

    <BaseConfirmDialog
      :open="deleteDialogOpen"
      title="Hapus Jenis Tarif?"
      :message="deleteMessage"
      confirm-text="Ya, Hapus"
      :loading="isSubmitting"
      @close="deleteDialogOpen = false"
      @confirm="handleDeleteConfirm"
    />
  </div>
</template>
