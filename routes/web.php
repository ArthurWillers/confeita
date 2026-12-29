<?php

use App\Models\User;
use App\Support\AppVersion;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

Route::get('/sw-app.js', function () {
    return response()
        ->view('pwa.sw', ['cacheName' => AppVersion::cacheKey()])
        ->header('Content-Type', 'application/javascript; charset=utf-8')
        ->header('Cache-Control', 'no-cache, no-store, must-revalidate')
        ->header('Service-Worker-Allowed', '/');
})->name('pwa.sw');

Route::get('/', function () {
    if (User::query()->doesntExist()) {
        return redirect()->route('onboarding');
    }

    return Auth::check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
})->name('home');

Route::livewire('onboarding', 'pages::onboarding')->name('onboarding');

Route::middleware(['auth', 'verified', 'onboarded'])->group(function () {
    Route::livewire('inicio', 'pages::dashboard')->name('dashboard');

    Route::livewire('encomendas', 'pages::orders.index')->name('orders.index');
    Route::livewire('encomendas/nova', 'pages::orders.form')->name('orders.create');
    Route::livewire('encomendas/{order}', 'pages::orders.show')->name('orders.show');
    Route::livewire('encomendas/{order}/editar', 'pages::orders.form')->name('orders.edit');

    Route::livewire('clientes', 'pages::customers.index')->name('customers.index');
    Route::livewire('clientes/{customer}', 'pages::customers.show')->name('customers.show');

    Route::livewire('produtos', 'pages::products.index')->name('products.index');
    Route::livewire('produtos/novo', 'pages::products.form')->name('products.create');
    Route::livewire('produtos/{product}/editar', 'pages::products.form')->name('products.edit');
    Route::livewire('insumos', 'pages::ingredients.index')->name('ingredients.index');
    Route::livewire('compras', 'pages::purchases.index')->name('purchases.index');

    Route::livewire('rifas', 'pages::raffles.index')->name('raffles.index');
    Route::livewire('rifas/{raffle}', 'pages::raffles.show')->name('raffles.show');

    Route::livewire('cardapio', 'pages::menu.index')->name('menu.index');
    Route::get('cardapio/baixar', function () {
        abort_unless(Storage::disk('public')->exists('cardapio.pdf'), 404);

        return response()->file(
            Storage::disk('public')->path('cardapio.pdf'),
            ['Content-Disposition' => 'inline; filename="cardapio-confeita.pdf"'],
        );
    })->name('menu.download');

    Route::livewire('relatorios', 'pages::reports.index')->name('reports.index');
    Route::livewire('dados', 'pages::data.index')->name('data.index');
    Route::livewire('backup', 'pages::backup')->name('backup.index');
    Route::livewire('configuracoes/confeitaria', 'pages::settings.bakery')->name('bakery.settings');
    Route::livewire('mais', 'pages::more')->name('more');
});

require __DIR__.'/settings.php';
