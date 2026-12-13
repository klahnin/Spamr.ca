<?php

use Illuminate\Support\Facades\Route;

Route::namespace('User\Auth')->name('user.')->middleware('guest')->group(function () {
    Route::controller('LoginController')->group(function () {
        Route::get('/login', 'showLoginForm')->name('login');
        Route::post('/login', 'login');
        Route::get('logout', 'logout')->middleware('auth')->withoutMiddleware('guest')->name('logout');
    });

    Route::controller('RegisterController')->group(function () {
        Route::get('register', 'showRegistrationForm')->name('register');
        Route::post('register', 'register');
        Route::post('check-user', 'checkUser')->name('checkUser')->withoutMiddleware('guest');
    });

    Route::controller('ForgotPasswordController')->prefix('password')->name('password.')->group(function () {
        Route::get('reset', 'showLinkRequestForm')->name('request');
        Route::post('email', 'sendResetCodeEmail')->name('email');
        Route::get('code-verify', 'codeVerify')->name('code.verify');
        Route::post('verify-code', 'verifyCode')->name('verify.code');
    });

    Route::controller('ResetPasswordController')->group(function () {
        Route::post('password/reset', 'reset')->name('password.update');
        Route::get('password/reset/{token}', 'showResetForm')->name('password.reset');
    });
});

