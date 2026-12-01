<script setup>
import { ref } from 'vue'
import { Plus, Trash2 } from 'lucide-vue-next'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseTextarea from '@/components/ui/BaseTextarea.vue'
import { fieldControlClass } from '@/components/ui/fieldControlClass'

const props = defineProps({
  bidan: {
    type: Object,
    required: true,
  },
})

const emit = defineEmits(['update-field'])

const marriageDraft = ref({
  date_or_age: '',
  husband_order: '',
})

const pastBirthDraft = ref({
  birth_date: '',
  place: '',
  gestation_val: '',
  gestation_unit: 'Minggu',
  delivery_type: '',
  helper: '',
  complication: '',
  child_gender_kb: '',
  child_status: '',
})

function setField(key, value) {
  emit('update-field', { key, value })
}

function addMarriageRow() {
  if (!marriageDraft.value.date_or_age && !marriageDraft.value.husband_order.trim()) return
  const nextRows = [
    ...(props.bidan.marriage_rows || []),
    {
      id: `MRG-${Date.now()}`,
      date_or_age: marriageDraft.value.date_or_age || '-',
      husband_order: marriageDraft.value.husband_order.trim() || '-',
    },
  ]
  setField('marriage_rows', nextRows)
  marriageDraft.value = { date_or_age: '', husband_order: '' }
}

function addPastBirth() {
  if (
    !pastBirthDraft.value.birth_date &&
    !pastBirthDraft.value.place.trim() &&
    !pastBirthDraft.value.delivery_type.trim()
  ) {
    return
  }
  const nextRows = [
    ...(props.bidan.past_pregnancies || []),
    {
      id: `PBR-${Date.now()}`,
      birth_date: pastBirthDraft.value.birth_date || '-',
      place: pastBirthDraft.value.place.trim() || '-',
      gestation: pastBirthDraft.value.gestation_val
        ? `${pastBirthDraft.value.gestation_val} ${pastBirthDraft.value.gestation_unit}`
        : '-',
      delivery_type: pastBirthDraft.value.delivery_type.trim() || '-',
      helper: pastBirthDraft.value.helper.trim() || '-',
      complication: pastBirthDraft.value.complication.trim() || '-',
      child_gender_kb: pastBirthDraft.value.child_gender_kb.trim() || '-',
      child_status: pastBirthDraft.value.child_status.trim() || '-',
    },
  ]
  setField('past_pregnancies', nextRows)
  pastBirthDraft.value = {
    birth_date: '',
    place: '',
    gestation_val: '',
    gestation_unit: 'Minggu',
    delivery_type: '',
    helper: '',
    complication: '',
    child_gender_kb: '',
    child_status: '',
  }
}
</script>

