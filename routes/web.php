<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return Auth::check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
})->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::livewire('onboarding', 'pages::onboarding')->name('onboarding');
});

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

    Route::livewire('rifas', 'pages::raffles.index')->name('raffles.index');
    Route::livewire('rifas/{raffle}', 'pages::raffles.show')->name('raffles.show');
    Route::livewire('mais', 'pages::more')->name('more');
});

require __DIR__.'/settings.php';
