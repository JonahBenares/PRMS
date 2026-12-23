<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

use App\Http\Controllers\AuthController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\EnduseController;
use App\Http\Controllers\PurposeController;
use App\Http\Controllers\QualifierController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\PRLocationController;
use App\Http\Controllers\ItemController;
use App\Http\Controllers\SignatoryController;
use App\Http\Controllers\UomController;
use App\Http\Controllers\PRController;

/*
|--------------------------------------------------------------------------
| PUBLIC ROUTES
|--------------------------------------------------------------------------
*/

// Login
Route::get('/login_form', [AuthController::class, 'login_form']);
Route::post('/login_process', [AuthController::class, 'login_process']);


/*
|--------------------------------------------------------------------------
| PROTECTED ROUTES
|--------------------------------------------------------------------------
| All routes below require:
| 1. Valid Sanctum token
| 2. No more than 30 minutes of inactivity
|
| can:<module>.add      = admin, plus power user if allowed for that module
| can:masterfile.manage = admin only (edit, delete, approve, decline)
*/

Route::middleware(['auth:sanctum', \App\Http\Middleware\CheckTokenInactivity::class])->group(function () {

    $admin = 'can:masterfile.manage';

    // AUTHENTICATION
    Route::get('/user', function (Request $request) {
        return $request->user();
    });

    Route::post('/check_current_password', [AuthController::class, 'check_current_password'])
        ->middleware('throttle:20,1'); // real-time check, rate limited
    Route::post('/update_password', [AuthController::class, 'update_password']);
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/dashboard', [AuthController::class, 'dashboard']);


    // CATEGORIES
    Route::get('/categories', [CategoryController::class, 'index']);
    Route::post('/new_category', [CategoryController::class, 'store_category'])->middleware('can:category.add');
    Route::put('/update_category/{id}', [CategoryController::class, 'update_category'])->middleware($admin);

    // SUBCATEGORIES
    Route::post('/new_subcategory', [CategoryController::class, 'store_subcategory'])->middleware('can:category.add');
    Route::put('/update_subcategory/{id}', [CategoryController::class, 'update_subcategory'])->middleware($admin);


    // COMPANIES
    Route::get('/companies', [CompanyController::class, 'index']);
    Route::post('/companies', [CompanyController::class, 'store_company'])->middleware('can:company.add');
    Route::put('/companies/{id}', [CompanyController::class, 'update_company'])->middleware($admin);
    Route::delete('/companies/{id}', [CompanyController::class, 'destroy'])->middleware($admin);

    // COMPANY LOCATIONS
    Route::post('/company_locations', [CompanyController::class, 'storeLocation'])->middleware('can:company.add');
    Route::put('/company_locations/{id}', [CompanyController::class, 'updateLocation'])->middleware($admin);
    Route::delete('/company_locations/{id}', [CompanyController::class, 'destroyLocation'])->middleware($admin);


    // DEPARTMENTS
    Route::get('/departments', [DepartmentController::class, 'index']);
    Route::post('/departments', [DepartmentController::class, 'store'])->middleware('can:department.add');
    Route::put('/departments/{id}', [DepartmentController::class, 'update'])->middleware($admin);
    Route::delete('/departments/{id}', [DepartmentController::class, 'destroy'])->middleware($admin);
    Route::get('/department_companies', [DepartmentController::class, 'companies']);


    // ENDUSES
    Route::get('/enduses', [EnduseController::class, 'index']);
    Route::post('/enduses', [EnduseController::class, 'store'])->middleware('can:enduse.add');
    Route::put('/enduses/{id}', [EnduseController::class, 'update'])->middleware($admin);
    Route::delete('/enduses/{id}', [EnduseController::class, 'destroy'])->middleware($admin);


    // EMPLOYEES
    Route::get('/employees', [EmployeeController::class, 'index']);
    Route::post('/employees', [EmployeeController::class, 'store'])->middleware('can:employee.add');
    Route::put('/employees/{id}', [EmployeeController::class, 'update'])->middleware($admin);
    Route::get('/department_list', [EmployeeController::class, 'all_department']);
    Route::patch('/employees/{employee}/reset-password', [EmployeeController::class, 'resetPassword'])->middleware($admin);


    // ITEMS
    Route::get('/subcategories', [ItemController::class, 'subcategories']);
    Route::get('/items/last_series', [ItemController::class, 'getNextItemAndVariantCodes']);
    Route::get('/items/check_description', [ItemController::class, 'checkDescription']);
    Route::get('/items-search', [PRController::class, 'searchItems']);

    Route::get('/items', [ItemController::class, 'index']);
    Route::get('/items/{id}', [ItemController::class, 'show']);
    Route::post('/items', [ItemController::class, 'store'])->middleware('can:items.add');
    Route::post('/items/{id}/variants', [ItemController::class, 'addVariants'])->middleware('can:items.add');

    Route::post('/items/{id}/update-item', [ItemController::class, 'updateItem'])->middleware($admin);
    Route::post('/items/{id}/update-variants', [ItemController::class, 'updateVariants'])->middleware($admin);
    Route::post('/items/{id}/approve', [ItemController::class, 'approve'])->middleware($admin);
    Route::post('/items/{id}/decline', [ItemController::class, 'decline'])->middleware($admin);
    Route::post('/items/{id}/variants/{variantId}/approve', [ItemController::class, 'approveVariant'])->middleware($admin);
    Route::post('/items/{id}/variants/{variantId}/decline', [ItemController::class, 'declineVariant'])->middleware($admin);


    // PURPOSES
    Route::get('/purposes', [PurposeController::class, 'index']);
    Route::post('/purposes', [PurposeController::class, 'store'])->middleware('can:purpose.add');
    Route::put('/purposes/{id}', [PurposeController::class, 'update'])->middleware($admin);
    Route::delete('/purposes/{id}', [PurposeController::class, 'destroy'])->middleware($admin);


    // QUALIFIERS
    Route::get('/qualifiers', [QualifierController::class, 'index']);
    Route::post('/qualifiers', [QualifierController::class, 'store'])->middleware('can:qualifier.add');
    Route::put('/qualifiers/{id}', [QualifierController::class, 'update'])->middleware($admin);
    Route::delete('/qualifiers/{id}', [QualifierController::class, 'destroy'])->middleware($admin);


    // UOM
    Route::get('/uoms', [UomController::class, 'index']);
    Route::post('/uoms', [UomController::class, 'store'])->middleware('can:uom.add');
    Route::put('/uoms/{id}', [UomController::class, 'update'])->middleware($admin);


    // USERS
    Route::get('/users', [UserController::class, 'index']);
    Route::post('/users', [UserController::class, 'store'])->middleware('can:users.add');
    Route::put('/users/{id}', [UserController::class, 'update'])->middleware($admin);
    Route::delete('/users/{id}', [UserController::class, 'destroy'])->middleware($admin);


    // PR LOCATIONS
    Route::get('/pr-locations', [PRLocationController::class, 'index']);
    Route::post('/pr-locations', [PRLocationController::class, 'store'])->middleware('can:location_pr.add');
    Route::put('/pr-locations/{id}', [PRLocationController::class, 'update'])->middleware($admin);
    Route::delete('/pr-locations/{id}', [PRLocationController::class, 'destroy'])->middleware($admin);


    // SIGNATORY
    Route::get('/signatories/all_company', [SignatoryController::class, 'all_company']);
    Route::get('/signatories/all_employee', [SignatoryController::class, 'all_employee']);
    Route::post('/signatories/reorder', [SignatoryController::class, 'reorder'])->middleware($admin);
    Route::apiResource('signatories', SignatoryController::class)->only(['index']);
    Route::post('/signatories', [SignatoryController::class, 'store'])->middleware('can:signatories.add');
    Route::put('/signatories/{signatory}', [SignatoryController::class, 'update'])->middleware($admin);
    Route::delete('/signatories/{signatory}', [SignatoryController::class, 'destroy'])->middleware($admin);


    // PURCHASE REQUESTS (open to all logged-in users)
    Route::get('/prs', [PRController::class, 'index']);

    // PR form dropdowns
    Route::get('/pr-companies',    [PRController::class, 'getCompaniesWithLocations']);
    Route::get('/pr-departments',  [PRController::class, 'getDepartments']);
    Route::get('/pr-employees',    [PRController::class, 'getEmployees']);
    Route::get('/pr-urgencies',    [PRController::class, 'getUrgencies']);
    Route::get('/pr-purposes',     [PRController::class, 'getPurposes']);
    Route::get('/pr-enduses',      [PRController::class, 'getEnduses']);
    Route::get('/pr-current-user', [PRController::class, 'getCurrentUser']);
    Route::get('/pr-uoms',         [PRController::class, 'getUoms']);

    // PR number, signatories, item search
    Route::get('/pr-next-series',  [PRController::class, 'getNextPRSeries']);
    Route::get('/pr-signatories',  [PRController::class, 'getSignatories']);
    Route::get('/pr-item-search',  [PRController::class, 'searchItemVariants']);

    Route::post('/pr/save', [PRController::class, 'savePR']);
    Route::post('/pr/{prId}/cancel', [PRController::class, 'cancelPR']);
    Route::get('/pr/{id}/export', [PRController::class, 'exportPR']);
    Route::get('/pr/{id}', [PRController::class, 'get_pr']);
});