<?php

use App\Http\Controllers\Admin\AdminAdvertisementController;
use App\Http\Controllers\Admin\AdminAdvertiserController;
use App\Http\Controllers\Admin\AdminAnalyticsController;
use App\Http\Controllers\Admin\AdminCategoryLandingTextController;
use App\Http\Controllers\Admin\AdminCmsPageController;
use App\Http\Controllers\Admin\AdminCompanyCategoryController;
use App\Http\Controllers\Admin\AdminCompanyController;
use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\AdminDomainCategoryController;
use App\Http\Controllers\Admin\AdminDomainController;
use App\Http\Controllers\Admin\AdminDomainNameController;
use App\Http\Controllers\Admin\AdminMenuController;
use App\Http\Controllers\Admin\AdminOrderController;
use App\Http\Controllers\Admin\AdminPaymentController;
use App\Http\Controllers\Admin\AdminPlanController;
use App\Http\Controllers\Admin\AdminProductBrandController;
use App\Http\Controllers\Admin\AdminProductCategoryController;
use App\Http\Controllers\Admin\AdminProductController;
use App\Http\Controllers\Admin\AdminProductExportController;
use App\Http\Controllers\Admin\AdminProductImportController;
use App\Http\Controllers\Admin\AdminProfileController;
use App\Http\Controllers\Admin\AdminRoleController;
use App\Http\Controllers\Admin\AdminSettingController;
use App\Http\Controllers\Admin\AdminSubscriptionController;
use App\Http\Controllers\Admin\AdminUserController;
use App\Http\Controllers\Admin\TwoFactorController;
use App\Support\Permissions as P;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Amministrazione
|--------------------------------------------------------------------------
|
| `admin` dice chi puo' entrare, `can:` dice cosa puo' fare una volta
| dentro. Ogni sezione dichiara qui il permesso che richiede: e' l'unico
| punto da guardare per sapere chi vede cosa.
|
| Regola costante: l'elenco chiede il permesso "vedere", tutto il resto
| chiede "gestire".
|
*/

/*
 * Secondo fattore: queste rotte stanno fuori dal controllo del codice,
 * altrimenti chi deve ancora inserirlo non potrebbe arrivarci.
 */
Route::middleware(['auth', 'admin'])
    ->prefix('amministrazione')
    ->name('admin.two-factor.')
    ->group(function () {
        Route::get('/verifica-codice', [TwoFactorController::class, 'challenge'])->name('challenge');
        Route::post('/verifica-codice', [TwoFactorController::class, 'verify'])->middleware('throttle:5,1')->name('verify');
        Route::get('/sicurezza', [TwoFactorController::class, 'show'])->name('show');
        Route::post('/sicurezza/attiva', [TwoFactorController::class, 'enable'])->middleware('throttle:10,1')->name('enable');
        Route::post('/sicurezza/disattiva', [TwoFactorController::class, 'disable'])->middleware('throttle:5,1')->name('disable');
    });

