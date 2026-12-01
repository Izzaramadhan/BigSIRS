<script setup>
import { ArrowLeft } from 'lucide-vue-next';
import BaseAlert from '@/components/ui/BaseAlert.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseListState from '@/components/ui/BaseListState.vue';
import BasePageHeader from '@/components/ui/BasePageHeader.vue';
import { useGoodsIssueDetail } from '@/composables/logistics/useGoodsIssueDetail';
import GoodsIssueDetailFormCard from './components/GoodsIssueDetailFormCard.vue';
import GoodsIssueDetailInfoCard from './components/GoodsIssueDetailInfoCard.vue';
import GoodsIssueDetailModals from './components/GoodsIssueDetailModals.vue';
import GoodsIssueDetailTableCard from './components/GoodsIssueDetailTableCard.vue';
import { formatGoodsIssueDate } from './components/goodsIssue.helpers';

const {
  issue,
  loading,
  detailError,
  detailRefreshError,
  submitting,
  isFormCollapsed,
  isDraft,
  isCompleted,
  isCancelled,
  canFinalize,
  formDetail,
  selectedMedicine,
  formErrors,
  normalizedWarehouses,
  optionsLoading,
  optionsError,
  maxAvailableStock,
  previewSubtotal,
  isFormValid,
  quantityHintText,
  quantityErrorMessage,
  recordsPerPage,
  tableSearch,
  currentPage,
  filteredDetailItems,
  totalDetailPages,
  tableDetailItems,
  detailFrom,
  detailTo,
  calculatedTotal,
  isEditItemModalOpen,
  itemToEdit,
  editQuantity,
  editErrors,
  isDeleteItemDialogOpen,
  itemToDelete,
  deleteItemConfirmMessage,
  isCancelDialogOpen,
  cancelError,
  loadIssueDetail,
  handleRetryOptions,
  handleRetryRefresh,
  handleStockSelected,
  handleStockCleared,
  resetDetailForm,
  handleAddItem,
  openEditItemModal,
  closeEditItemModal,
  handleSaveEditItem,
  openDeleteItemDialog,
  closeDeleteItemDialog,
  handleConfirmDeleteItem,
  handleFinalizeIssue,
  handleOpenCancel,
  closeCancelDialog,
  handleCancelConfirm,
  goBack,
  handlePrintBukti
} = useGoodsIssueDetail();

defineExpose({
  isFormCollapsed,
  formDetail
});
</script>

