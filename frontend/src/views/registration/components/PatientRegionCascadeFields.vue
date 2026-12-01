<script setup>
import BaseField from '@/components/ui/BaseField.vue'
import { fieldControlClass } from '@/components/ui/fieldControlClass'

defineProps({
  provinceId: {
    type: [String, Number],
    default: '',
  },
  regencyId: {
    type: [String, Number],
    default: '',
  },
  districtId: {
    type: [String, Number],
    default: '',
  },
  villageId: {
    type: [String, Number],
    default: '',
  },
  provinces: {
    type: Array,
    default: () => [],
  },
  regencies: {
    type: Array,
    default: () => [],
  },
  districts: {
    type: Array,
    default: () => [],
  },
  villages: {
    type: Array,
    default: () => [],
  },
  loadingRegencies: {
    type: Boolean,
    default: false,
  },
  loadingDistricts: {
    type: Boolean,
    default: false,
  },
  loadingVillages: {
    type: Boolean,
    default: false,
  },
  errors: {
    type: Object,
    default: () => ({}),
  },
  disabled: {
    type: Boolean,
    default: false,
  },
})

const emit = defineEmits(['province-change', 'regency-change', 'district-change', 'village-change'])
</script>

<template>
  <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
    <BaseField id="edit-province" v-slot="field" label="Provinsi" required :error="errors.province_id">
      <select
        :id="field.id"
        :value="String(provinceId || '')"
        :disabled="disabled"
        :aria-invalid="field.invalid || undefined"
        :aria-describedby="field['aria-describedby']"
        :aria-labelledby="field['aria-labelledby']"
        :class="fieldControlClass({ invalid: field.invalid })"
        @change="emit('province-change', $event.target.value)"
      >
        <option value="">-- silahkan pilih provinsi --</option>
        <option v-for="prov in provinces" :key="prov.id" :value="String(prov.id)">
          {{ prov.name || prov.nama }}
        </option>
      </select>
    </BaseField>

    <BaseField id="edit-regency" v-slot="field" label="Kabupaten" :error="errors.regency_id">
      <select
        :id="field.id"
        :value="String(regencyId || '')"
        :disabled="disabled || !provinceId || loadingRegencies"
        :aria-invalid="field.invalid || undefined"
        :aria-describedby="field['aria-describedby']"
        :aria-labelledby="field['aria-labelledby']"
        :class="fieldControlClass({ invalid: field.invalid })"
        @change="emit('regency-change', $event.target.value)"
      >
        <option value="">
          {{ loadingRegencies ? 'Memuat kabupaten...' : '-- silahkan pilih kabupaten --' }}
        </option>
        <option v-for="reg in regencies" :key="reg.id" :value="String(reg.id)">
          {{ reg.name || reg.nama }}
        </option>
      </select>
    </BaseField>

    <BaseField id="edit-district" v-slot="field" label="Kecamatan" :error="errors.district_id">
      <select
        :id="field.id"
        :value="String(districtId || '')"
        :disabled="disabled || !regencyId || loadingDistricts"
        :aria-invalid="field.invalid || undefined"
        :aria-describedby="field['aria-describedby']"
        :aria-labelledby="field['aria-labelledby']"
        :class="fieldControlClass({ invalid: field.invalid })"
        @change="emit('district-change', $event.target.value)"
      >
        <option value="">
          {{ loadingDistricts ? 'Memuat kecamatan...' : '-- silahkan pilih kecamatan --' }}
        </option>
        <option v-for="dist in districts" :key="dist.id" :value="String(dist.id)">
          {{ dist.name || dist.nama }}
        </option>
      </select>
    </BaseField>

    <BaseField id="edit-village" v-slot="field" label="Kelurahan" :error="errors.village_id">
      <select
        :id="field.id"
        :value="String(villageId || '')"
        :disabled="disabled || !districtId || loadingVillages"
        :aria-invalid="field.invalid || undefined"
        :aria-describedby="field['aria-describedby']"
        :aria-labelledby="field['aria-labelledby']"
        :class="fieldControlClass({ invalid: field.invalid })"
        @change="emit('village-change', $event.target.value)"
      >
        <option value="">
          {{ loadingVillages ? 'Memuat kelurahan...' : '-- silahkan pilih kelurahan --' }}
        </option>
        <option v-for="vil in villages" :key="vil.id" :value="String(vil.id)">
          {{ vil.name || vil.nama }}
        </option>
      </select>
    </BaseField>
  </div>
</template>
