<script setup>
import { CreditCard, GraduationCap, MapPin, User } from 'lucide-vue-next'
import BaseBadge from '@/components/ui/BaseBadge.vue'
import { formatDateWithAge, formatGender, maskNik } from '@/utils/patientFormatters'

defineProps({
  patient: {
    type: Object,
    required: true,
  },
})

function formatPhone(phone) {
  if (!phone || phone === '0' || phone === '-' || phone === '00') {
    return '—'
  }
  return phone
}

function hasAllergy(patient) {
  const status = patient.allergies?.status
  const notes = patient.allergies?.notes
  return status === 'ada' || status === 'ya' || (Boolean(notes) && notes !== 'Tidak ada alergi')
}
</script>

<template>
  <div id="tabpanel-info" role="tabpanel" aria-labelledby="tab-info" class="flex flex-col gap-4">
    <section class="rounded-xl border border-line bg-canvas p-4">
      <h4 class="mb-3 flex items-center gap-2 text-sm font-semibold text-fg">
        <User class="size-4 text-primary-strong" aria-hidden="true" />
        <span>Identitas Pribadi Pasien</span>
      </h4>
      <dl class="grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
        <div>
          <dt class="text-xs text-fg-muted">Nomor Rekam Medis (RM)</dt>
          <dd class="mt-0.5 font-mono font-bold text-primary-strong">
            {{ patient.medical_record_number || '—' }}
          </dd>
        </div>
        <div>
          <dt class="text-xs text-fg-muted">Nomor Induk Kependudukan (NIK)</dt>
          <dd class="mt-0.5 font-mono text-fg">{{ maskNik(patient.nik) }}</dd>
        </div>
        <div>
          <dt class="text-xs text-fg-muted">Nama Lengkap Pasien</dt>
          <dd class="mt-0.5 font-semibold text-fg">{{ patient.name || '—' }}</dd>
        </div>
        <div>
          <dt class="text-xs text-fg-muted">Jenis Kelamin</dt>
          <dd class="mt-0.5 text-fg">{{ formatGender(patient.gender) }}</dd>
        </div>
        <div>
          <dt class="text-xs text-fg-muted">Tempat &amp; Tanggal Lahir</dt>
          <dd class="mt-0.5 text-fg">
            {{ patient.birth_place ? `${patient.birth_place}, ` : '' }}{{ formatDateWithAge(patient.birth_date) }}
          </dd>
        </div>
        <div>
          <dt class="text-xs text-fg-muted">Kebangsaan</dt>
          <dd class="mt-0.5 text-fg">{{ patient.nationality || 'WNI' }}</dd>
        </div>
        <div>
          <dt class="text-xs text-fg-muted">Golongan Darah</dt>
          <dd class="mt-0.5">
            <BaseBadge v-if="patient.blood_type && patient.blood_type !== '-'" tone="danger">
              {{ patient.blood_type }}
            </BaseBadge>
            <span v-else class="text-fg-muted">—</span>
          </dd>
        </div>
        <div>
          <dt class="text-xs text-fg-muted">Agama</dt>
          <dd class="mt-0.5 text-fg">{{ patient.religion || '—' }}</dd>
        </div>
        <div>
          <dt class="text-xs text-fg-muted">Status Perkawinan</dt>
          <dd class="mt-0.5 text-fg">{{ patient.marital_status || '—' }}</dd>
        </div>
        <div>
          <dt class="text-xs text-fg-muted">Riwayat Alergi</dt>
          <dd class="mt-0.5">
            <BaseBadge v-if="hasAllergy(patient)" tone="danger">
              Ada Alergi: {{ patient.allergies?.notes || 'Tercatat' }}
            </BaseBadge>
            <span v-else class="text-fg-muted">Tidak ada catatan alergi</span>
          </dd>
        </div>
      </dl>
    </section>

    <section class="rounded-xl border border-line bg-canvas p-4">
      <h4 class="mb-3 flex items-center gap-2 text-sm font-semibold text-fg">
        <MapPin class="size-4 text-primary-strong" aria-hidden="true" />
        <span>Alamat Domisili &amp; Kontak</span>
      </h4>
      <dl class="grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
        <div class="sm:col-span-2">
          <dt class="text-xs text-fg-muted">Alamat Lengkap</dt>
          <dd class="mt-0.5 text-fg">{{ patient.address || '—' }}</dd>
        </div>
        <div>
          <dt class="text-xs text-fg-muted">Kelurahan / Desa</dt>
          <dd class="mt-0.5 text-fg">{{ patient.region?.village?.name || '—' }}</dd>
        </div>
        <div>
          <dt class="text-xs text-fg-muted">Kecamatan</dt>
          <dd class="mt-0.5 text-fg">{{ patient.region?.district?.name || '—' }}</dd>
        </div>
        <div>
          <dt class="text-xs text-fg-muted">Kabupaten / Kota</dt>
          <dd class="mt-0.5 text-fg">{{ patient.region?.regency?.name || '—' }}</dd>
        </div>
        <div>
          <dt class="text-xs text-fg-muted">Provinsi</dt>
          <dd class="mt-0.5 text-fg">{{ patient.region?.province?.name || '—' }}</dd>
        </div>
        <div>
          <dt class="text-xs text-fg-muted">Kode Pos</dt>
          <dd class="mt-0.5 font-mono text-fg">{{ patient.postal_code || '—' }}</dd>
        </div>
        <div>
          <dt class="text-xs text-fg-muted">Nomor Telepon / WhatsApp</dt>
          <dd class="mt-0.5 font-mono text-fg">{{ formatPhone(patient.phone) }}</dd>
        </div>
        <div class="sm:col-span-2">
          <dt class="text-xs text-fg-muted">Kontak Darurat (Keluarga Terdekat)</dt>
          <dd class="mt-0.5 text-fg">
            <template v-if="patient.emergency_contact?.name">
              <span class="font-semibold">{{ patient.emergency_contact.name }}</span>
              <span v-if="patient.emergency_contact.relationship" class="text-fg-muted">
                ({{ patient.emergency_contact.relationship }})
              </span>
              <span v-if="patient.emergency_contact.phone" class="font-mono text-fg-muted">
                &bull; Telp: {{ formatPhone(patient.emergency_contact.phone) }}
              </span>
            </template>
            <span v-else class="text-fg-muted">—</span>
          </dd>
        </div>
      </dl>
    </section>

    <section class="rounded-xl border border-line bg-canvas p-4">
      <h4 class="mb-3 flex items-center gap-2 text-sm font-semibold text-fg">
        <GraduationCap class="size-4 text-primary-strong" aria-hidden="true" />
        <span>Pendidikan &amp; Pekerjaan</span>
      </h4>
      <dl class="grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
        <div>
          <dt class="text-xs text-fg-muted">Jenjang Pendidikan Terakhir</dt>
          <dd class="mt-0.5 text-fg">{{ patient.education?.name || patient.education || '—' }}</dd>
        </div>
        <div>
          <dt class="text-xs text-fg-muted">Pekerjaan</dt>
          <dd class="mt-0.5 text-fg">{{ patient.occupation?.name || patient.occupation || '—' }}</dd>
        </div>
      </dl>
    </section>

    <section class="rounded-xl border border-line bg-canvas p-4">
      <h4 class="mb-3 flex items-center gap-2 text-sm font-semibold text-fg">
        <CreditCard class="size-4 text-primary-strong" aria-hidden="true" />
        <span>Jaminan &amp; Asuransi Kesehatan</span>
      </h4>
      <dl class="grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
        <div>
          <dt class="text-xs text-fg-muted">Jenis Penjamin Utama</dt>
          <dd class="mt-1">
            <BaseBadge tone="primary">
              {{ patient.guarantor?.name || (typeof patient.guarantor === 'string' ? patient.guarantor : 'UMUM / Mandiri') }}
            </BaseBadge>
          </dd>
        </div>
        <div>
          <dt class="text-xs text-fg-muted">Nomor Kartu BPJS / Polis Asuransi</dt>
          <dd class="mt-0.5 font-mono text-fg">{{ patient.insurance_number || '—' }}</dd>
        </div>
        <div>
          <dt class="text-xs text-fg-muted">Prioritas Pelayanan Fast Track</dt>
          <dd class="mt-0.5">
            <span v-if="patient.fast_track" class="font-semibold text-success-strong">
              Ya (Prioritas Pelayanan)
            </span>
            <span v-else class="text-fg-muted">Tidak</span>
          </dd>
        </div>
      </dl>
    </section>
  </div>
</template>