<template>
  <div class="flex min-w-0 flex-col gap-6 print:gap-4 print:p-0">
    <!-- Header Halaman -->
    <div class="print:hidden">
      <BasePageHeader
        title="Data Detail Pengeluaran"
        description="Informasi header dan pengelolaan daftar sediaan pengeluaran barang."
        :breadcrumbs="['Logistik', 'Pengeluaran Barang', 'Detail Pengeluaran']"
      >
        <template #actions>
          <BaseButton variant="secondary" @click="goBack">
            <template #icon><ArrowLeft class="size-4" aria-hidden="true" /></template>
            Kembali ke Daftar
          </BaseButton>
        </template>
      </BasePageHeader>
    </div>

    <!-- Header Khusus Cetak Bukti -->
    <div v-if="issue" class="hidden border-b border-line pb-3 print:block">
      <h2 class="text-lg font-bold text-fg">BUKTI PENGELUARAN BARANG</h2>
      <p class="text-xs text-fg-muted">
        {{ issue.issueNumber || `Dokumen #${issue.id}` }} • Tanggal:
        {{ formatGoodsIssueDate(issue) }} • Status: {{ issue.status || 'Draft' }}
      </p>
    </div>

    <!-- Loading Skeleton -->
    <div v-if="loading && !issue" class="flex flex-col gap-4 print:hidden">
      <div class="h-44 animate-pulse rounded-xl border border-line bg-surface" />
      <div class="h-56 animate-pulse rounded-xl border border-line bg-surface" />
    </div>

    <!-- Error saat gagal memuat awal detail -->
    <BaseListState
      v-else-if="detailError && !issue"
      framed
      :error="detailError"
      error-title="Gagal Memuat Detail Pengeluaran"
      retry-text="Coba Lagi"
      @retry="loadIssueDetail"
    />

    <div v-else-if="issue" class="flex flex-col gap-6 print:gap-4">
      <!-- Banner kegagalan muat ulang setelah write sukses -->
      <BaseAlert v-if="detailRefreshError" tone="warning" class="refresh-alert-banner print:hidden">
        <div class="flex flex-col gap-0.5">
          <strong class="font-semibold">Perubahan Sudah Tersimpan, Tetapi Gagal Menyegarkan Data.</strong>
          <span>{{ detailRefreshError }} Jangan ulangi aksi simpan yang sama.</span>
        </div>
        <template #action>
          <BaseButton variant="secondary" size="sm" :disabled="loading" @click="handleRetryRefresh">
            Muat Ulang Detail
          </BaseButton>
        </template>
      </BaseAlert>

      <GoodsIssueDetailInfoCard :issue="issue" :is-cancelled="isCancelled" />

      <GoodsIssueDetailFormCard
        v-model:warehouse-id="formDetail.warehouseId"
        v-model:quantity="formDetail.quantity"
        :is-draft="isDraft"
        :is-completed="isCompleted"
        :is-collapsed="isFormCollapsed"
        :stock-id="formDetail.stockId"
        :warehouse-name="formDetail.warehouseName"
        :issue-date="issue?.tanggal || issue?.issue_date || issue?.date"
        :warehouses="normalizedWarehouses"
        :selected-medicine="selectedMedicine"
        :form-errors="formErrors"
        :options-loading="optionsLoading"
        :options-error="optionsError"
        :submitting="submitting"
        :max-available-stock="maxAvailableStock"
        :preview-subtotal="previewSubtotal"
        :is-form-valid="isFormValid"
        :quantity-error-text="quantityErrorMessage"
        :quantity-hint-text="quantityHintText"
        @toggle-collapse="isFormCollapsed = !isFormCollapsed"
        @stock-select="handleStockSelected"
        @stock-clear="handleStockCleared"
        @retry-options="handleRetryOptions"
        @submit="handleAddItem"
        @reset="resetDetailForm"
      />

      <GoodsIssueDetailTableCard
        v-model:records-per-page="recordsPerPage"
        v-model:search-query="tableSearch"
        :issue="issue"
        :is-draft="isDraft"
        :is-completed="isCompleted"
        :submitting="submitting"
        :loading="loading"
        :can-finalize="canFinalize"
        :items="tableDetailItems"
        :total-items="filteredDetailItems.length"
        :current-page="currentPage"
        :total-pages="totalDetailPages"
        :from="detailFrom"
        :to="detailTo"
        :calculated-total="calculatedTotal"
        @page-change="currentPage = $event"
        @edit-item="openEditItemModal"
        @delete-item="openDeleteItemDialog"
        @back="goBack"
        @open-cancel="handleOpenCancel"
        @finalize="handleFinalizeIssue"
        @print="handlePrintBukti"
      />
    </div>

    <GoodsIssueDetailModals
      v-model:edit-quantity="editQuantity"
      :is-edit-open="isEditItemModalOpen"
      :item-to-edit="itemToEdit"
      :edit-error="editErrors"
      :is-delete-open="isDeleteItemDialogOpen"
      :item-to-delete="itemToDelete"
      :delete-message="deleteItemConfirmMessage"
      :is-cancel-open="isCancelDialogOpen"
      :issue="issue"
      :cancel-error="cancelError"
      :submitting="submitting"
      @close-edit="closeEditItemModal"
      @save-edit="handleSaveEditItem"
      @close-delete="closeDeleteItemDialog"
      @confirm-delete="handleConfirmDeleteItem"
      @close-cancel="closeCancelDialog"
      @confirm-cancel="handleCancelConfirm"
    />
  </div>
</template>