Route::middleware(['auth', 'admin', 'admin.2fa'])
    ->prefix('amministrazione')
    ->name('admin.')
    ->group(function () {
        Route::get('/', [AdminDashboardController::class, 'index'])
            ->middleware('can:'.P::DASHBOARD_VIEW)->name('dashboard');

        /* Statistiche visite -------------------------------------------- */

        Route::middleware('can:'.P::ANALYTICS_VIEW)->prefix('statistiche')->name('analytics.')->group(function () {
            Route::get('/', [AdminAnalyticsController::class, 'index'])->name('index');
            Route::get('/pagina', [AdminAnalyticsController::class, 'page'])->name('page');
            Route::get('/esporta/{type}', [AdminAnalyticsController::class, 'export'])
                ->whereIn('type', ['giorni', 'pagine', 'sorgenti'])->name('export');
        });

        /* Aziende ------------------------------------------------------- */

        Route::resource('aziende', AdminCompanyController::class)
            ->parameters(['aziende' => 'company'])->names('companies')
            ->only(['index'])->middleware('can:'.P::COMPANIES_VIEW);

        Route::middleware('can:'.P::COMPANIES_MANAGE)->group(function () {
            Route::post('/aziende/{company}/anteprima', [AdminCompanyController::class, 'preview'])->middleware('throttle:30,1')->name('companies.preview');
            Route::resource('aziende', AdminCompanyController::class)
                ->parameters(['aziende' => 'company'])->names('companies')
                ->except(['index']);
            Route::patch('/aziende/{company}/stato', [AdminCompanyController::class, 'toggleStatus'])
                ->name('companies.status');
            Route::patch('/aziende-in-blocco', [AdminCompanyController::class, 'bulk'])
                ->name('companies.bulk');
            Route::patch('/aziende/{company}/dominio', [AdminCompanyController::class, 'checkDomain'])
                ->name('companies.domain');
            Route::middleware('throttle:6,1')->group(function () {
                Route::post('/aziende/{company}/kmoney', [AdminCompanyController::class, 'pairKMoney'])
                    ->name('companies.kmoney.pair');
                Route::patch('/aziende/{company}/kmoney', [AdminCompanyController::class, 'checkKMoney'])
                    ->name('companies.kmoney.check');
            });

            Route::resource('categorie-aziende', AdminCompanyCategoryController::class)
                ->parameters(['categorie-aziende' => 'category'])->names('company_categories');
        });

        /* Abbonamenti --------------------------------------------------- */

        Route::get('/abbonamenti', [AdminSubscriptionController::class, 'index'])
            ->middleware('can:'.P::SUBSCRIPTIONS_VIEW)->name('subscriptions.index');

        Route::middleware('can:'.P::SUBSCRIPTIONS_MANAGE)->group(function () {
            Route::post('/abbonamenti', [AdminSubscriptionController::class, 'store'])
                ->name('subscriptions.store');
            Route::get('/abbonamenti/aziende', [AdminSubscriptionController::class, 'companies'])
                ->name('subscriptions.companies');
            Route::post('/abbonamenti/rinnovo-in-blocco', [AdminSubscriptionController::class, 'extend'])
                ->name('subscriptions.extend');
            Route::patch('/abbonamenti/{subscription}/promemoria', [AdminSubscriptionController::class, 'reminders'])
                ->name('subscriptions.reminders');
            Route::patch('/abbonamenti/{subscription}/conferma', [AdminSubscriptionController::class, 'confirm'])
                ->name('subscriptions.confirm');
            Route::patch('/abbonamenti/{subscription}/chiudi', [AdminSubscriptionController::class, 'cancel'])
                ->name('subscriptions.cancel');
        });

        /* Catalogo ------------------------------------------------------ */

        // Prima della scheda /prodotti/{product}: altrimenti "nuovo" verrebbe preso per un prodotto.
        Route::middleware('can:'.P::CATALOG_MANAGE)->group(function () {
            Route::get('/prodotti/nuovo', [AdminProductController::class, 'create'])->name('products.create');
            Route::post('/prodotti', [AdminProductController::class, 'store'])->name('products.store');

            // Import da CSV in formato WooCommerce (anche quello esportato da kmoney), su un'azienda a scelta.
            Route::get('/prodotti-importa', [AdminProductImportController::class, 'create'])->name('products.import');
            Route::post('/prodotti-importa/analizza', [AdminProductImportController::class, 'analyze'])
                ->middleware('throttle:20,1')->name('products.import.analyze');
            Route::post('/prodotti-importa/conferma', [AdminProductImportController::class, 'apply'])
                ->middleware('throttle:20,1')->name('products.import.apply');
        });

        Route::middleware('can:'.P::CATALOG_VIEW)->group(function () {
            // Export CSV in formato WooCommerce di un'azienda. Prima della scheda /prodotti/{product}.
            // Le aziende che contengono il testo, per i campi con ricerca (<x-company-picker>).
            Route::get('/prodotti-aziende', [AdminProductController::class, 'companySearch'])
                ->middleware('throttle:60,1')->name('products.companies');
            Route::get('/prodotti-esporta', [AdminProductExportController::class, 'export'])
                ->middleware('throttle:10,1')->name('products.export');

            Route::resource('prodotti', AdminProductController::class)
                ->parameters(['prodotti' => 'product'])->names('products')
                ->only(['index', 'show']);
            Route::resource('categorie-prodotti', AdminProductCategoryController::class)
                ->parameters(['categorie-prodotti' => 'category'])->names('product_categories')
                ->only(['index']);
            Route::resource('marche', AdminProductBrandController::class)
                ->parameters(['marche' => 'brand'])->names('brands')
                ->only(['index']);
        });

        Route::middleware('can:'.P::CATALOG_MANAGE)->group(function () {
            Route::resource('prodotti', AdminProductController::class)
                ->parameters(['prodotti' => 'product'])->names('products')
                ->only(['edit', 'update', 'destroy']);
            Route::patch('/prodotti/{product}/stato', [AdminProductController::class, 'toggleStatus'])
                ->name('products.status');
            Route::patch('/prodotti-kmoney', [AdminProductController::class, 'kmoney'])
                ->name('products.kmoney');
            Route::patch('/prodotti-in-blocco', [AdminProductController::class, 'bulk'])
                ->name('products.bulk');

            Route::resource('categorie-prodotti', AdminProductCategoryController::class)
                ->parameters(['categorie-prodotti' => 'category'])->names('product_categories')
                ->except(['index']);
            Route::resource('marche', AdminProductBrandController::class)
                ->parameters(['marche' => 'brand'])->names('brands')
                ->except(['index']);
            Route::patch('/marche-in-blocco', [AdminProductBrandController::class, 'bulk'])->name('brands.bulk');
        });

        /* Vendite ------------------------------------------------------- */

        // Prima della scheda /ordini/{order}: altrimenti "nuovo" verrebbe preso per un ordine.
        Route::middleware('can:'.P::ORDERS_MANAGE)->group(function () {
            Route::get('/ordini/nuovo', [AdminOrderController::class, 'create'])->name('orders.create');
            Route::post('/ordini', [AdminOrderController::class, 'store'])->name('orders.store');
            Route::get('/ordini/{order}/modifica', [AdminOrderController::class, 'edit'])->name('orders.edit');
            Route::put('/ordini/{order}', [AdminOrderController::class, 'update'])->name('orders.update');
        });

        Route::middleware('can:'.P::ORDERS_VIEW)->group(function () {
            Route::get('/ordini-esporta', [AdminOrderController::class, 'export'])->name('orders.export');
        });

        Route::resource('ordini', AdminOrderController::class)
            ->parameters(['ordini' => 'order'])->names('orders')
            ->only(['index', 'show'])->middleware('can:'.P::ORDERS_VIEW);

        Route::middleware('can:'.P::ORDERS_MANAGE)->group(function () {
            Route::delete('/ordini/{order}', [AdminOrderController::class, 'destroy'])->name('orders.destroy');
            Route::patch('/ordini-in-blocco', [AdminOrderController::class, 'bulk'])->name('orders.bulk');
            Route::patch('/ordini/{order}/stato', [AdminOrderController::class, 'updateStatus'])
                ->name('orders.status');
        });

        Route::get('/pagamenti', [AdminPaymentController::class, 'index'])
            ->middleware('can:'.P::PAYMENTS_VIEW)->name('payments.index');
        Route::delete('/pagamenti/{payment}', [AdminPaymentController::class, 'destroy'])
            ->middleware('can:'.P::PAYMENTS_MANAGE)->name('payments.destroy');
        Route::patch('/pagamenti-in-blocco', [AdminPaymentController::class, 'bulk'])
            ->middleware('can:'.P::PAYMENTS_MANAGE)->name('payments.bulk');

        Route::resource('piani', AdminPlanController::class)
            ->parameters(['piani' => 'plan'])->names('plans')
            ->middleware('can:'.P::PLANS_MANAGE);
        Route::patch('/piani-in-blocco', [AdminPlanController::class, 'bulk'])
            ->middleware('can:'.P::PLANS_MANAGE)->name('plans.bulk');

        /* Contenuti ----------------------------------------------------- */

        Route::middleware('can:'.P::CONTENT_MANAGE)->group(function () {
            Route::resource('domini', AdminDomainController::class)
                ->parameters(['domini' => 'domain'])->names('domains');
            Route::patch('/domini-in-blocco', [AdminDomainController::class, 'bulk'])->name('domains.bulk');
            Route::post('/domini-accendi-pronti', [AdminDomainController::class, 'activateReady'])->name('domains.activate_ready');
            // Categorie e luogo assegnati a molti domini insieme: anteprima prima di applicare.
            Route::get('/domini-categorie', [AdminDomainCategoryController::class, 'index'])->name('domains.categories');
            Route::get('/domini-categorie/suggerimenti', [AdminDomainCategoryController::class, 'suggest'])->name('domains.categories.suggest');
            Route::post('/domini-categorie/csv', [AdminDomainCategoryController::class, 'csv'])->name('domains.categories.csv');
            Route::post('/domini-categorie/esporta', [AdminDomainCategoryController::class, 'export'])->name('domains.categories.export');
            Route::post('/domini-categorie/applica', [AdminDomainCategoryController::class, 'apply'])->name('domains.categories.apply');
            Route::post('/domini-categorie/scelte', [AdminDomainCategoryController::class, 'chosen'])->name('domains.categories.chosen');
            // Il portafoglio dei nomi a dominio mostrato nella pagina pubblica /nomi-a-dominio.
            Route::get('/nomi-dominio/aggiungi', [AdminDomainNameController::class, 'import'])->name('domain_names.import');
            Route::post('/nomi-dominio/aggiungi', [AdminDomainNameController::class, 'storeImport'])->name('domain_names.import.store');
            Route::resource('nomi-dominio', AdminDomainNameController::class)
                ->parameters(['nomi-dominio' => 'domain_name'])->names('domain_names');
            Route::patch('/nomi-dominio-in-blocco', [AdminDomainNameController::class, 'bulk'])->name('domain_names.bulk');
            Route::get('/nomi-dominio-controllo', [AdminDomainNameController::class, 'pointCheck'])->name('domain_names.point_check');
            Route::post('/nomi-dominio-controllo', [AdminDomainNameController::class, 'pointConfirm'])->name('domain_names.point_confirm');
            Route::patch('/nomi-dominio/{domain_name}/proprieta', [AdminDomainNameController::class, 'checkOwnership'])->name('domain_names.ownership');
            Route::patch('/domini/{domain}/verifica', [AdminDomainController::class, 'check'])
                ->name('domains.check');
            // Server e pannello dell'hosting: cambiarli sposta tutti i domini, quindi servono le impostazioni.
            Route::middleware('can:'.P::SETTINGS_MANAGE)->group(function () {
                Route::get('/domini-server', [AdminDomainController::class, 'hosting'])->name('domains.hosting');
                Route::put('/domini-server', [AdminDomainController::class, 'updateHosting'])->name('domains.hosting.update');
                Route::patch('/domini-server/prova', [AdminDomainController::class, 'testHosting'])->name('domains.hosting.test');
            });
            // I testi delle pagine pubbliche /categorie/...: elenco delle pagine e modulo per scriverli.
            Route::get('/testi-pagine', [AdminCategoryLandingTextController::class, 'index'])->name('landing_texts.index');
            Route::get('/testi-pagine/modifica', [AdminCategoryLandingTextController::class, 'edit'])->name('landing_texts.edit');
            Route::put('/testi-pagine', [AdminCategoryLandingTextController::class, 'update'])->name('landing_texts.update');
            Route::delete('/testi-pagine', [AdminCategoryLandingTextController::class, 'destroy'])->name('landing_texts.destroy');
            Route::resource('pagine', AdminCmsPageController::class)
                ->parameters(['pagine' => 'page'])->names('cms');
            Route::patch('/pagine-in-blocco', [AdminCmsPageController::class, 'bulk'])->name('cms.bulk');
            Route::get('/menu', [AdminMenuController::class, 'edit'])->name('menus.edit');
            Route::put('/menu/{location}', [AdminMenuController::class, 'update'])->name('menus.update');
            Route::resource('banner', AdminAdvertisementController::class)
                ->parameters(['banner' => 'advertisement'])->names('advertisements');

            // La ricerca delle aziende e' la stessa di Abbonamenti.
            Route::get('/inserzionisti/aziende', [AdminSubscriptionController::class, 'companies'])
                ->name('advertisers.companies');
            Route::resource('inserzionisti', AdminAdvertiserController::class)
                ->parameters(['inserzionisti' => 'advertiser'])->names('advertisers');
        });

        /* Sistema ------------------------------------------------------- */

        Route::resource('utenti', AdminUserController::class)
            ->parameters(['utenti' => 'user'])->names('users')
            ->only(['index'])->middleware('can:'.P::USERS_VIEW);

        Route::middleware('can:'.P::USERS_MANAGE)->group(function () {
            Route::resource('utenti', AdminUserController::class)
                ->parameters(['utenti' => 'user'])->names('users')
                ->except(['index']);
            Route::patch('/utenti/{user}/stato', [AdminUserController::class, 'toggleStatus'])
                ->name('users.status');
            Route::patch('/utenti-in-blocco', [AdminUserController::class, 'bulk'])
                ->name('users.bulk');
        });

        Route::resource('ruoli', AdminRoleController::class)
            ->parameters(['ruoli' => 'role'])->names('roles')
            ->middleware('can:'.P::ROLES_MANAGE);

        Route::middleware('can:'.P::SETTINGS_MANAGE)->group(function () {
            Route::get('/impostazioni', [AdminSettingController::class, 'edit'])->name('settings.edit');
            Route::put('/impostazioni', [AdminSettingController::class, 'update'])->name('settings.update');
            Route::put('/impostazioni/pagamenti', [AdminSettingController::class, 'updatePayments'])
                ->name('settings.payments');
            Route::put('/impostazioni/posta', [AdminSettingController::class, 'updateMail'])
                ->name('settings.mail');
        });

        /* Il proprio profilo: nessun permesso, e' di chi ha fatto accesso. */

        Route::get('/profilo', [AdminProfileController::class, 'edit'])->name('profile.edit');
        Route::put('/profilo', [AdminProfileController::class, 'update'])->name('profile.update');
    });
