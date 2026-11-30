<script setup>
import { onMounted } from 'vue';
import { CircleAlert } from 'lucide-vue-next';
import BaseBadge from '@/components/ui/BaseBadge.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseDataTable from '@/components/ui/BaseDataTable.vue';
import BaseEmptyState from '@/components/ui/BaseEmptyState.vue';
import BaseListState from '@/components/ui/BaseListState.vue';
import BasePageHeader from '@/components/ui/BasePageHeader.vue';
import { useReportGroups } from '@/composables/master-data/useReportGroups';

const {
  reportGroups,
  loading,
  error,
  fetchReportGroups,
} = useReportGroups();

const columns = [
  { key: 'no', label: 'No', align: 'center', class: 'w-16' },
  { key: 'name', label: 'Nama', class: 'min-w-48' },
  { key: 'description', label: 'Deskripsi', class: 'min-w-56' },
  { key: 'type', label: 'Tipe', class: 'w-36 whitespace-nowrap' },
  { key: 'is_active', label: 'Status', align: 'center', class: 'w-28' },
];

const loadData = () => fetchReportGroups({ per_page: 100 });

onMounted(() => {
  loadData();
});
</script>

<template>
  <div class="flex flex-col gap-6">
    <BasePageHeader
      title="Kelompok Laporan"
      description="Master Data Kelompok Laporan (Read-only sementara)"
      :breadcrumbs="['Dashboard', 'Master Data', 'Kelompok Laporan']"
    />

    <BaseEmptyState
      v-if="error"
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

    <BaseDataTable
      v-else
      :columns="columns"
      :rows="reportGroups || []"
      :loading="loading"
      caption="Daftar kelompok laporan"
    >
      <template #cell-no="{ index }">
        <span class="text-fg-muted">{{ index + 1 }}</span>
      </template>

      <template #cell-description="{ row }">
        <span class="text-fg-muted">{{ row.description || '-' }}</span>
      </template>

      <template #cell-type="{ row }">
        <span class="text-fg-muted">{{ row.type || '-' }}</span>
      </template>

      <template #cell-is_active="{ row }">
        <BaseBadge :tone="row.is_active ? 'success' : 'danger'">
          {{ row.is_active ? 'Aktif' : 'Nonaktif' }}
        </BaseBadge>
      </template>

      <template #empty>
        <BaseListState
          :framed="false"
          empty-title="Belum ada data kelompok laporan"
          empty-description="Data kelompok laporan belum tersedia."
        />
      </template>
    </BaseDataTable>
  </div>
</template>
