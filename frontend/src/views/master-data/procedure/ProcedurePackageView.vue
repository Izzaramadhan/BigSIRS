<script setup>
import { Plus } from 'lucide-vue-next';
import BaseButton from '@/components/ui/BaseButton.vue';
import BasePageHeader from '@/components/ui/BasePageHeader.vue';
import BasePagination from '@/components/ui/BasePagination.vue';
import BaseListState from '@/components/ui/BaseListState.vue';
import BaseConfirmDialog from '@/components/ui/BaseConfirmDialog.vue';
import { ref, computed, onMounted } from 'vue';
import { useProcedurePackages } from '@/composables/master-data/procedure/useProcedurePackages';
import ProcedurePackageTable from '@/components/master-data/procedures/ProcedurePackageTable.vue';
import ProcedurePackageFormModal from '@/components/master-data/procedures/ProcedurePackageFormModal.vue';
import ProcedurePackageFilters from '@/components/master-data/procedures/ProcedurePackageFilters.vue';
import { useToast } from '@/composables/core/useToast';

const {
  packages,
  pagination,
  loading,
  error,
  fetchPackages,
  deletePackage
} = useProcedurePackages();

const toast = useToast();

const showToast = ({ type = 'success', title, message }) => {
  if (type === 'error') toast.error(message, title);
  else toast.success(message, title);
};

const isModalOpen = ref(false);
const modalMode = ref('create');
const selectedPackageId = ref(null);

const isDeleteDialogOpen = ref(false);
const itemToDelete = ref(null);
const isDeleting = ref(false);

const filters = ref({
  search: ''
});

const sortConfig = ref({
  column: 'created_at',
  direction: 'desc'
});

const loadData = () => {
  fetchPackages({
    search: filters.value.search,
    sort_by: sortConfig.value.column,
    sort_dir: sortConfig.value.direction
  });
};

const handleFilter = ({ key, value }) => {
  filters.value[key] = value;
  pagination.current_page = 1;
  loadData();
};

const handleSort = ({ column, direction }) => {
  sortConfig.value = { column, direction };
  loadData();
};

const openAddModal = () => {
  modalMode.value = 'create';
  selectedPackageId.value = null;
  isModalOpen.value = true;
};

const openEditModal = (pkg) => {
  modalMode.value = 'edit';
  selectedPackageId.value = pkg.id;
  isModalOpen.value = true;
};

const handleSaved = () => {
  isModalOpen.value = false;
  selectedPackageId.value = null;
  showToast({ 
    title: 'Sukses', 
    message: modalMode.value === 'edit' ? 'Paket tindakan berhasil diperbarui.' : 'Paket tindakan berhasil ditambahkan.', 
    type: 'success' 
  });
  loadData();
};

const openDeleteDialog = (item) => {
  itemToDelete.value = item;
  isDeleteDialogOpen.value = true;
};

const closeDeleteDialog = () => {
  if (isDeleting.value) return;
  isDeleteDialogOpen.value = false;
  itemToDelete.value = null;
};

const confirmDelete = async () => {
  if (!itemToDelete.value || isDeleting.value) return;
  
  isDeleting.value = true;
  try {
    await deletePackage(itemToDelete.value.id);
    
    isDeleteDialogOpen.value = false;
    itemToDelete.value = null;
    
    showToast({ title: 'Sukses', message: 'Paket tindakan berhasil dihapus.', type: 'success' });
    
    // Adjust pagination if needed
    if (packages.value.length === 1 && pagination.current_page > 1) {
      pagination.current_page -= 1;
    }
    
    loadData();
  } catch (err) {
    if (err.response?.status === 409) {
      showToast({ title: 'Gagal', message: err.response.data.message || 'Paket Tindakan tidak dapat dihapus karena sudah digunakan pada transaksi.', type: 'error' });
    } else {
      showToast({ title: 'Gagal', message: 'Gagal menghapus paket tindakan.', type: 'error' });
    }
  } finally {
    isDeleting.value = false;
  }
};

const handlePageChange = (page) => {
  pagination.current_page = page;
  loadData();
};

onMounted(() => {
  loadData();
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
  if (!itemToDelete.value) return '';
  return `Apakah Anda yakin ingin menghapus paket tindakan “${itemToDelete.value.name || ''}”? Data yang telah dihapus tidak dapat digunakan kembali.`;
});
</script>

<template>
  <div class="flex flex-col gap-6">
    <BasePageHeader
      title="Paket Tindakan"
      description="Daftar Paket Tindakan"
      :breadcrumbs="['Dashboard', 'Master Data', 'Tindakan', 'Paket Tindakan']"
    >
      <template #actions>
        <BaseButton @click="openAddModal">
          <template #icon><Plus class="size-4" aria-hidden="true" /></template>
          Tambah Paket Tindakan
        </BaseButton>
      </template>
    </BasePageHeader>

    <ProcedurePackageFilters
      :filters="filters"
      :loading="loading"
      @filter="handleFilter"
      @refresh="loadData"
    />

    <BaseListState
      v-if="(error && !packages.length) || (!loading && packages.length === 0)"
      :error="error && !packages.length ? error : ''"
      :filtered="Boolean(filters.search)"
      empty-title="Belum ada data paket tindakan"
      add-text="Tambah Paket Tindakan"
      @retry="loadData"
      @reset="handleFilter({ key: 'search', value: '' })"
      @add="openAddModal"
    />
    <template v-else>
      <ProcedurePackageTable
        :items="packages"
        :loading="loading"
        :sort-config="sortConfig"
        :pagination="pagination"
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
        @change="handlePageChange"
      />
    </template>

    <ProcedurePackageFormModal
      v-model="isModalOpen"
      :mode="modalMode"
      :packageId="selectedPackageId"
      @saved="handleSaved"
    />

    <BaseConfirmDialog
      :open="isDeleteDialogOpen"
      title="Hapus Paket Tindakan"
      :message="deleteMessage"
      confirm-text="Ya, Hapus"
      :loading="isDeleting"
      @close="closeDeleteDialog"
      @confirm="confirmDelete"
    />
  </div>
</template>
