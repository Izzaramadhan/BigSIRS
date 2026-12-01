<script setup>
import { computed, ref, watch } from 'vue'
import { Calendar, Save, Trash2 } from 'lucide-vue-next'
import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseDataTable from '@/components/ui/BaseDataTable.vue'
import BaseEmptyState from '@/components/ui/BaseEmptyState.vue'
import BaseField from '@/components/ui/BaseField.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BasePagination from '@/components/ui/BasePagination.vue'
import BaseSearchInput from '@/components/ui/BaseSearchInput.vue'
import BaseTextarea from '@/components/ui/BaseTextarea.vue'
import ClinicalSelect from './ClinicalSelect.vue'

const props = defineProps({
  unit: {
    type: String,
    required: true,
  },
  title: {
    type: String,
    required: true,
  },
  idPrefix: {
    type: String,
    required: true,
  },
  surgeries: {
    type: Object,
    required: true,
  },
  doctors: {
    type: Array,
    default: () => [],
  },
  scheduleOptions: {
    type: Object,
    default: () => ({ specialties: [], classes: [], roomsByClass: {} }),
  },
  defaultDoctor: {
    type: String,
    default: '',
  },
})

const emit = defineEmits(['add-order', 'remove-order'])

const pad2 = (n) => String(n).padStart(2, '0')
const formatNow = () => {
  const now = new Date()
  return `${pad2(now.getDate())}-${pad2(now.getMonth() + 1)}-${now.getFullYear()} ${pad2(now.getHours())}:${pad2(now.getMinutes())}`
}

const draft = ref({
  schedule: formatNow(),
  specialty: '',
  doctor: '',
  procedureType: '',
  roomClass: '',
  room: '',
  bed: '',
})

const localErr = ref('')
const perPage = ref(10)
const currentPage = ref(1)
const searchQuery = ref('')

const COLUMNS = [
  { key: 'no', label: 'No.', align: 'center', class: 'w-12' },
  { key: 'schedule', label: 'Jadwal Operasi' },
  { key: 'room', label: 'Kamar / Bed' },
  { key: 'specialty', label: 'Spesialisasi' },
  { key: 'procedure_name', label: 'Jenis Tindakan' },
  { key: 'doctor', label: 'Dokter' },
  { key: 'actions', label: 'Aksi', align: 'center', class: 'w-20' },
]

const specialtyOptions = computed(() => props.scheduleOptions?.specialties || [])
const doctorOptions = computed(() => {
  const base = Array.isArray(props.doctors) ? [...props.doctors] : []
  if (props.defaultDoctor && props.defaultDoctor !== '-' && props.defaultDoctor !== '—' && !base.includes(props.defaultDoctor)) {
    base.unshift(props.defaultDoctor)
  }
  return base
})
const classOptions = computed(() => props.scheduleOptions?.classes || [])
const roomsForSelectedClass = computed(() => {
  const map = props.scheduleOptions?.roomsByClass || {}
  return draft.value.roomClass && Array.isArray(map[draft.value.roomClass]) ? map[draft.value.roomClass] : []
})
const roomOptions = computed(() => roomsForSelectedClass.value.map((r) => r.name))
const bedOptions = computed(() => {
  const found = roomsForSelectedClass.value.find((r) => r.name === draft.value.room)
  return found && Array.isArray(found.beds) ? found.beds : []
})

watch(() => draft.value.roomClass, () => {
  if (!roomOptions.value.includes(draft.value.room)) {
    draft.value.room = ''
    draft.value.bed = ''
  }
})
watch(() => draft.value.room, () => {
  if (!bedOptions.value.includes(draft.value.bed)) draft.value.bed = ''
})

const filteredRows = computed(() => {
  const q = searchQuery.value.trim().toLowerCase()
  const list = (props.surgeries?.requests || []).filter((item) => item.unit === props.unit)
  if (!q) return list
  return list.filter((row) =>
    [row.schedule, row.room, row.bed, row.specialty, row.procedure_name, row.doctor].some((v) =>
      String(v || '').toLowerCase().includes(q),
    ),
  )
})

const totalPages = computed(() => Math.max(1, Math.ceil(filteredRows.value.length / perPage.value)))
const paginatedRows = computed(() => {
  const start = (currentPage.value - 1) * perPage.value
  return filteredRows.value.slice(start, start + perPage.value)
})

function handleSave() {
  if (!draft.value.schedule.trim() || !draft.value.specialty || !draft.value.doctor || !draft.value.procedureType.trim() || !draft.value.roomClass || !draft.value.room || !draft.value.bed) {
    localErr.value = 'Seluruh field wajib penjadwalan operasi harus dilengkapi.'
    return
  }
  localErr.value = ''
  emit('add-order', {
    bucket: 'surgery_requests',
    entry: {
      id: `${props.unit}-${Date.now()}`,
      unit: props.unit,
      schedule: draft.value.schedule.trim(),
      planned_date: draft.value.schedule.trim(),
      specialty: draft.value.specialty,
      doctor: draft.value.doctor,
      operator: draft.value.doctor,
      procedure_name: draft.value.procedureType.trim(),
      room_class: draft.value.roomClass,
      room: draft.value.room,
      bed: draft.value.bed,
    },
  })
  draft.value = { schedule: formatNow(), specialty: '', doctor: '', procedureType: '', roomClass: '', room: '', bed: '' }
}
</script>

