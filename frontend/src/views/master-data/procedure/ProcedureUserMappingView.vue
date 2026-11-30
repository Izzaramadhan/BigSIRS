<script setup>
import { CircleAlert, Plus } from 'lucide-vue-next';
import BaseButton from '@/components/ui/BaseButton.vue';
import BasePageHeader from '@/components/ui/BasePageHeader.vue';
import BasePagination from '@/components/ui/BasePagination.vue';
import BaseEmptyState from '@/components/ui/BaseEmptyState.vue';
import BaseConfirmDialog from '@/components/ui/BaseConfirmDialog.vue';
import { ref, computed, onMounted } from 'vue';
import { useProcedureUserMappings } from '@/composables/master-data/procedure/useProcedureUserMappings';
import ProcedureUserMappingTable from '@/components/master-data/procedures/ProcedureUserMappingTable.vue';
import ProcedureUserMappingFilters from '@/components/master-data/procedures/ProcedureUserMappingFilters.vue';
import ProcedureUserMappingFormModal from '@/components/master-data/procedures/ProcedureUserMappingFormModal.vue';
import { useToast } from '@/composables/core/useToast';

const {
  mappings,
  pagination,
  loading,
  error,
  fetchMappings,
  deleteMapping
} = useProcedureUserMappings();

const isFormModalOpen = ref(false);
const isDeleteDialogOpen = ref(false);
const selectedMapping = ref(null);
const selectedMappingId = ref(null);
const isDeleting = ref(false);

const filters = ref({
  search: ''
});

const sortConfig = ref({
  column: 'created_at',
  direction: 'desc'
});

const toast = useToast();

const showToast = ({ type = 'success', title, message }) => {
  if (type === 'error') toast.error(message, title);
  else toast.success(message, title);
};

const loadData = () => {
  fetchMappings({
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

const handlePageChange = (page) => {
  pagination.current_page = page;
  loadData();
};

const openAddModal = () => {
  selectedMappingId.value = null;
  selectedMapping.value = null;
  isFormModalOpen.value = true;
};

const openEditModal = (item) => {
  selectedMappingId.value = item.id;
  selectedMapping.value = item;
  isFormModalOpen.value = true;
};

const handleSaved = (mode) => {
  isFormModalOpen.value = false;
  selectedMappingId.value = null;
  selectedMapping.value = null;
  showToast({
    type: 'success',
    title: 'Berhasil',
    message: mode === 'edit'
      ? 'Mapping tindakan user berhasil diperbarui.'
      : 'Mapping tindakan user berhasil ditambahkan.'
  });
  loadData();
};

const openDeleteDialog = (item) => {
  selectedMapping.value = item;
  isDeleteDialogOpen.value = true;
};

const closeDeleteDialog = () => {
  if (isDeleting.value) return;
  isDeleteDialogOpen.value = false;
  selectedMapping.value = null;
};

const confirmDelete = async () => {
  if (!selectedMapping.value || isDeleting.value) return;

  isDeleting.value = true;
  try {
    const result = await deleteMapping(selectedMapping.value.id);
    if (result.success) {
      isDeleteDialogOpen.value = false;
      selectedMapping.value = null;

      showToast({
        type: 'success',
        title: 'Berhasil',
        message: 'Mapping tindakan user berhasil dihapus.'
      });

      // Adjust pagination if deleting the only record on later page
      if (mappings.value.length === 1 && pagination.current_page > 1) {
        pagination.current_page -= 1;
      }
      loadData();
    } else {
      showToast({
        type: 'error',
        title: 'Gagal Menghapus',
        message: result.error?.response?.data?.message || 'Gagal menghapus mapping tindakan user.'
      });
    }
  } catch (err) {
    showToast({
      type: 'error',
      title: 'Gagal Menghapus',
      message: err.response?.data?.message || 'Gagal menghapus mapping tindakan user.'
    });
  } finally {
    isDeleting.value = false;
  }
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
  if (!selectedMapping.value) return '';
  const name = selectedMapping.value.procedure?.name || '';
  const users = selectedMapping.value.employees?.map(e => e.name).join(', ') || 'User';
  return `Apakah Anda yakin ingin menghapus mapping tindakan “${name}” dari user “${users}”? Penghapusan hanya melepaskan hubungan user dengan tindakan dan tidak menghapus data user maupun data tindakan.`;
});
</script>

<template>
  <div class="flex flex-col gap-6">
    <BasePageHeader
      title="Mapping Tindakan User"
      description="Kelola pemetaan tindakan dengan pegawai (medis/paramedis)"
      :breadcrumbs="['Dashboard', 'Master Data', 'Tindakan', 'Mapping Tindakan User']"
    >
      <template #actions>
        <BaseButton @click="openAddModal">
          <template #icon><Plus class="size-4" aria-hidden="true" /></template>
          Tambah Mapping
        </BaseButton>
      </template>
    </BasePageHeader>

    <ProcedureUserMappingFilters
      :filters="filters"
      :loading="loading"
      @filter="handleFilter"
      @refresh="loadData"
    />

    <BaseEmptyState
      v-if="error && !mappings.length"
      framed
      :icon="CircleAlert"
      tone="danger"
      title="Gagal memuat data"
      :description="error"
    >
      <template #action>
        <BaseButton variant="secondary" @click="loadData">Coba Lagi</BaseButton>
      </template>
    </BaseEmptyState>
    <template v-else>
      <ProcedureUserMappingTable
        :items="mappings"
        :loading="loading"
        :sort-config="sortConfig"
        :pagination="pagination"
        :search-keyword="filters.search"
        @sort="handleSort"
        @edit="openEditModal"
        @delete="openDeleteDialog"
        @add="openAddModal"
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

    <ProcedureUserMappingFormModal
      v-model="isFormModalOpen"
      :id="selectedMappingId"
      :item="selectedMapping"
      @saved="handleSaved"
    />

    <BaseConfirmDialog
      :open="isDeleteDialogOpen"
      title="Hapus Mapping Tindakan User"
      :message="deleteMessage"
      confirm-text="Ya, Hapus"
      :loading="isDeleting"
      @close="closeDeleteDialog"
      @confirm="confirmDelete"
    />
  </div>
</template>