<template>
  <section class="overflow-hidden rounded-xl border border-line bg-surface">
    <header class="border-b border-line bg-canvas px-5 py-3">
      <h3 class="text-sm font-bold tracking-wide text-fg">ANAMNESIS (SUBJEKTIF)</h3>
    </header>

    <div class="space-y-6 p-5 text-sm">
      <div class="grid grid-cols-1 gap-4 border-b border-line pb-4 md:grid-cols-3">
        <div class="space-y-1.5">
          <span class="block font-medium text-fg">Informasi didapat dari</span>
          <div class="flex flex-wrap gap-4">
            <label class="inline-flex cursor-pointer items-center gap-2">
              <input
                type="checkbox"
                :checked="bidan.info_auto"
                @change="setField('info_auto', $event.target.checked)"
              />
              <span>Auto anamnesa</span>
            </label>
            <label class="inline-flex cursor-pointer items-center gap-2">
              <input
                type="checkbox"
                :checked="bidan.info_allo"
                @change="setField('info_allo', $event.target.checked)"
              />
              <span>Allo anamnesa</span>
            </label>
          </div>
        </div>
        <div>
          <label for="bidan-info-name" class="mb-1.5 block font-medium text-fg">Nama</label>
          <BaseInput
            id="bidan-info-name"
            :model-value="bidan.info_name"
            @update:model-value="setField('info_name', $event)"
          />
        </div>
        <div>
          <label for="bidan-info-relation" class="mb-1.5 block font-medium text-fg">Hubungan</label>
          <BaseInput
            id="bidan-info-relation"
            :model-value="bidan.info_relation"
            @update:model-value="setField('info_relation', $event)"
          />
        </div>
      </div>

      <div class="space-y-3 border-b border-line pb-4">
        <h4 class="font-bold text-primary-strong">1. Riwayat Menstruasi</h4>
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
          <div>
            <label for="bidan-menarche" class="mb-1 block text-xs font-medium text-fg">Menarche (Thn)</label>
            <BaseInput id="bidan-menarche" :model-value="bidan.menarche" @update:model-value="setField('menarche', $event)" />
          </div>
          <div>
            <label for="bidan-cycle" class="mb-1 block text-xs font-medium text-fg">Siklus (Hari)</label>
            <BaseInput id="bidan-cycle" :model-value="bidan.cycle" @update:model-value="setField('cycle', $event)" />
          </div>
          <div>
            <label for="bidan-duration" class="mb-1 block text-xs font-medium text-fg">Lama (Hari)</label>
            <BaseInput id="bidan-duration" :model-value="bidan.duration" @update:model-value="setField('duration', $event)" />
          </div>
          <div>
            <label for="bidan-volume" class="mb-1 block text-xs font-medium text-fg">Volume (Pembalut)</label>
            <BaseInput id="bidan-volume" :model-value="bidan.volume" @update:model-value="setField('volume', $event)" />
          </div>
        </div>

        <div class="flex flex-wrap items-center gap-6 pt-1">
          <label class="inline-flex cursor-pointer items-center gap-2">
            <input type="checkbox" :checked="bidan.cycle_regular" @change="setField('cycle_regular', $event.target.checked)" />
            <span>Siklus Teratur</span>
          </label>
          <label class="inline-flex cursor-pointer items-center gap-2">
            <input type="checkbox" :checked="bidan.cycle_irregular" @change="setField('cycle_irregular', $event.target.checked)" />
            <span>Siklus Tidak Teratur</span>
          </label>
          <label class="inline-flex cursor-pointer items-center gap-2">
            <input type="checkbox" :checked="bidan.menstrual_complaint_none" @change="setField('menstrual_complaint_none', $event.target.checked)" />
            <span>Tanpa Keluhan Haid</span>
          </label>
          <label class="inline-flex cursor-pointer items-center gap-2">
            <input type="checkbox" :checked="bidan.menstrual_complaint_yes" @change="setField('menstrual_complaint_yes', $event.target.checked)" />
            <span>Ada Keluhan Haid</span>
          </label>
        </div>

        <BaseTextarea
          :rows="2"
          :model-value="bidan.menstrual_complaint_note"
          placeholder="Catatan keluhan haid..."
          @update:model-value="setField('menstrual_complaint_note', $event)"
        />
      </div>

      <div class="space-y-4 border-b border-line pb-4">
        <h4 class="font-bold text-primary-strong">2. Riwayat Perkawinan &amp; Kehamilan</h4>
        <div class="flex flex-wrap items-center gap-4">
          <span class="font-medium text-fg">2.1 Perkawinan:</span>
          <label class="inline-flex cursor-pointer items-center gap-2">
            <input type="checkbox" :checked="bidan.married_yes" @change="setField('married_yes', $event.target.checked)" />
            <span>Menikah</span>
          </label>
          <label class="inline-flex cursor-pointer items-center gap-2">
            <input type="checkbox" :checked="bidan.married_no" @change="setField('married_no', $event.target.checked)" />
            <span>Belum Menikah</span>
          </label>
        </div>

        <div class="overflow-x-auto rounded-lg border border-line">
          <table class="w-full border-collapse text-xs">
            <thead class="bg-canvas text-fg-muted">
              <tr>
                <th class="border-b border-line px-3 py-2 text-left">Tanggal / Umur</th>
                <th class="border-b border-line px-3 py-2 text-left">Suami Ke-</th>
                <th class="w-24 border-b border-line px-3 py-2 text-center">Aksi</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-line">
              <tr v-for="row in bidan.marriage_rows" :key="row.id">
                <td class="px-3 py-2 font-mono">{{ row.date_or_age }}</td>
                <td class="px-3 py-2">{{ row.husband_order }}</td>
                <td class="px-3 py-2 text-center">
                  <BaseButton
                    size="icon"
                    variant="ghost-danger"
                    aria-label="Hapus riwayat perkawinan"
                    @click="setField('marriage_rows', bidan.marriage_rows.filter((r) => r.id !== row.id))"
                  >
                    <Trash2 class="size-3.5" aria-hidden="true" />
                  </BaseButton>
                </td>
              </tr>
              <tr class="bg-canvas/40">
                <td class="p-2"><BaseInput v-model="marriageDraft.date_or_age" type="date" /></td>
                <td class="p-2"><BaseInput v-model="marriageDraft.husband_order" placeholder="Suami ke..." /></td>
                <td class="p-2 text-center">
                  <BaseButton size="sm" variant="secondary" @click="addMarriageRow">
                    <Plus class="size-3.5" aria-hidden="true" />
                    <span>Tambah</span>
                  </BaseButton>
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
          <div class="space-y-2 rounded-lg border border-line p-3">
            <p class="font-semibold text-fg">2.2 Keluhan Hamil Muda</p>
            <div class="flex flex-wrap gap-3 text-xs">
              <label class="inline-flex cursor-pointer items-center gap-1.5"><input type="checkbox" :checked="bidan.early_nausea" @change="setField('early_nausea', $event.target.checked)" />Mual</label>
              <label class="inline-flex cursor-pointer items-center gap-1.5"><input type="checkbox" :checked="bidan.early_vomit" @change="setField('early_vomit', $event.target.checked)" />Muntah</label>
              <label class="inline-flex cursor-pointer items-center gap-1.5"><input type="checkbox" :checked="bidan.early_bleeding" @change="setField('early_bleeding', $event.target.checked)" />Pendarahan</label>
              <label class="inline-flex cursor-pointer items-center gap-1.5"><input type="checkbox" :checked="bidan.early_other" @change="setField('early_other', $event.target.checked)" />Lain-lain</label>
            </div>
            <BaseTextarea :rows="2" :model-value="bidan.early_note" placeholder="Keterangan keluhan hamil muda..." @update:model-value="setField('early_note', $event)" />
          </div>

          <div class="space-y-2 rounded-lg border border-line p-3">
            <p class="font-semibold text-fg">Keluhan Hamil Tua</p>
            <div class="flex flex-wrap gap-3 text-xs">
              <label class="inline-flex cursor-pointer items-center gap-1.5"><input type="checkbox" :checked="bidan.late_dizzy" @change="setField('late_dizzy', $event.target.checked)" />Pusing</label>
              <label class="inline-flex cursor-pointer items-center gap-1.5"><input type="checkbox" :checked="bidan.late_headache" @change="setField('late_headache', $event.target.checked)" />Sakit kepala</label>
              <label class="inline-flex cursor-pointer items-center gap-1.5"><input type="checkbox" :checked="bidan.late_bleeding" @change="setField('late_bleeding', $event.target.checked)" />Pendarahan</label>
              <label class="inline-flex cursor-pointer items-center gap-1.5"><input type="checkbox" :checked="bidan.late_other" @change="setField('late_other', $event.target.checked)" />Lain-lain</label>
            </div>
            <BaseTextarea :rows="2" :model-value="bidan.late_note" placeholder="Keterangan keluhan hamil tua..." @update:model-value="setField('late_note', $event)" />
          </div>
        </div>

        <div class="space-y-3">
          <p class="font-semibold text-fg">2.3 Kehamilan, Persalinan dan Nifas yang Lalu</p>
          <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
            <div><label for="bidan-g" class="mb-1 block text-xs font-medium text-fg">G</label><BaseInput id="bidan-g" :model-value="bidan.g" @update:model-value="setField('g', $event)" /></div>
            <div><label for="bidan-p" class="mb-1 block text-xs font-medium text-fg">P</label><BaseInput id="bidan-p" :model-value="bidan.p" @update:model-value="setField('p', $event)" /></div>
            <div><label for="bidan-a" class="mb-1 block text-xs font-medium text-fg">A</label><BaseInput id="bidan-a" :model-value="bidan.a" @update:model-value="setField('a', $event)" /></div>
            <div><label for="bidan-hidup" class="mb-1 block text-xs font-medium text-fg">Hidup</label><BaseInput id="bidan-hidup" :model-value="bidan.hidup" @update:model-value="setField('hidup', $event)" /></div>
          </div>

          <div class="overflow-x-auto rounded-lg border border-line">
            <table class="w-full border-collapse text-xs">
              <thead class="bg-canvas text-fg-muted">
                <tr>
                  <th class="border-b border-line px-2 py-2 text-left">Tgl Lahir</th>
                  <th class="border-b border-line px-2 py-2 text-left">Tempat</th>
                  <th class="border-b border-line px-2 py-2 text-left">Usia</th>
                  <th class="border-b border-line px-2 py-2 text-left">Jenis Persalinan</th>
                  <th class="border-b border-line px-2 py-2 text-left">Penolong</th>
                  <th class="border-b border-line px-2 py-2 text-center">Aksi</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-line">
                <tr v-for="row in bidan.past_pregnancies" :key="row.id">
                  <td class="px-2 py-2 font-mono">{{ row.birth_date }}</td>
                  <td class="px-2 py-2">{{ row.place }}</td>
                  <td class="px-2 py-2">{{ row.gestation }}</td>
                  <td class="px-2 py-2">{{ row.delivery_type }}</td>
                  <td class="px-2 py-2">{{ row.helper }}</td>
                  <td class="px-2 py-2 text-center">
                    <BaseButton size="icon" variant="ghost-danger" aria-label="Hapus riwayat persalinan" @click="setField('past_pregnancies', bidan.past_pregnancies.filter((r) => r.id !== row.id))">
                      <Trash2 class="size-3.5" aria-hidden="true" />
                    </BaseButton>
                  </td>
                </tr>
                <tr class="bg-canvas/40">
                  <td class="p-1.5"><BaseInput v-model="pastBirthDraft.birth_date" type="date" /></td>
                  <td class="p-1.5"><BaseInput v-model="pastBirthDraft.place" placeholder="RS / BPM" /></td>
                  <td class="p-1.5 flex gap-1"><BaseInput v-model="pastBirthDraft.gestation_val" placeholder="39" /><select v-model="pastBirthDraft.gestation_unit" :class="[fieldControlClass(), 'w-20']"><option value="Minggu">Mgg</option><option value="Bulan">Bln</option></select></td>
                  <td class="p-1.5"><BaseInput v-model="pastBirthDraft.delivery_type" placeholder="Spontan / SC" /></td>
                  <td class="p-1.5"><BaseInput v-model="pastBirthDraft.helper" placeholder="Bidan / SpOG" /></td>
                  <td class="p-1.5 text-center"><BaseButton size="sm" variant="secondary" @click="addPastBirth">Tambah</BaseButton></td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>

      <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
        <div class="space-y-2">
          <h4 class="font-bold text-primary-strong">3. Riwayat KB</h4>
          <div class="flex flex-wrap gap-4">
            <label class="inline-flex cursor-pointer items-center gap-2"><input type="checkbox" :checked="bidan.kb_none" @change="setField('kb_none', $event.target.checked)" /><span>Tidak Pernah</span></label>
            <label class="inline-flex cursor-pointer items-center gap-2"><input type="checkbox" :checked="bidan.kb_yes" @change="setField('kb_yes', $event.target.checked)" /><span>Pernah</span></label>
          </div>
          <div class="grid grid-cols-2 gap-2">
            <BaseInput :model-value="bidan.kb_method" placeholder="Metode KB" @update:model-value="setField('kb_method', $event)" />
            <BaseInput :model-value="bidan.kb_duration" placeholder="Lama pemakaian" @update:model-value="setField('kb_duration', $event)" />
          </div>
        </div>

        <div class="space-y-2">
          <h4 class="font-bold text-primary-strong">4. Riwayat Penyakit Ginekologi</h4>
          <div class="flex flex-wrap gap-4">
            <label class="inline-flex cursor-pointer items-center gap-2"><input type="checkbox" :checked="bidan.gynecology_none" @change="setField('gynecology_none', $event.target.checked)" /><span>Tidak Ada</span></label>
            <label class="inline-flex cursor-pointer items-center gap-2"><input type="checkbox" :checked="bidan.gynecology_yes" @change="setField('gynecology_yes', $event.target.checked)" /><span>Ada</span></label>
          </div>
          <BaseInput :model-value="bidan.gynecology_note" placeholder="Keterangan ginekologi..." @update:model-value="setField('gynecology_note', $event)" />
        </div>
      </div>
    </div>
  </section>
</template>
