<script setup>
import { ref } from 'vue'
import { ClipboardList, Minus, Plus } from 'lucide-vue-next'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseEmptyState from '@/components/ui/BaseEmptyState.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import { fieldControlClass } from '@/components/ui/fieldControlClass'

defineProps({
  bidan: {
    type: Object,
    required: true,
  },
  physicalHistory: {
    type: Array,
    default: () => [],
  },
})

const emit = defineEmits(['update-field', 'hpht-change'])

const isPhysicalHistoryOpen = ref(false)

function setField(key, value) {
  emit('update-field', { key, value })
}

function handleHphtChange(val) {
  setField('hpht', val)
  emit('hpht-change', val)
}
</script>

<template>
  <div class="space-y-5 text-sm">
    <section class="overflow-hidden rounded-xl border border-line bg-surface">
      <header class="border-b border-line bg-canvas px-5 py-3">
        <h4 class="text-sm font-bold text-fg">5. RIWAYAT KEHAMILAN SEKARANG</h4>
      </header>

      <div class="space-y-4 p-5">
        <div class="flex flex-wrap gap-4">
          <label class="inline-flex cursor-pointer items-center gap-2">
            <input type="checkbox" :checked="bidan.currently_pregnant" @change="setField('currently_pregnant', $event.target.checked)" />
            <span>Hamil</span>
          </label>
          <label class="inline-flex cursor-pointer items-center gap-2">
            <input type="checkbox" :checked="bidan.currently_not_pregnant" @change="setField('currently_not_pregnant', $event.target.checked)" />
            <span>Tidak Hamil</span>
          </label>
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
          <div>
            <label for="bidan-hpht" class="mb-1 block text-xs font-medium text-fg">HPHT</label>
            <BaseInput id="bidan-hpht" type="date" :model-value="bidan.hpht" @update:model-value="handleHphtChange" />
          </div>
          <div>
            <label for="bidan-hpl" class="mb-1 block text-xs font-medium text-fg">Taksiran Persalinan</label>
            <BaseInput id="bidan-hpl" type="date" :model-value="bidan.hpl" @update:model-value="setField('hpl', $event)" />
          </div>
          <div>
            <label for="bidan-gravida-order" class="mb-1 block text-xs font-medium text-fg">Kehamilan Ke</label>
            <BaseInput id="bidan-gravida-order" :model-value="bidan.pregnancy_order" @update:model-value="setField('pregnancy_order', $event)" />
          </div>
        </div>

        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
          <div class="flex flex-wrap items-center gap-3">
            <span class="font-medium text-fg">Riwayat ANC:</span>
            <label class="inline-flex cursor-pointer items-center gap-1.5"><input type="checkbox" :checked="bidan.anc_none" @change="setField('anc_none', $event.target.checked)" />Tidak</label>
            <label class="inline-flex cursor-pointer items-center gap-1.5"><input type="checkbox" :checked="bidan.anc_yes" @change="setField('anc_yes', $event.target.checked)" />Ya, Oleh:</label>
            <label class="inline-flex cursor-pointer items-center gap-1.5"><input type="checkbox" :checked="bidan.anc_obgyn" @change="setField('anc_obgyn', $event.target.checked)" />Dokter Kandungan</label>
            <label class="inline-flex cursor-pointer items-center gap-1.5"><input type="checkbox" :checked="bidan.anc_gp" @change="setField('anc_gp', $event.target.checked)" />Dokter Umum</label>
            <label class="inline-flex cursor-pointer items-center gap-1.5"><input type="checkbox" :checked="bidan.anc_midwife" @change="setField('anc_midwife', $event.target.checked)" />Bidan</label>
          </div>
          <div class="grid grid-cols-2 gap-3">
            <div>
              <label for="bidan-ga-weeks" class="mb-1 block text-xs font-medium text-fg">Usia Kehamilan (Minggu)</label>
              <BaseInput id="bidan-ga-weeks" :model-value="bidan.gestational_weeks" @update:model-value="setField('gestational_weeks', $event)" />
            </div>
            <div>
              <label for="bidan-ga-days" class="mb-1 block text-xs font-medium text-fg">Hari</label>
              <BaseInput id="bidan-ga-days" :model-value="bidan.gestational_days" @update:model-value="setField('gestational_days', $event)" />
            </div>
          </div>
        </div>
      </div>
    </section>

    <section class="overflow-hidden rounded-xl border border-line bg-surface">
      <header class="flex flex-wrap items-center justify-between gap-2 border-b border-line bg-canvas px-5 py-3">
        <h4 class="text-sm font-bold text-fg">PEMERIKSAAN FISIK (OBJEKTIF)</h4>
        <BaseButton
          variant="secondary"
          size="sm"
          :aria-expanded="isPhysicalHistoryOpen"
          @click="isPhysicalHistoryOpen = !isPhysicalHistoryOpen"
        >
          <component :is="isPhysicalHistoryOpen ? Minus : Plus" class="size-3.5" aria-hidden="true" />
          <span>Histori Pemeriksaan Fisik</span>
        </BaseButton>
      </header>

      <div v-if="isPhysicalHistoryOpen" class="border-b border-line bg-canvas/50 p-4">
        <BaseEmptyState
          v-if="physicalHistory.length === 0"
          :framed="false"
          :icon="ClipboardList"
          title="Belum ada histori pemeriksaan kebidanan"
          description="Histori pemeriksaan fisik kebidanan sebelumnya akan tampil apabila tersedia di riwayat."
        />
        <div v-else class="overflow-x-auto rounded-lg border border-line bg-surface">
          <table class="w-full border-collapse text-xs">
            <thead class="bg-canvas text-fg-muted">
              <tr>
                <th class="border-b border-line px-3 py-2 text-left">Tanggal</th>
                <th class="border-b border-line px-3 py-2 text-left">TFU</th>
                <th class="border-b border-line px-3 py-2 text-left">TBJ</th>
                <th class="border-b border-line px-3 py-2 text-left">DJJ</th>
                <th class="border-b border-line px-3 py-2 text-left">Posisi Janin</th>
                <th class="border-b border-line px-3 py-2 text-left">Bidan</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-line">
              <tr v-for="hist in physicalHistory" :key="hist.id">
                <td class="px-3 py-2 font-mono">{{ hist.date || '—' }}</td>
                <td class="px-3 py-2 font-mono">{{ hist.tfu || '—' }}</td>
                <td class="px-3 py-2 font-mono">{{ hist.tbj || '—' }}</td>
                <td class="px-3 py-2">{{ hist.djj || '—' }}</td>
                <td class="px-3 py-2">{{ hist.position || '—' }}</td>
                <td class="px-3 py-2">{{ hist.midwife || '—' }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <div class="space-y-5 p-5">
        <div class="space-y-3 border-b border-line pb-4">
          <h5 class="font-bold text-primary-strong">Pemeriksaan Abdomen</h5>
          <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-5">
            <div><label for="bidan-tfu" class="mb-1 block text-xs font-medium text-fg">TFU (cm)</label><BaseInput id="bidan-tfu" :model-value="bidan.tfu" @update:model-value="setField('tfu', $event)" /></div>
            <div><label for="bidan-tbj" class="mb-1 block text-xs font-medium text-fg">TBJ (gram)</label><BaseInput id="bidan-tbj" :model-value="bidan.tbj" @update:model-value="setField('tbj', $event)" /></div>
            <div><label for="bidan-djj" class="mb-1 block text-xs font-medium text-fg">DJJ (x/mnt)</label><BaseInput id="bidan-djj" :model-value="bidan.djj" @update:model-value="setField('djj', $event)" /></div>
            <div>
              <label for="bidan-djj-rhythm" class="mb-1 block text-xs font-medium text-fg">Irama DJJ</label>
              <select id="bidan-djj-rhythm" :value="bidan.djj_rhythm" :class="fieldControlClass()" @change="setField('djj_rhythm', $event.target.value)">
                <option value="Teratur">Teratur</option>
                <option value="Tidak Teratur">Tidak Teratur</option>
              </select>
            </div>
            <div><label for="bidan-his" class="mb-1 block text-xs font-medium text-fg">His</label><BaseInput id="bidan-his" :model-value="bidan.his" @update:model-value="setField('his', $event)" /></div>
          </div>

          <div class="grid grid-cols-1 gap-3 md:grid-cols-3">
            <div class="space-y-1.5 rounded-lg border border-line p-3">
              <p class="text-xs font-semibold text-fg-muted">Letak Janin</p>
              <div class="flex flex-wrap gap-3 text-xs">
                <label class="inline-flex items-center gap-1.5"><input type="checkbox" :checked="bidan.lie_longitudinal" @change="setField('lie_longitudinal', $event.target.checked)" />Memanjang</label>
                <label class="inline-flex items-center gap-1.5"><input type="checkbox" :checked="bidan.lie_transverse" @change="setField('lie_transverse', $event.target.checked)" />Melintang</label>
                <label class="inline-flex items-center gap-1.5"><input type="checkbox" :checked="bidan.lie_oblique" @change="setField('lie_oblique', $event.target.checked)" />Oblique</label>
              </div>
            </div>
            <div class="space-y-1.5 rounded-lg border border-line p-3">
              <p class="text-xs font-semibold text-fg-muted">Presentasi Janin</p>
              <div class="flex flex-wrap gap-3 text-xs">
                <label class="inline-flex items-center gap-1.5"><input type="checkbox" :checked="bidan.pres_head" @change="setField('pres_head', $event.target.checked)" />Kepala</label>
                <label class="inline-flex items-center gap-1.5"><input type="checkbox" :checked="bidan.pres_breech" @change="setField('pres_breech', $event.target.checked)" />Bokong</label>
                <label class="inline-flex items-center gap-1.5"><input type="checkbox" :checked="bidan.pres_other" @change="setField('pres_other', $event.target.checked)" />Lainnya</label>
              </div>
              <BaseInput :model-value="bidan.pres_note" placeholder="Keterangan presentasi..." @update:model-value="setField('pres_note', $event)" />
            </div>
            <div class="space-y-1.5 rounded-lg border border-line p-3">
              <p class="text-xs font-semibold text-fg-muted">Posisi &amp; Bekas Luka</p>
              <div class="flex flex-wrap gap-3 text-xs">
                <label class="inline-flex items-center gap-1.5"><input type="checkbox" :checked="bidan.pos_puki" @change="setField('pos_puki', $event.target.checked)" />PUKI</label>
                <label class="inline-flex items-center gap-1.5"><input type="checkbox" :checked="bidan.pos_puka" @change="setField('pos_puka', $event.target.checked)" />PUKA</label>
                <label class="inline-flex items-center gap-1.5"><input type="checkbox" :checked="bidan.scar_yes" @change="setField('scar_yes', $event.target.checked)" />Bekas Luka</label>
              </div>
              <BaseInput id="bidan-dra" :model-value="bidan.dra" placeholder="DRA (Diastesis Rektus Abdominis)" @update:model-value="setField('dra', $event)" />
            </div>
          </div>
        </div>

        <div class="space-y-3">
          <h5 class="font-bold text-primary-strong">Pemeriksaan Perineum dan Genitalia</h5>
          <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
            <div><label for="bidan-vt" class="mb-1 block text-xs font-medium text-fg">Pemeriksaan Dalam</label><BaseInput id="bidan-vt" :model-value="bidan.vaginal_exam" @update:model-value="setField('vaginal_exam', $event)" /></div>
            <div><label for="bidan-discharge" class="mb-1 block text-xs font-medium text-fg">Pengeluaran Pervaginam</label><BaseInput id="bidan-discharge" :model-value="bidan.vaginal_discharge" @update:model-value="setField('vaginal_discharge', $event)" /></div>
            <div><label for="bidan-bleeding-cc" class="mb-1 block text-xs font-medium text-fg">Jumlah Pendarahan (cc)</label><BaseInput id="bidan-bleeding-cc" :model-value="bidan.bleeding_amount" @update:model-value="setField('bleeding_amount', $event)" /></div>
          </div>
          <div class="flex flex-wrap gap-4">
            <label class="inline-flex cursor-pointer items-center gap-2"><input type="checkbox" :checked="bidan.perineum_intact" @change="setField('perineum_intact', $event.target.checked)" /><span>Perineum Utuh</span></label>
            <label class="inline-flex cursor-pointer items-center gap-2"><input type="checkbox" :checked="bidan.perineum_rupture" @change="setField('perineum_rupture', $event.target.checked)" /><span>Ruptur</span></label>
            <label class="inline-flex cursor-pointer items-center gap-2"><input type="checkbox" :checked="bidan.perineum_hecting" @change="setField('perineum_hecting', $event.target.checked)" /><span>Hecting</span></label>
          </div>
        </div>
      </div>
    </section>
  </div>
</template>
