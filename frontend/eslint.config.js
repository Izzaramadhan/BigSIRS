import { defineConfig, globalIgnores } from 'eslint/config'
import globals from 'globals'
import js from '@eslint/js'
import pluginVue from 'eslint-plugin-vue'
import pluginVitest from '@vitest/eslint-plugin'
import pluginOxlint from 'eslint-plugin-oxlint'
import skipFormatting from 'eslint-config-prettier/flat'

// Tambahkan path modul yang dimigrasi juga ke src/assets/styles/index.css (@source).
export const designSystemFiles = [
  'src/components/ui/**/*.vue',
  'src/components/common/SearchableSelect.vue',
  'src/components/master-data/buildings/**/*.vue',
  'src/views/master-data/bed/BuildingView.vue',
  'src/components/master-data/beds/**/*.vue',
  'src/views/master-data/bed/BedView.vue',
  'src/components/master-data/floors/**/*.vue',
  'src/views/master-data/bed/FloorView.vue',
  'src/components/master-data/wards/**/*.vue',
  'src/views/master-data/bed/WardView.vue',
  'src/components/master-data/rooms/**/*.vue',
  'src/views/master-data/bed/RoomView.vue',
  'src/components/master-data/room-classes/**/*.vue',
  'src/views/master-data/bed/RoomClassView.vue',
  'src/components/master-data/sirs-bed-availability/**/*.vue',
  'src/views/master-data/bed/SirsBedAvailabilityView.vue',
  'src/components/master-data/educations/**/*.vue',
  'src/views/master-data/basic-data/EducationView.vue',
  'src/components/master-data/occupations/**/*.vue',
  'src/views/master-data/basic-data/OccupationView.vue',
  'src/components/master-data/positions/**/*.vue',
  'src/views/master-data/employee/PositionView.vue',
  'src/components/master-data/employees/**/*.vue',
  'src/components/master-data/EmployeeFormModal.vue',
  'src/views/master-data/employee/EmployeeView.vue',
  'src/components/master-data/doctors/**/*.vue',
  'src/views/master-data/doctor/DoctorView.vue',
  'src/components/master-data/doctor-schedules/**/*.vue',
  'src/views/master-data/doctor/DoctorScheduleView.vue',
  'src/components/master-data/polyclinics/**/*.vue',
  'src/views/master-data/PolyclinicView.vue',
  'src/components/master-data/service-types/**/*.vue',
  'src/views/master-data/basic-data/ServiceTypeView.vue',
  'src/components/master-data/insurance-types/**/*.vue',
  'src/views/master-data/basic-data/InsuranceTypeView.vue',
  'src/components/master-data/nutrition-care/**/*.vue',
  'src/views/master-data/basic-data/DietTypeView.vue',
  'src/components/master-data/activity-type/**/*.vue',
  'src/views/master-data/basic-data/ActivityTypeView.vue',
  'src/components/master-data/letter-types/**/*.vue',
  'src/components/master-data/LetterTypeFormModal.vue',
  'src/views/master-data/basic-data/LetterTypeView.vue',
  'src/views/master-data/laboratory/*.vue',
  'src/views/master-data/radiology/*.vue',
  'src/views/master-data/logistics/*.vue',
  'src/components/master-data/logistics/LogisticsSearchFilter.vue',
  'src/components/master-data/logistics/MedicineCategoryFilters.vue',
  'src/components/master-data/logistics/MedicineCategoryTable.vue',
  'src/components/master-data/logistics/MedicineCategoryFormModal.vue',
  'src/components/master-data/logistics/MedicineUnitFilters.vue',
  'src/components/master-data/logistics/MedicineUnitTable.vue',
  'src/components/master-data/logistics/MedicineUnitFormModal.vue',
  'src/components/master-data/logistics/MedicationRouteFilters.vue',
  'src/components/master-data/logistics/MedicationRouteTable.vue',
  'src/components/master-data/logistics/MedicationRouteFormModal.vue',
  'src/components/master-data/logistics/MedicationSignaFilters.vue',
  'src/components/master-data/logistics/MedicationSignaTable.vue',
  'src/components/master-data/logistics/MedicationSignaFormModal.vue',
  'src/components/master-data/logistics/MedicinePackageFilters.vue',
  'src/components/master-data/logistics/MedicinePackageTable.vue',
  'src/components/master-data/logistics/MedicinePackageFormModal.vue',
  'src/components/master-data/logistics/MedicineFilters.vue',
  'src/components/master-data/logistics/MedicineTable.vue',
  'src/components/master-data/logistics/MedicineFormModal.vue',
  'src/components/master-data/logistics/AddGenericDialog.vue',
  'src/views/master-data/diagnosis/*.vue',
  'src/views/master-data/FollowUpHandlingsView.vue',
  'src/components/master-data/follow-up-handlings/**/*.vue',
  'src/views/master-data/ReportGroupView.vue',
  'src/views/master-data/basic-data/RegencyView.vue',
  'src/views/master-data/basic-data/DistrictView.vue',
  'src/views/master-data/basic-data/VillageView.vue',
  'src/views/logistics/StockOpnameView.vue',
  'src/views/logistics/components/StockOpnameFilters.vue',
  'src/views/logistics/components/StockOpnameTable.vue',
  'src/views/logistics/components/StockOpnameEditModal.vue',
  'src/views/logistics/MutationView.vue',
  'src/views/logistics/components/MutationSummaryCards.vue',
  'src/views/logistics/components/MutationFilters.vue',
  'src/views/logistics/components/MutationAuditBanner.vue',
  'src/views/logistics/components/MutationTable.vue',
  'src/views/logistics/components/MutationFormModal.vue',
  'src/views/logistics/components/MutationDetailModal.vue',
  'src/views/logistics/GoodsIssueView.vue',
  'src/views/logistics/GoodsIssueDetailView.vue',
  'src/views/logistics/components/GoodsIssueTable.vue',
  'src/views/logistics/components/GoodsIssueFormModal.vue',
  'src/views/logistics/components/GoodsIssueStockSelect.vue',
  'src/views/logistics/components/GoodsIssueStatusBadge.vue',
  'src/views/logistics/components/GoodsIssueDeleteDialog.vue',
  'src/views/logistics/components/GoodsIssueCancelDialog.vue',
]

export default defineConfig([
  {
    name: 'app/files-to-lint',
    files: ['**/*.{vue,js,mjs,jsx}'],
  },

  globalIgnores(['**/dist/**', '**/dist-ssr/**', '**/coverage/**', '**/*.cjs']),

  {
    languageOptions: {
      globals: {
        ...globals.browser,
      },
    },
  },

  js.configs.recommended,
  ...pluginVue.configs['flat/essential'],

  {
    ...pluginVitest.configs.recommended,
    files: ['src/**/__tests__/**/*'],
  },

  ...pluginOxlint.buildFromOxlintConfigFile('.oxlintrc.json'),

  {
    name: 'app/design-system',
    files: designSystemFiles,
    rules: {
      'vue/no-restricted-block': [
        'error',
        {
          element: 'style',
          message:
            'Pakai utility Tailwind + token. Lihat docs/frontend/standar-ui.md. Butuh gaya baru? Tambah variant di components/ui.',
        },
      ],
      'vue/no-static-inline-styles': 'error',
      // Larang warna arbitrer seperti bg-[#fff] / text-[rgb(...)] — pakai token.
      'vue/no-restricted-class': ['error', '/\\[(#|rgb|hsl)/'],
      'vue/require-default-prop': 'error',
      'vue/require-explicit-emits': 'error',
      'vue/no-unused-properties': 'error',
    },
  },

  skipFormatting,
])
