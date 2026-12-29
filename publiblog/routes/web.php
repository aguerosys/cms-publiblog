<?php

use App\Http\Controllers\ActivityController;
use App\Http\Controllers\ArticleController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\TwoFactorController;
use App\Http\Controllers\BlogController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\DesignController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');

    Route::get('/two-factor', [TwoFactorController::class, 'show'])->name('two-factor.show');
    Route::post('/two-factor', [TwoFactorController::class, 'verify'])->name('two-factor.verify');
    Route::post('/two-factor/resend', [TwoFactorController::class, 'resend'])->name('two-factor.resend');
});

Route::post('/logout', [LoginController::class, 'destroy'])->middleware('auth')->name('logout');

Route::middleware('auth')->group(function () {
    Route::redirect('/', '/blogs');
    Route::get('activity', [ActivityController::class, 'index'])->name('activity.index');

    // Solo superadmin: alta y conexión de blogs, y gestión de usuarios. Va antes que blogs/{blog}.
    Route::middleware('superadmin')->group(function () {
        Route::resource('blogs', BlogController::class)->only(['create', 'store', 'edit', 'update']);
        Route::post('blogs/{blog}/test-connection', [BlogController::class, 'testConnection'])->name('blogs.test-connection');
        Route::post('blogs/{blog}/regenerate', [BlogController::class, 'regenerate'])->name('blogs.regenerate');
        Route::post('blogs/{blog}/verify', [BlogController::class, 'verify'])->name('blogs.verify');
        Route::post('blogs/{blog}/ssi/enable', [BlogController::class, 'enableSsi'])->name('blogs.ssi.enable');
        Route::post('blogs/{blog}/ssi/disable', [BlogController::class, 'disableSsi'])->name('blogs.ssi.disable');
        Route::post('blogs/{blog}/confirm-fingerprint', [BlogController::class, 'confirmFingerprint'])->name('blogs.confirm-fingerprint');

        // Constructor visual.
        Route::prefix('blogs/{blog}/design')->controller(DesignController::class)->group(function () {
            Route::get('/', 'edit')->name('design.edit');
            Route::put('/', 'update')->name('design.update');
            Route::post('preview', 'preview')->name('design.preview');
            Route::post('publish', 'publish')->name('design.publish');
            Route::post('restore', 'restore')->name('design.restore');
            Route::post('deactivate', 'deactivate')->name('design.deactivate');
            Route::post('import', 'import')->name('design.import');
            Route::post('media', 'upload')->name('design.media.store');
            Route::get('media/{name}', 'media')->name('design.media');
        });

        // Páginas del constructor (/blog/{dirección}/).
        Route::prefix('blogs/{blog}/pages')->scopeBindings()->controller(PageController::class)->group(function () {
            Route::get('/', 'index')->name('pages.index');
            Route::post('/', 'store')->name('pages.store');
            Route::get('{page}/edit', 'edit')->name('pages.edit');
            Route::put('{page}', 'update')->name('pages.update');
            Route::post('{page}/preview', 'preview')->name('pages.preview');
            Route::post('{page}/publish', 'publish')->name('pages.publish');
            Route::post('{page}/unpublish', 'unpublish')->name('pages.unpublish');
            Route::post('{page}/restore', 'restore')->name('pages.restore');
            Route::post('{page}/duplicate', 'duplicate')->name('pages.duplicate');
            Route::delete('{page}', 'destroy')->name('pages.destroy');
        });

        Route::resource('users', UserController::class)->except(['show']);
    });

    // Cada usuario ve solo sus blogs: el filtro global y las políticas hacen el resto.
    Route::resource('blogs', BlogController::class)->only(['index', 'show']);

    Route::prefix('blogs/{blog}')->scopeBindings()->group(function () {
        Route::get('articles', [ArticleController::class, 'index'])->name('articles.index');
        Route::post('articles', [ArticleController::class, 'store'])->name('articles.store');
        Route::post('articles/bulk', [ArticleController::class, 'bulk'])->name('articles.bulk');
        Route::get('articles/{article}/edit', [ArticleController::class, 'edit'])->name('articles.edit');
        Route::put('articles/{article}', [ArticleController::class, 'update'])->name('articles.update');
        Route::post('articles/{article}/retry', [ArticleController::class, 'retry'])->name('articles.retry');
        Route::delete('articles/{article}', [ArticleController::class, 'destroy'])->name('articles.destroy');

        Route::get('categories', [CategoryController::class, 'index'])->name('categories.index');
        Route::get('categories/create', [CategoryController::class, 'create'])->name('categories.create');
        Route::post('categories', [CategoryController::class, 'store'])->name('categories.store');
        Route::get('categories/{category}/edit', [CategoryController::class, 'edit'])->name('categories.edit');
        Route::put('categories/{category}', [CategoryController::class, 'update'])->name('categories.update');
        Route::delete('categories/{category}', [CategoryController::class, 'destroy'])->name('categories.destroy');

        Route::post('media', [MediaController::class, 'store'])->name('media.store');
        Route::get('media/{media}', [MediaController::class, 'show'])->name('media.show');
    });
});