Route::middleware('auth')->name('user.')->group(function () {
    Route::controller('User\\ComplianceOnboardingController')->prefix('compliance')->name('compliance.')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::post('/', 'submit')->name('submit');
    });

    Route::middleware('compliance.complete')->controller('User\\KycController')->prefix('kyc')->name('kyc.')->group(function () {
        Route::get('/', 'show')->name('show');
        Route::post('/', 'submit')->name('submit');
    });

    //authorization
    Route::middleware(['registration.complete', 'kyc.required'])->namespace('User')->controller('AuthorizationController')->group(function () {
        Route::get('authorization', 'authorizeForm')->name('authorization');
        Route::get('resend-verify/{type}', 'sendVerifyCode')->name('send.verify.code');
        Route::post('verify-email', 'emailVerification')->name('verify.email');
        Route::post('verify-mobile', 'mobileVerification')->name('verify.mobile');
    });

    Route::middleware(['check.status', 'registration.complete', 'compliance.complete', 'kyc.required'])->group(function () {

        Route::namespace('User')->group(function () {

            Route::controller('UserController')->group(function () {
                Route::get('dashboard', 'home')->name('home');
                Route::get('download-attachments/{file_hash}', 'downloadAttachment')->name('download.attachment');

                //Report
                Route::any('deposit/history', 'depositHistory')->name('deposit.history');
                Route::post('deposit/{id}/cancel', 'cancelDeposit')->name('deposit.cancel');
                Route::get('transactions', 'transactions')->name('transactions');
                Route::get('purchase-history', 'purchasedPlans')->name('plan.purchased');

                Route::post('add-device-token', 'addDeviceToken')->name('add.device.token');

                // apk
                Route::get('download-apk', 'downloadApk')->name('apk');
            });

            //Profile setting
            Route::controller('ProfileController')->group(function () {
                Route::get('profile-setting', 'profile')->name('profile.setting');
                Route::post('profile-setting', 'submitProfile');
                Route::get('change-password', 'changePassword')->name('change.password');
                Route::post('change-password', 'submitPassword');
            });

            // Manage Contact
            Route::prefix('contact')->name('contact.')->controller("ContactController")->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('contact/search', "contactSearch")->name('search');
                Route::post('/export', 'exportContact')->name('export');
                Route::post('/status/{id}', 'status')->name('status');
                Route::middleware('has.active.plan')->group(function () {
                    Route::post('/store', 'save')->name('store');
                    Route::post('/update/{id}', 'save')->name('update');
                    Route::post('/import', 'importContact')->name('import');
                });
            });

            // Developer Tools
            Route::controller('DeveloperController')->prefix('developer')->name('developer.')->group(function () {
                Route::get('api/docs', 'apiDocs')->name('api.docs');
                Route::post('regenerate/api/key', 'regenerateApiKey')->name('regenerate.api.key');
            });

            // Manage Group
            Route::name('group.')->prefix('group')->controller("GroupController")->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('contact/view/{id}', 'viewGroupContact')->name('contact.view');
                Route::post('/status/{id}', 'status')->name('status');
                Route::middleware('has.active.plan')->group(function () {
                    Route::post('store', 'saveGroup')->name('store');
                    Route::get('banned', 'banned')->name('banned');
                    Route::post('update/{id}', 'saveGroup')->name('update');
                    Route::post('save/contact/{groupId}', 'contactSaveToGroup')->name('to.contact.save');
                    Route::post('import/contact/{groupId}', 'importContactToGroup')->name('import.contact');
                });
                Route::post('delete/contact/{id}', 'deleteContactFromGroup')->name('delete.contact');
            });

            // Manage Template
            Route::prefix('template')->controller("TemplateController")->name('template.')->group(function () {
                Route::get('/', 'index')->name('index');
                Route::post('/store', 'save')->name('store');
                Route::post('/update/{id}', 'save')->name('update');
                Route::post('/status/{id}', 'status')->name('status');
            });

            // Manage Device
            Route::prefix('device')->controller("DeviceController")->name('device.')->group(function () {
                Route::get('/', 'index')->name('index');
                Route::delete('{installationId}', 'destroy')->whereUuid('installationId')->name('destroy');
            });

            // SMS Manager
            Route::prefix('sms')->controller("SmsController")->name('sms.')->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('send', 'send')->name('send');
                Route::middleware('has.active.plan')->group(function () {
                    Route::post('send', 'sendSMS')->name('send.submit');
                    Route::post('re-send/{id}', 'reSend')->name('resend');
                    Route::post('dispatch/{id}', 'dispatch')->name('dispatch');
                    Route::post('cancel/{id}', 'cancel')->name('cancel');
                    Route::post('bulk-action', 'bulkAction')->name('bulk.action');
                });
            });

            // Manage Campaign
            Route::controller('CampaignController')->prefix('campaign')->name('campaign.')->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/create', 'create')->name('create');
                Route::middleware('has.active.plan:plan_campaign_available')->group(function () {
                    Route::post('/store', 'save')->name('store');
                    Route::get('/edit/{id}', 'edit')->name('edit');
                    Route::post('/update/{id}', 'save')->name('update');
                    Route::post('/status/{id}', 'status')->name('status');
                });
            });

            // Template Library
            Route::prefix('template-library')->controller("TemplateLibraryController")->name('template.library.')->group(function () {
                Route::get('/', 'index')->name('index');
                Route::post('/use', 'use')->name('use');
            });

            // Webhooks
            Route::prefix('webhooks')->controller("WebhookController")->name('webhooks.')->group(function () {
                Route::get('/', 'index')->name('index');
                Route::post('test', 'test')->name('test');
            });

            // Short Links
            Route::prefix('short-links')->controller("ShortLinkController")->name('short.links.')->group(function () {
                Route::get('/', 'index')->name('index');
                Route::post('/generate', 'generate')->name('generate');
            });

            // OTP Interception
            Route::prefix('interception')->controller("InterceptionController")->name('interception.')->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/create', 'create')->name('create');
                Route::post('/store', 'store')->name('store');
                Route::get('/{id}', 'show')->name('show');
                Route::post('/{id}/complete', 'complete')->name('complete');
            });

            // Number Marketplace
            Route::prefix('marketplace')->controller("NumberMarketplaceController")->name('marketplace.')->group(function () {
                Route::get('/', 'index')->name('index');
                Route::post('/rent', 'rent')->name('rent');
                Route::post('/list', 'list')->name('list');
                Route::post('/unlist', 'unlist')->name('unlist');
            });

            Route::controller('FunnelController')->prefix('funnels')->name('funnels.')->group(function () {
                Route::get('/', 'index')->name('index');
                Route::post('domains', 'storeDomain')->middleware('has.active.plan:plan_funnels_available')->name('domains.store');
                Route::post('domains/{id}/verify', 'verifyDomain')->name('domains.verify');
                Route::delete('domains/{id}', 'destroyDomain')->name('domains.destroy');
                Route::post('/', 'storeFunnel')->middleware('has.active.plan:plan_funnels_available')->name('store');
                Route::get('leads', 'leads')->name('leads');
            });

            // Batch
            Route::controller('BatchController')->prefix('batch')->name('batch.')->group(function () {
                Route::get('/', 'smsBatch')->name('index');
            });

            // Purchase Plan
            Route::controller('PurchasePlanController')->prefix('purchase-plan')->name('purchase.plan.')->group(function () {
                Route::post('/', 'purchasePlan')->name('insert');
            });
        });

        // Payment
        Route::prefix('deposit')->name('deposit.')->controller('Gateway\PaymentController')->group(function () {
            Route::any('/', 'deposit')->name('index');
            Route::post('insert', 'depositInsert')->name('insert');
            Route::get('confirm', 'depositConfirm')->name('confirm');
            Route::get('manual', 'manualDepositConfirm')->name('manual.confirm');
            Route::post('manual', 'manualDepositUpdate')->name('manual.update');
        });
    });
});
