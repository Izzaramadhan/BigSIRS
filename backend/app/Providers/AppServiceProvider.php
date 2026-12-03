<?php

namespace App\Providers;

use App\Models\ActivityType;
use App\Models\Bed;
use App\Models\Building;
use App\Models\DietType;
use App\Models\District;
use App\Models\Education;
use App\Models\Employee;
use App\Models\Floor;
use App\Models\Guarantor;
use App\Models\Legacy\LegacyActivityType;
use App\Models\Legacy\LegacyBed;
use App\Models\Legacy\LegacyBuilding;
use App\Models\Legacy\LegacyDietType;
use App\Models\Legacy\LegacyDistrict;
use App\Models\Legacy\LegacyDoctor;
use App\Models\Legacy\LegacyDoctorSchedule;
use App\Models\Legacy\LegacyEducation;
use App\Models\Legacy\LegacyEmployee;
use App\Models\Legacy\LegacyFloor;
use App\Models\Legacy\LegacyFollowUpHandling;
use App\Models\Legacy\LegacyGenericMedicine;
use App\Models\Legacy\LegacyGoodsIssue;
use App\Models\Legacy\LegacyGuarantor;
use App\Models\Legacy\LegacyIcd10;
use App\Models\Legacy\LegacyIcd9;
use App\Models\Legacy\LegacyLaboratoryCategory;
use App\Models\Legacy\LegacyLaboratoryGroup;
use App\Models\Legacy\LegacyLaboratoryItem;
use App\Models\Legacy\LegacyLetterType;
use App\Models\Legacy\LegacyMedicalProcedure;
use App\Models\Legacy\LegacyMedicationSigna;
use App\Models\Legacy\LegacyMedicine;
use App\Models\Legacy\LegacyMedicineCategory;
use App\Models\Legacy\LegacyMedicinePackage;
use App\Models\Legacy\LegacyMedicineRoute;
use App\Models\Legacy\LegacyMedicineUnit;
use App\Models\Legacy\LegacyOccupation;
use App\Models\Legacy\LegacyPolyclinic;
use App\Models\Legacy\LegacyPosition;
use App\Models\Legacy\LegacyProcedureCategory;
use App\Models\Legacy\LegacyProcedurePackage;
use App\Models\Legacy\LegacyProcedureUserMapping;
use App\Models\Legacy\LegacyProvince;
use App\Models\Legacy\LegacyRadiologyCategory;
use App\Models\Legacy\LegacyRadiologyGroup;
use App\Models\Legacy\LegacyRadiologyItem;
use App\Models\Legacy\LegacyRadiologyItemGroup;
use App\Models\Legacy\LegacyRadiologyType;
use App\Models\Legacy\LegacyRegency;
use App\Models\Legacy\LegacyReportGroup;
use App\Models\Legacy\LegacyRoom;
use App\Models\Legacy\LegacyRoomClass;
use App\Models\Legacy\LegacyServiceType;
use App\Models\Legacy\LegacySupplier;
use App\Models\Legacy\LegacyTariffComponent;
use App\Models\Legacy\LegacyTariffType;
use App\Models\Legacy\LegacyVillage;
use App\Models\Legacy\LegacyWard;
use App\Models\Legacy\LegacyWarehouse;
use App\Models\LetterType;
use App\Models\Logistics\GoodsIssue;
use App\Models\Logistics\StockMutation;
use App\Models\Logistics\StockOpname;
use App\Models\MasterData\Bed as MasterDataBed;
use App\Models\MasterData\Building as MasterDataBuilding;
use App\Models\MasterData\Doctor;
use App\Models\MasterData\DoctorSchedule;
use App\Models\MasterData\Floor as MasterDataFloor;
use App\Models\MasterData\FollowUpHandling;
use App\Models\MasterData\Icd10Code;
use App\Models\MasterData\Icd9Cm;
use App\Models\MasterData\LaboratoryCategory;
use App\Models\MasterData\LaboratoryGroup;
use App\Models\MasterData\LaboratoryItem;
use App\Models\MasterData\MedicalProcedure;
use App\Models\MasterData\Medicine;
use App\Models\MasterData\MedicineUnit;
use App\Models\MasterData\Position;
use App\Models\MasterData\ProcedurePackage;
use App\Models\MasterData\RadiologyCategory;
use App\Models\MasterData\RadiologyGroup;
use App\Models\MasterData\RadiologyItem;
use App\Models\MasterData\RadiologyItemGroup;
use App\Models\MasterData\RadiologyType;
use App\Models\MasterData\ReportGroup;
use App\Models\MasterData\Room as MasterDataRoom;
use App\Models\MasterData\RoomClass as MasterDataRoomClass;
use App\Models\MasterData\Supplier as MasterDataSupplier;
use App\Models\MasterData\Ward as MasterDataWard;
use App\Models\MasterData\Warehouse as MasterDataWarehouse;
use App\Models\Occupation;
use App\Models\Polyclinic;
use App\Models\ProcedureCategory;
use App\Models\Province;
use App\Models\Regency;
use App\Models\Room;
use App\Models\RoomClass;
use App\Models\ServiceType;
use App\Models\TariffComponent;
use App\Models\TariffType;
use App\Models\User;
use App\Models\Village;
use App\Models\Ward;
use App\Policies\ActivityTypePolicy;
use App\Policies\DietTypePolicy;
use App\Policies\EmployeePolicy;
use App\Policies\LaboratoryGroupPolicy;
use App\Policies\LaboratoryItemPolicy;
use App\Policies\LetterTypePolicy;
use App\Policies\Logistics\GoodsIssuePolicy;
use App\Policies\Logistics\StockMutationPolicy;
use App\Policies\Logistics\StockOpnamePolicy;
use App\Policies\MasterData\DoctorPolicy;
use App\Policies\MasterData\FollowUpHandlingPolicy;
use App\Policies\MasterData\GenericMedicinePolicy;
use App\Policies\MasterData\MasterDataPolicy;
use App\Policies\MasterData\MedicationSignaPolicy;
use App\Policies\MasterData\MedicineCategoryPolicy;
use App\Policies\MasterData\MedicinePackagePolicy;
use App\Policies\MasterData\MedicinePolicy;
use App\Policies\MasterData\MedicineRoutePolicy;
use App\Policies\MasterData\MedicineUnitPolicy;
use App\Policies\MasterData\PolyclinicPolicy;
use App\Policies\MasterData\RadiologyItemGroupPolicy;
use App\Policies\MasterData\RadiologyTypePolicy;
use App\Policies\MasterData\SupplierPolicy;
use App\Policies\MasterData\WarehousePolicy;
use App\Policies\RadiologyCategoryPolicy;
use App\Support\LegacyAccess;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        foreach (User::MASTER_DATA_PERMISSIONS as $permission) {
            Gate::define($permission, fn (User $user): bool => $user->hasPermission($permission));
        }

        /**
         * @param  array<int, string>|string  $menus
         */
        Gate::define('master-data.menu', function (User $user, array|string $menus): bool {
            $menuList = is_array($menus) ? array_values($menus) : [$menus];

            return $user->hasAnyMenuPermission($menuList);
        });

        Gate::policy(StockMutation::class, StockMutationPolicy::class);
        Gate::policy(StockOpname::class, StockOpnamePolicy::class);
        Gate::policy(GoodsIssue::class, GoodsIssuePolicy::class);

        $masterDataPolicies = [
            Polyclinic::class => PolyclinicPolicy::class,
            LegacyPolyclinic::class => PolyclinicPolicy::class,
            MasterDataWarehouse::class => WarehousePolicy::class,
            LegacyWarehouse::class => WarehousePolicy::class,
            MasterDataSupplier::class => SupplierPolicy::class,
            LegacySupplier::class => SupplierPolicy::class,
            LegacyMedicineCategory::class => MedicineCategoryPolicy::class,
            MedicineUnit::class => MedicineUnitPolicy::class,
            LegacyMedicineUnit::class => MedicineUnitPolicy::class,
            Medicine::class => MedicinePolicy::class,
            LegacyMedicine::class => MedicinePolicy::class,
            LegacyMedicineRoute::class => MedicineRoutePolicy::class,
            LegacyMedicationSigna::class => MedicationSignaPolicy::class,
            LegacyGenericMedicine::class => GenericMedicinePolicy::class,
            LegacyMedicinePackage::class => MedicinePackagePolicy::class,
            Doctor::class => DoctorPolicy::class,
            LegacyDoctor::class => DoctorPolicy::class,
            Employee::class => EmployeePolicy::class,
            LegacyEmployee::class => EmployeePolicy::class,
            LaboratoryGroup::class => LaboratoryGroupPolicy::class,
            LegacyLaboratoryGroup::class => LaboratoryGroupPolicy::class,
            LaboratoryItem::class => LaboratoryItemPolicy::class,
            LegacyLaboratoryItem::class => LaboratoryItemPolicy::class,
            RadiologyCategory::class => RadiologyCategoryPolicy::class,
            LegacyRadiologyCategory::class => RadiologyCategoryPolicy::class,
            RadiologyType::class => RadiologyTypePolicy::class,
            LegacyRadiologyType::class => RadiologyTypePolicy::class,
            RadiologyItemGroup::class => RadiologyItemGroupPolicy::class,
            LegacyRadiologyItemGroup::class => RadiologyItemGroupPolicy::class,
            FollowUpHandling::class => FollowUpHandlingPolicy::class,
            LegacyFollowUpHandling::class => FollowUpHandlingPolicy::class,
            DietType::class => DietTypePolicy::class,
            LegacyDietType::class => DietTypePolicy::class,
            LetterType::class => LetterTypePolicy::class,
            LegacyLetterType::class => LetterTypePolicy::class,
            ActivityType::class => ActivityTypePolicy::class,
            LegacyActivityType::class => ActivityTypePolicy::class,
            MasterDataBed::class => MasterDataPolicy::class,
            Bed::class => MasterDataPolicy::class,
            LegacyBed::class => MasterDataPolicy::class,
            MasterDataBuilding::class => MasterDataPolicy::class,
            Building::class => MasterDataPolicy::class,
            LegacyBuilding::class => MasterDataPolicy::class,
            MasterDataFloor::class => MasterDataPolicy::class,
            Floor::class => MasterDataPolicy::class,
            LegacyFloor::class => MasterDataPolicy::class,
            MasterDataWard::class => MasterDataPolicy::class,
            Ward::class => MasterDataPolicy::class,
            LegacyWard::class => MasterDataPolicy::class,
            MasterDataRoom::class => MasterDataPolicy::class,
            Room::class => MasterDataPolicy::class,
            LegacyRoom::class => MasterDataPolicy::class,
            MasterDataRoomClass::class => MasterDataPolicy::class,
            RoomClass::class => MasterDataPolicy::class,
            LegacyRoomClass::class => MasterDataPolicy::class,
            District::class => MasterDataPolicy::class,
            LegacyDistrict::class => MasterDataPolicy::class,
            Province::class => MasterDataPolicy::class,
            LegacyProvince::class => MasterDataPolicy::class,
            Regency::class => MasterDataPolicy::class,
            LegacyRegency::class => MasterDataPolicy::class,
            Village::class => MasterDataPolicy::class,
            LegacyVillage::class => MasterDataPolicy::class,
            Education::class => MasterDataPolicy::class,
            LegacyEducation::class => MasterDataPolicy::class,
            Occupation::class => MasterDataPolicy::class,
            LegacyOccupation::class => MasterDataPolicy::class,
            Position::class => MasterDataPolicy::class,
            LegacyPosition::class => MasterDataPolicy::class,
            Guarantor::class => MasterDataPolicy::class,
            LegacyGuarantor::class => MasterDataPolicy::class,
            ServiceType::class => MasterDataPolicy::class,
            LegacyServiceType::class => MasterDataPolicy::class,
            DoctorSchedule::class => MasterDataPolicy::class,
            LegacyDoctorSchedule::class => MasterDataPolicy::class,
            Icd10Code::class => MasterDataPolicy::class,
            LegacyIcd10::class => MasterDataPolicy::class,
            Icd9Cm::class => MasterDataPolicy::class,
            LegacyIcd9::class => MasterDataPolicy::class,
            LaboratoryCategory::class => MasterDataPolicy::class,
            LegacyLaboratoryCategory::class => MasterDataPolicy::class,
            MedicalProcedure::class => MasterDataPolicy::class,
            LegacyMedicalProcedure::class => MasterDataPolicy::class,
            ProcedureCategory::class => MasterDataPolicy::class,
            LegacyProcedureCategory::class => MasterDataPolicy::class,
            ProcedurePackage::class => MasterDataPolicy::class,
            LegacyProcedurePackage::class => MasterDataPolicy::class,
            LegacyProcedureUserMapping::class => MasterDataPolicy::class,
            RadiologyGroup::class => MasterDataPolicy::class,
            LegacyRadiologyGroup::class => MasterDataPolicy::class,
            RadiologyItem::class => MasterDataPolicy::class,
            LegacyRadiologyItem::class => MasterDataPolicy::class,
            ReportGroup::class => MasterDataPolicy::class,
            LegacyReportGroup::class => MasterDataPolicy::class,
            TariffComponent::class => MasterDataPolicy::class,
            LegacyTariffComponent::class => MasterDataPolicy::class,
            TariffType::class => MasterDataPolicy::class,
            LegacyTariffType::class => MasterDataPolicy::class,
        ];

        foreach ($masterDataPolicies as $model => $policy) {
            Gate::policy($model, $policy);
        }

        Route::model('stock_opname', StockOpname::class);
        Route::bind('goods_issue', function ($value) {
            if (LegacyAccess::isAvailable('lgs_pengeluaran')) {
                return LegacyGoodsIssue::pengeluaran()->find($value) ?? abort(404);
            }

            return GoodsIssue::find($value) ?? abort(404);
        });
    }
}
