<script setup>
import { computed, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { ArrowLeft, RefreshCw } from 'lucide-vue-next'
import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BasePageHeader from '@/components/ui/BasePageHeader.vue'
import { useToast } from '@/composables/core/useToast'
import { normalizeLabDpjpDoctors } from '@/composables/examination/examination.helpers'
import { useExaminationCatalogs } from '@/composables/examination/useExaminationCatalogs'
import { useExaminationWorkspace } from '@/composables/examination/useExaminationWorkspace'
import ExaminationPatientHeaderCard from './components/patient/ExaminationPatientHeaderCard.vue'
import ExaminationWorkspaceTabs from './components/patient/ExaminationWorkspaceTabs.vue'
import ExaminationTabHistory from './components/patient/ExaminationTabHistory.vue'
import ExaminationTabAllergy from './components/patient/ExaminationTabAllergy.vue'
import ExaminationTabClinical from './components/patient/ExaminationTabClinical.vue'
import ExaminationTabDiagnosis from './components/patient/ExaminationTabDiagnosis.vue'
import ExaminationTabProcedures from './components/patient/ExaminationTabProcedures.vue'
import ExaminationTabOrderResep from './components/patient/ExaminationTabOrderResep.vue'
import ExaminationTabOrderLab from './components/patient/ExaminationTabOrderLab.vue'
import ExaminationTabOrderRadiologi from './components/patient/ExaminationTabOrderRadiologi.vue'
import ExaminationTabOperasiSchedule from './components/patient/ExaminationTabOperasiSchedule.vue'
import ExaminationTabOperasiLaporan from './components/patient/ExaminationTabOperasiLaporan.vue'
import ExaminationTabResume from './components/patient/ExaminationTabResume.vue'
import ExaminationTabBilling from './components/patient/ExaminationTabBilling.vue'

const route = useRoute()
const router = useRouter()
const toast = useToast()

const { catalogs, loadingCatalogs, catalogErrors, loadCatalogs } = useExaminationCatalogs()
const ws = useExaminationWorkspace()

const TAB_MENUS = {
  pemeriksaan: [
    { key: 'bidan', label: 'ASESMEN AWAL BIDAN' },
    { key: 'dokter', label: 'ASESMEN AWAL DOKTER' },
    { key: 'perawat', label: 'ASESMEN AWAL PERAWAT' },
    { key: 'hais', label: 'MONITOR HAIS' },
  ],
  order: [
    { key: 'pharmacy', label: 'RESEP' },
    { key: 'lab', label: 'LABORATORIUM' },
    { key: 'radiology', label: 'RADIOLOGI' },
  ],
  operasi: [
    { key: 'vk', label: 'VK' },
    { key: 'ibs', label: 'IBS' },
    { key: 'surgery_report', label: 'LAPORAN OPERASI' },
  ],
}

const activeTab = ref('riwayat')
const activeSubTabs = ref({
  pemeriksaan: 'dokter',
  order: 'pharmacy',
  operasi: 'ibs',
})

const labDpjpDoctors = computed(() => normalizeLabDpjpDoctors(catalogs.doctors))

ws.loadPatientData(route.params.id)
loadCatalogs()

watch(
  () => route.params.id,
  (id) => {
    activeTab.value = 'riwayat'
    ws.loadPatientData(id)
  },
)
</script>

<template>
  <div class="space-y-6">
    <BasePageHeader
      title="Rekam Medis Pasien"
      description="Pemeriksaan klinis terintegrasi: Alergi, Asesmen, Diagnosis, Tindakan, Order, dan Resume Medis."
      :breadcrumbs="['Pelayanan Klinis', 'Pemeriksaan', ws.patientSummary.value.patient_name || 'Pasien']"
    >
      <template #actions>
        <BaseButton variant="secondary" @click="router.push('/pemeriksaan')">
          <ArrowLeft class="size-4" aria-hidden="true" />
          <span>Kembali ke Daftar</span>
        </BaseButton>
      </template>
    </BasePageHeader>

    <BaseAlert v-if="ws.isLoadingPatient.value" tone="info">
      <span>Memuat data kunjungan pasien... Aksi simpan dikunci hingga pemuatan selesai.</span>
    </BaseAlert>

    <BaseAlert v-else-if="ws.loadPatientError.value" tone="danger">
      <span><strong>Gagal Memuat Pasien:</strong> {{ ws.loadPatientError.value }}</span>
      <template #action>
        <div class="flex gap-2">
          <BaseButton variant="secondary" size="sm" :loading="ws.isLoadingPatient.value" @click="ws.loadPatientData(route.params.id)">
            Muat Ulang
          </BaseButton>
          <BaseButton variant="ghost" size="sm" @click="router.push('/pemeriksaan')">
            Kembali ke Daftar
          </BaseButton>
        </div>
      </template>
    </BaseAlert>

    <BaseAlert v-else-if="catalogErrors.length > 0" tone="warning">
      <span>Sebagian katalog master ({{ catalogErrors.join(', ') }}) gagal dimuat dari server.</span>
      <template #action>
        <BaseButton variant="secondary" size="sm" :loading="loadingCatalogs" @click="loadCatalogs">
          <RefreshCw class="size-3.5" aria-hidden="true" />
          <span>Muat Ulang Katalog</span>
        </BaseButton>
      </template>
    </BaseAlert>

    <ExaminationPatientHeaderCard :patient="ws.patientSummary.value" />

    <section class="overflow-visible rounded-xl border border-line bg-surface">
      <ExaminationWorkspaceTabs
        :active-tab="activeTab"
        :active-sub-tabs="activeSubTabs"
        :has-allergy="ws.hasAllergy.value"
        :tab-menus="TAB_MENUS"
        @select-tab="activeTab = $event"
        @select-sub-tab="({ tab, subKey }) => { activeTab = tab; activeSubTabs = { ...activeSubTabs, [tab]: subKey } }"
      />

      <div :key="ws.workspaceVisitKey.value" class="p-5">
        <ExaminationTabHistory v-if="activeTab === 'riwayat'" :visit-history="ws.patientSummary.value.visit_history" />

        <ExaminationTabAllergy
          v-else-if="activeTab === 'alergi'"
          :allergy-note="ws.allergyNote.value"
          :saving="ws.savingFlags.value.allergy"
          :disabled="ws.isSaveLocked.value"
          @save-allergy="ws.handleSaveAllergy"
        />

        <ExaminationTabClinical
          v-else-if="activeTab === 'pemeriksaan'"
          :sub-tab="activeSubTabs.pemeriksaan"
          :patient="ws.patientSummary.value"
          :clinical-form="ws.clinicalForm.value"
          :surgeries="ws.surgeries.value"
          :doctors="catalogs.doctors"
          :midwives="catalogs.midwives"
          :physical-history="[]"
          :saving="ws.savingFlags.value.clinical"
          :bidan-saving="ws.savingFlags.value.bidan"
          :hais-saving="ws.savingFlags.value.hais"
          :can-save-bidan="ws.canSaveBidan.value"
          :bidan-persisted="ws.bidanPersisted.value"
          :bidan-save-error="ws.bidanSaveError.value"
          :can-save-hais="ws.canSaveHais.value"
          :hais-persisted="ws.haisPersisted.value"
          :hais-save-error="ws.haisSaveError.value"
          :disabled="ws.isSaveLocked.value"
          @update-clinical="ws.handleUpdateClinical"
          @save-clinical="ws.handleSaveClinical"
          @save-bidan="ws.handleSaveBidan"
          @save-hais="ws.handleSaveHais"
        />

        <ExaminationTabDiagnosis
          v-else-if="activeTab === 'diagnosis'"
          :initial-diagnosis="ws.patientSummary.value.initial_diagnosis"
          :diagnosis-form="ws.diagnosisForm.value"
          :diagnoses="ws.diagnoses.value"
          :icd9-list="ws.icd9List.value"
          :icd10-catalog="catalogs.icd10"
          :icd9-catalog="catalogs.icd9"
          :saving="ws.savingFlags.value.diagnosis"
          :disabled="ws.isSaveLocked.value"
          @update-diagnosis-form="({ key, value }) => { ws.diagnosisForm.value = { ...ws.diagnosisForm.value, [key]: value } }"
          @add-diagnosis="ws.handleAddDiagnosis"
          @update-diagnosis-row="({ id, patch }) => { ws.diagnoses.value = ws.diagnoses.value.map((d) => (d.id === id ? { ...d, ...patch } : d)) }"
          @remove-diagnosis="ws.handleRemoveDiagnosis"
          @add-icd9="ws.icd9List.value = [...ws.icd9List.value, $event]"
          @update-icd9-row="({ id, patch }) => { ws.icd9List.value = ws.icd9List.value.map((p) => (p.id === id ? { ...p, ...patch } : p)) }"
          @remove-icd9="ws.icd9List.value = ws.icd9List.value.filter((p) => p.id !== $event)"
          @save-diagnosis="ws.handleSaveDiagnosis"
        />

        <ExaminationTabProcedures
          v-else-if="activeTab === 'tindakan'"
          :procedures="ws.procedures.value"
          :procedure-catalog="catalogs.procedures"
          :package-catalog="catalogs.procedurePackages"
          :doctors="catalogs.doctors"
          :paramedics="catalogs.paramedics"
          :default-doctor="ws.patientSummary.value.doctor"
          :saving="ws.savingFlags.value.procedure"
          :disabled="ws.isSaveLocked.value"
          @add-procedure="ws.handleAddProcedure"
          @update-procedure-row="({ id, patch }) => { ws.procedures.value = ws.procedures.value.map((p) => (p.id === id ? { ...p, ...patch } : p)) }"
          @remove-procedure="ws.handleRemoveProcedure"
          @save-procedures="!ws.isSaveLocked.value && toast.success('Daftar tindakan medis telah diperbarui.')"
        />

        <ExaminationTabOrderResep
          v-else-if="activeTab === 'order' && activeSubTabs.order === 'pharmacy'"
          :orders="ws.orders.value"
          :medicines-catalog="catalogs.medicines"
          :package-catalog="catalogs.medicinePackages"
          :prescription-history="ws.prescriptionHistory.value"
          :warehouse-options="catalogs.warehouses"
          :signa-options="catalogs.signas"
          :usage-rule-options="catalogs.usageRules"
          :saving="ws.savingFlags.value.resep"
          :can-save-racikan="ws.canSaveRacikan.value"
          :racikan-save-error="ws.racikanSaveError.value"
          :disabled="ws.isSaveLocked.value"
          @add-order="ws.handleAddOrder"
          @update-order-row="ws.handleUpdateOrderRow"
          @remove-order="ws.handleRemoveOrder"
          @save-resep="ws.handleSaveResep"
        />

        <ExaminationTabOrderLab
          v-else-if="activeTab === 'order' && activeSubTabs.order === 'lab'"
          :orders="ws.orders.value"
          :lab-catalog="catalogs.labCatalog"
          :doctors="catalogs.doctors"
          :lab-dpjp-doctors="labDpjpDoctors"
          :lab-staff="catalogs.labStaff"
          :lab-history="ws.labHistory.value"
          :default-doctor="ws.patientSummary.value.doctor"
          :saving="ws.savingFlags.value.lab"
          :disabled="ws.isSaveLocked.value"
          @save-lab-order="ws.handleSaveLabOrder"
          @remove-order="ws.handleRemoveOrder"
        />

        <ExaminationTabOrderRadiologi
          v-else-if="activeTab === 'order' && activeSubTabs.order === 'radiology'"
          :orders="ws.orders.value"
          :radiology-catalog="{ umum: catalogs.radiologyUmum, koas: catalogs.radiologyKoas }"
          :radiology-history="ws.radiologyHistory.value"
          :saving="ws.savingFlags.value.radiology"
          :disabled="ws.isSaveLocked.value"
          @save-radiology-order="ws.handleSaveRadiologyOrder"
          @remove-order="ws.handleRemoveOrder"
        />

        <ExaminationTabOperasiSchedule
          v-else-if="activeTab === 'operasi' && (activeSubTabs.operasi === 'vk' || activeSubTabs.operasi === 'ibs')"
          :key="activeSubTabs.operasi"
          :unit="activeSubTabs.operasi === 'vk' ? 'VK' : 'IBS'"
          :title="activeSubTabs.operasi === 'vk' ? 'OPERASI VK' : 'IBS'"
          :id-prefix="activeSubTabs.operasi"
          :surgeries="ws.surgeries.value"
          :doctors="catalogs.doctors"
          :schedule-options="catalogs.surgery"
          :default-doctor="ws.patientSummary.value.doctor"
          @add-order="ws.handleAddOrder"
          @remove-order="ws.handleRemoveOrder"
        />

        <ExaminationTabOperasiLaporan
          v-else-if="activeTab === 'operasi' && activeSubTabs.operasi === 'surgery_report'"
          :surgeries="ws.surgeries.value"
          :can-save="ws.canSaveSurgeryReport.value"
          :saving="ws.savingFlags.value.surgeryReport"
          :disabled="ws.isSaveLocked.value"
          :persisted="ws.surgeryReportPersisted.value"
          :saved-findings="ws.surgeryReportSavedFindings.value"
          :save-error="ws.surgeryReportError.value"
          @update:findings="ws.surgeries.value = { ...ws.surgeries.value, report: { ...ws.surgeries.value.report, findings: $event } }"
          @save-surgery-report="ws.handleSaveSurgeryReport"
        />

        <ExaminationTabResume
          v-else-if="activeTab === 'resume'"
          :patient="ws.patientSummary.value"
          :allergy-note="ws.allergyNote.value"
          :clinical-form="ws.clinicalForm.value"
          :diagnosis-form="ws.diagnosisForm.value"
          :diagnoses="ws.diagnoses.value"
          :icd9-list="ws.icd9List.value"
          :procedures="ws.procedures.value"
          :orders="ws.orders.value"
          :doctors="catalogs.doctors"
          :paramedics="catalogs.paramedics"
          :saving="ws.savingFlags.value.complete"
          :disabled="ws.isSaveLocked.value"
          @update-resume="({ key, value }) => ws.handleUpdateClinical({ section: 'resume', patch: { [key]: value } })"
          @print-resume="toast.success(`Menyiapkan dokumen cetak resume medis ${ws.patientSummary.value.patient_name}.`)"
          @complete-examination="ws.handleCompleteExam"
        />

        <ExaminationTabBilling
          v-else-if="activeTab === 'tagihan'"
          :patient="ws.patientSummary.value"
          :procedures="ws.procedures.value"
          :orders="ws.orders.value"
          :saving="ws.savingFlags.value.complete"
          :disabled="ws.isSaveLocked.value"
          @complete-examination="ws.handleCompleteExam"
        />
      </div>
    </section>
  </div>
</template>
