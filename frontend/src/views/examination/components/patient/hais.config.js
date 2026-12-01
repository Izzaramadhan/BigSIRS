export const CLINICAL_STATUS_OPTIONS = ['Ya', 'Tidak']

export const INFECTION_SIGN_OPTIONS = [
  'Kemerahan / Eritema',
  'Bengkak / Edema',
  'Nyeri Lokal / Rasa Terbakar',
  'Pus / Cairan Purulen',
  'Suhu Tubuh > 38°C',
]

export const HAIS_MODULES_CONFIG = [
  {
    id: 'infus',
    title: '1. TERPASANG INFUS / INTRA VENA',
    signColumnTitle: 'Tanda Klinis Plebitis',
    signs: ['Suhu > 38°C', 'Kemerahan', 'Bercak', 'Sakit / Ulkus Sampai Eksudet Purulen'],
  },
  {
    id: 'kateter',
    title: '2. TERPASANG KATETER URINE (DOWER CATETER)',
    signColumnTitle: 'Tanda Klinis ISK',
    signs: [
      { key: 'heading-dewasa', no: '', label: 'Dewasa', isHeading: true, selectable: false },
      { key: 'group-gejala', no: '1.', label: 'Terdapat Suatu Gejala Dari', isGroupHeader: true, selectable: false },
      { key: 'demam', no: '', label: 'a. Demam Suhu > 38°C', selectable: true },
      { key: 'nokturia', no: '', label: 'b. Nokturia', selectable: true },
      { key: 'disuria', no: '', label: 'c. Disuria', selectable: true },
      { key: 'nyeri-suprapubik', no: '', label: 'd. Nyeri Supra Publik', selectable: true },
      { key: 'piuri', no: '2.', label: 'Piuri (Leukosit Urine > 10/ml)', selectable: true },
      {
        key: 'kultur-urin',
        no: '3.',
        label: 'Kultur Urin Positif > 10⁵ CFU/ml',
        subtitle: 'Dengan 1 Atau 2 Jenis Kuman',
        variabelLabel: 'Kultur Urin Positif > 10⁵ CFU/ml Dengan 1 Atau 2 Jenis Kuman',
        selectable: true,
      },
    ],
  },
  {
    id: 'tirah_baring',
    title: '3. TIRAH BARING',
    signColumnTitle: 'Tanda Klinis Decubitus',
    signs: ['Kemerahan', 'Melepuh', 'Lecet / Luka'],
  },
  {
    id: 'cvp',
    title: '4. TERPASANG VENA CENTRAL / PRIMER (CVP)',
    signColumnTitle: 'Tanda Klinis IADP',
    signs: [
      { key: 'heading-umur', no: '', label: 'Umur > 1 th', isHeading: true, selectable: false },
      {
        key: 'patogen-biakan',
        no: '1.',
        label:
          'Ditemukan patogen dari biakan spesimen darah dari kateter intravaskuler. Dan darah perifer tidak berkaitan dengan infeksi lain.',
        selectable: true,
      },
      {
        key: 'group-gejala-cvp',
        no: '2.',
        label: 'Ditemukan minimal satu gejala:',
        subtitle: '(Tanpa penyebab infeksi lain)',
        isGroupHeader: true,
        selectable: false,
      },
      { key: 'cvp-demam', no: '', label: 'a. Demam (suhu > 38°C)', selectable: true },
      { key: 'cvp-menggigil', no: '', label: 'b. Menggigil', selectable: true },
      { key: 'cvp-hipotensi', no: '', label: 'c. Hipotensi', selectable: true },
    ],
  },
  {
    id: 'ett',
    title: '5. TERPASANG ETT / VENTILATOR',
    signColumnTitle: 'Tanda Klinis VAP',
    signs: [
      {
        key: 'group-gejala-ett',
        no: '1.',
        label: 'Ditemukan minimal satu dari gejala:',
        subtitle: '(Tanpa penyebab infeksi lain)',
        isGroupHeader: true,
        selectable: false,
      },
      { key: 'ett-demam', no: '', label: 'a. Demam (Suhu > 38°C)', selectable: true },
      { key: 'ett-leukopenia', no: '', label: 'b. Leukopenia (< 4000 WBC/mm³)', selectable: true },
      { key: 'ett-leukositosis', no: '', label: 'c. Leukositosis (> 12.000 SDP/mm³)', selectable: true },
      { key: 'ett-batuk', no: '', label: 'd. Batuk/dyspnoe/tachipnoe', selectable: true },
      {
        key: 'group-disertai-ett',
        no: '2.',
        label: 'Dan disertai 2 dari tanda berikut:',
        isGroupHeader: true,
        selectable: false,
      },
      { key: 'ett-sputum', no: '', label: 'a. Timbul onset baru sputum purulent/perubahan sputum', selectable: true },
      { key: 'ett-fio2', no: '', label: 'b. Peningkatan FIO2 (> 0,2 dari sebelumnya)', selectable: true },
      {
        key: 'ett-peep',
        no: '',
        label: 'c. Peningkatan PEEP setiap hari',
        subtitle: '(> 3 cm H2O dari PEEP sebelumnya) selama 2 hari berturut-turut',
        variabelLabel: 'c. Peningkatan PEEP setiap hari (> 3 cm H2O dari PEEP sebelumnya) selama 2 hari berturut-turut',
        selectable: true,
      },
      { key: 'ett-kultur', no: '3.', label: 'Kultur Aspirasi Trakheal > 10 mm', selectable: true },
    ],
  },
  {
    id: 'operasi',
    title: '6. TINDAKAN OPERASI',
    signColumnTitle: 'Tanda Klinis IDO',
    hideSignTableHeader: true,
    signs: [
      {
        key: 'heading-ido-superficial',
        no: '',
        label: 'A. IDO SUPERFICIAL',
        subtitle: 'Tanda-tanda klinis:',
        rightDescription:
          'Infeksi daerah operasi yang terjadi setelah 30 hari setelah operasi dan mengenai kulit dan jaringan sub kutan; Dengan gejala sbb:',
        isHeading: true,
        selectable: false,
      },
      { key: 'ido-sup-nanah', no: '1.', label: 'Nanah purulent dari tempat insisi', variabelLabel: 'IDO Superficial - Nanah purulent dari tempat insisi', selectable: true },
      { key: 'ido-sup-group2', no: '2.', label: 'Atau terdapat paling sedikit satu keadaan berikut', isGroupHeader: true, selectable: false },
      { key: 'ido-sup-bengkak', no: '', label: 'a. Bengkak', variabelLabel: 'IDO Superficial - Bengkak', selectable: true },
      { key: 'ido-sup-kemerahan', no: '', label: 'b. Kemerahan', variabelLabel: 'IDO Superficial - Kemerahan', selectable: true },
      { key: 'ido-sup-nyeri', no: '', label: 'c. Nyeri', variabelLabel: 'IDO Superficial - Nyeri', selectable: true },
      { key: 'ido-sup-panas', no: '', label: 'd. Panas', variabelLabel: 'IDO Superficial - Panas', selectable: true },
      { key: 'ido-sup-kultur', no: '3.', label: 'Kultur/biakan positif dari cairan luka/jaringan yang diambil', variabelLabel: 'IDO Superficial - Kultur/biakan positif dari cairan luka/jaringan', selectable: true },
      { key: 'ido-sup-dr', no: '4.', label: 'Dr menyatakan IDO', variabelLabel: 'IDO Superficial - Dr menyatakan IDO', selectable: true },
      {
        key: 'heading-ido-profunda',
        no: '',
        label: 'B. IDO DALAM (PROFUNDA)',
        subtitle: 'Tanda-tanda klinis:',
        rightDescription:
          'Infeksi daerah operasi yang terjadi 30 hari pasca bedah (tanpa implan) atau sampai satu tahun dengan implan dan meliputi jaringan lunak yang dalam (fascia dan otot) dengan kriteria sbb:',
        isHeading: true,
        selectable: false,
      },
      { key: 'ido-prof-group1', no: '1.', label: 'Terdapat paling sedikit satu dari:', isGroupHeader: true, selectable: false },
      { key: 'ido-prof-pus', no: '', label: 'a. Pus keluar dari luka insisi dalam (tapi bukan dari organ/rongga)', variabelLabel: 'IDO Profunda - Pus keluar dari luka insisi dalam', selectable: true },
      {
        key: 'ido-prof-dehiscens',
        no: '',
        label: 'b. Insisi dalam spontan mengalami dehiscens/dengan sengaja dibuka, terdapat gejala berikut Demam (> 38 C), nyeri lokal, bila biakan negatif',
        variabelLabel: 'IDO Profunda - Insisi dalam spontan mengalami dehiscens',
        selectable: true,
      },
      {
        key: 'ido-prof-abses',
        no: '',
        label: 'c. Ditemukan abses/bukti lain adanya infeksi pada pemeriksaan langsung, pembedahan ulang/pemeriksaan histopatologi/radiologis',
        variabelLabel: 'IDO Profunda - Ditemukan abses/bukti lain adanya infeksi',
        selectable: true,
      },
      { key: 'ido-prof-dr', no: '2.', label: 'Dr menyatakan IDO', variabelLabel: 'IDO Profunda - Dr menyatakan IDO', selectable: true },
      {
        key: 'heading-ido-organ',
        no: '',
        label: 'C. IDO ORGAN/RONGGA',
        subtitle: 'Tanda-tanda klinis:',
        rightDescription:
          'Infeksi yang terjadi 30 hari post operasi tanpa implan atau satu tahun dengan implant, menyangkut bagian tubuh (kecuali insisi kulit, fasia, lapisan otot yang dibuka/manipulasi selama tindakan operasi), terdapat paling sedikit satu tanda sbb:',
        isHeading: true,
        selectable: false,
      },
      { key: 'ido-org-group1', no: '1.', label: 'Paling sedikit ada satu gejala:', isGroupHeader: true, selectable: false },
      { key: 'ido-org-drainase', no: '', label: 'a. Terdapat Drainase purulent yang berasal dari drain yang ditempatkan pada rongga/organ', variabelLabel: 'IDO Organ/Rongga - Terdapat Drainase purulent', selectable: true },
      { key: 'ido-org-biakan', no: '', label: 'b. Biakan/kultur positif dari specimen (cairan dari luka/jaringan organ/rongga terkait)', variabelLabel: 'IDO Organ/Rongga - Biakan/kultur positif dari specimen', selectable: true },
      { key: 'ido-org-tanda', no: '', label: 'c. Adanya tanda infeksi yang dibuktikan dengan langsung/inflasi/histopatologi atau rongten', variabelLabel: 'IDO Organ/Rongga - Adanya tanda infeksi', selectable: true },
      { key: 'ido-org-dr', no: '', label: 'd. Dr menyatakan IDO', variabelLabel: 'IDO Organ/Rongga - Dr menyatakan IDO', selectable: true },
    ],
  },
]

export function getNormalizedHaisSigns(mod) {
  return (mod.signs || []).map((item, idx) => {
    if (typeof item === 'string') {
      return {
        key: item,
        no: `${idx + 1}.`,
        label: item,
        subtitle: '',
        variabelLabel: item,
        rightDescription: '',
        isHeading: false,
        isGroupHeader: false,
        selectable: true,
      }
    }
    return {
      key: item.key || item.label,
      no: item.no ?? '',
      label: item.label,
      subtitle: item.subtitle || '',
      variabelLabel: item.variabelLabel || item.label,
      rightDescription: item.rightDescription || '',
      isHeading: Boolean(item.isHeading),
      isGroupHeader: Boolean(item.isGroupHeader),
      selectable: item.selectable !== false,
    }
  })
}

export function formatNowDMY() {
  const now = new Date()
  const pad2 = (n) => String(n).padStart(2, '0')
  return `${pad2(now.getDate())}-${pad2(now.getMonth() + 1)}-${now.getFullYear()} ${pad2(now.getHours())}:${pad2(now.getMinutes())}`
}