<template>
  <section class="overflow-hidden rounded-xl border border-line bg-surface">
    <header class="border-b border-line bg-canvas px-5 py-3">
      <h3 class="text-sm font-bold tracking-wide text-fg">{{ title }}</h3>
    </header>

    <div class="space-y-5 p-5">
      <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
        <BaseField :id="`${idPrefix}-schedule`" v-slot="field" label="Jadwal Operasi">
          <BaseInput v-bind="field" v-model="draft.schedule" placeholder="DD-MM-YYYY HH:mm" />
        </BaseField>
        <div>
          <label :for="`${idPrefix}-kelas`" class="mb-1.5 block text-sm font-medium text-fg">Kelas <span class="text-danger">*</span></label>
          <ClinicalSelect :id="`${idPrefix}-kelas`" v-model="draft.roomClass" :options="classOptions" placeholder="-- pilih kelas --" />
        </div>
        <div>
          <label :for="`${idPrefix}-spesialisasi`" class="mb-1.5 block text-sm font-medium text-fg">Spesialisasi <span class="text-danger">*</span></label>
          <ClinicalSelect :id="`${idPrefix}-spesialisasi`" v-model="draft.specialty" :options="specialtyOptions" placeholder="-- pilih spesialisasi --" />
        </div>
        <div>
          <label :for="`${idPrefix}-kamar`" class="mb-1.5 block text-sm font-medium text-fg">Kamar / Bangsal <span class="text-danger">*</span></label>
          <ClinicalSelect :id="`${idPrefix}-kamar`" v-model="draft.room" :options="roomOptions" placeholder="-- pilih kamar --" />
        </div>
        <div>
          <label :for="`${idPrefix}-dokter`" class="mb-1.5 block text-sm font-medium text-fg">Dokter <span class="text-danger">*</span></label>
          <ClinicalSelect :id="`${idPrefix}-dokter`" v-model="draft.doctor" :options="doctorOptions" placeholder="-- pilih dokter --" />
        </div>
        <div>
          <label :for="`${idPrefix}-bed`" class="mb-1.5 block text-sm font-medium text-fg">Bed <span class="text-danger">*</span></label>
          <ClinicalSelect :id="`${idPrefix}-bed`" v-model="draft.bed" :options="bedOptions" placeholder="-- pilih bed --" />
        </div>
        <div class="md:col-span-2">
          <BaseField :id="`${idPrefix}-tindakan`" v-slot="field" label="Jenis Tindakan" required>
            <BaseTextarea v-bind="field" v-model="draft.procedureType" :rows="2" :placeholder="`Masukkan jenis tindakan ${unit}...`" />
          </BaseField>
        </div>
      </div>

      <BaseAlert v-if="localErr" tone="danger">{{ localErr }}</BaseAlert>

      <div class="flex justify-center">
        <BaseButton variant="primary" @click="handleSave">
          <Save class="size-4" aria-hidden="true" />
          <span>Tambah Jadwal {{ unit }}</span>
        </BaseButton>
      </div>

      <div class="border-t border-line pt-4">
        <div class="mb-3 flex justify-end">
          <BaseSearchInput :id="`${idPrefix}-search`" v-model="searchQuery" label="Cari jadwal operasi" placeholder="Cari dokter / tindakan / kamar..." />
        </div>

        <BaseDataTable :columns="COLUMNS" :rows="paginatedRows" caption="Tabel Permintaan Operasi">
          <template #cell-no="{ index }"><span class="font-mono text-xs text-fg-muted">{{ (currentPage - 1) * perPage + index + 1 }}</span></template>
          <template #cell-room="{ row }">{{ row.room }} - {{ row.bed }} ({{ row.room_class }})</template>
          <template #cell-actions="{ row }">
            <BaseButton size="icon" variant="ghost-danger" aria-label="Hapus jadwal" @click="emit('remove-order', { bucket: 'surgery_requests', id: row.id })">
              <Trash2 class="size-4" aria-hidden="true" />
            </BaseButton>
          </template>
          <template #empty><BaseEmptyState :framed="false" :icon="Calendar" title="Belum ada permintaan operasi" description="Lengkapi form di atas untuk menjadwalkan operasi." /></template>
        </BaseDataTable>

        <BasePagination v-if="filteredRows.length > 0" class="mt-3" :page="currentPage" :last-page="totalPages" :total="filteredRows.length" :from="(currentPage - 1) * perPage + 1" :to="Math.min(currentPage * perPage, filteredRows.length)" @change="currentPage = $event" />
      </div>
    </div>
  </section>
</template>
