<script setup>
import { Plus } from 'lucide-vue-next';
import BaseButton from '@/components/ui/BaseButton.vue';
import BasePageHeader from '@/components/ui/BasePageHeader.vue';
import BasePagination from '@/components/ui/BasePagination.vue';
import BaseListState from '@/components/ui/BaseListState.vue';
import BaseConfirmDialog from '@/components/ui/BaseConfirmDialog.vue';
import { ref, computed, onMounted } from 'vue';
import { useTariffComponents } from '@/composables/master-data/procedure/useTariffComponents';
import TariffComponentTable from '@/components/master-data/procedures/TariffComponentTable.vue';
import TariffComponentFilters from '@/components/master-data/procedures/TariffComponentFilters.vue';
import TariffComponentFormModal from '@/components/master-data/procedures/TariffComponentFormModal.vue';
import { useToast } from '@/composables/core/useToast';

const {
  tariffComponents,
  totalItems,
  currentPage,
  perPage,
  loading,
  error,
  fetchTariffComponents,
  createTariffComponent,
  updateTariffComponent,
  deleteTariffComponent
} = useTariffComponents();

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
  fetchTariffComponents({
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
      await updateTariffComponent(selectedItem.value.id, payload);
    } else {
      await createTariffComponent(payload);
    }
    
    formModalOpen.value = false;
    showToast({
      type: 'success',
      title: 'Berhasil',
      message: isEditing 
        ? 'Komponen berhasil diperbarui.' 
        : 'Komponen berhasil ditambahkan.'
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
        message: err.response?.data?.message || `Gagal ${isEditing ? 'memperbarui' : 'menambahkan'} komponen.`
      });
    }
  } finally {
    isSubmitting.value = false;
  }
};

const handleDeleteConfirm = async () => {
  isSubmitting.value = true;
  try {
    await deleteTariffComponent(selectedItem.value.id);
    deleteDialogOpen.value = false;
    
    // Pagination adjustment
    if (tariffComponents.value.length === 1 && currentPage.value > 1) {
      currentPage.value--;
    }
    
    showToast({
      type: 'success',
      title: 'Berhasil',
      message: 'Komponen berhasil dihapus.'
    });
    loadData();
  } catch (err) {
    let errorMessage = 'Gagal menghapus komponen.';
    
    if (err.response?.status === 409 || err.response?.status === 422) {
      errorMessage = err.response?.data?.message || 'Komponen tarif tidak dapat dihapus karena masih digunakan.';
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
  return `Apakah Anda yakin ingin menghapus komponen tindakan “${selectedItem.value.name || ''}”? Pastikan komponen ini tidak terhubung dengan paket tindakan lain.`;
});
</script>

<template>
  <div class="flex flex-col gap-6">
    <BasePageHeader
      title="Komponen Tindakan"
      description="Kelola master data komponen pembentuk tarif."
      :breadcrumbs="['Dashboard', 'Master Data', 'Tindakan', 'Komponen']"
    >
      <template #actions>
        <BaseButton @click="openAddModal">
          <template #icon><Plus class="size-4" aria-hidden="true" /></template>
          Tambah Komponen
        </BaseButton>
      </template>
    </BasePageHeader>

    <TariffComponentFilters
      :filters="filters"
      :loading="loading"
      @filter="handleFilter"
      @refresh="loadData"
    />

    <BaseListState
      v-if="error || (!loading && tariffComponents.length === 0)"
      :error="error || ''"
      :filtered="Boolean(filters.search)"
      empty-title="Belum ada data komponen tindakan"
      add-text="Tambah Komponen"
      @retry="loadData"
      @reset="handleFilter({ key: 'search', value: '' })"
      @add="openAddModal"
    />
    <template v-else>
      <TariffComponentTable
        :items="tariffComponents"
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

    <TariffComponentFormModal
      :is-open="formModalOpen"
      :edit-data="selectedItem"
      :is-submitting="isSubmitting"
      :errors="formErrors"
      @close="formModalOpen = false"
      @submit="handleFormSubmit"
    />

    <BaseConfirmDialog
      :open="deleteDialogOpen"
      title="Hapus Komponen Tindakan?"
      :message="deleteMessage"
      confirm-text="Ya, Hapus"
      :loading="isSubmitting"
      @close="deleteDialogOpen = false"
      @confirm="handleDeleteConfirm"
    />
  </div>
</template>
