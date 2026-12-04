<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\ContactPhotoController;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Route;

Route::get('/', fn (): RedirectResponse => to_route('home'))->middleware('auth');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->name('login.store');
    Route::get('/register', [RegisteredUserController::class, 'create'])->name('register');
    Route::post('/register', [RegisteredUserController::class, 'store'])
        ->middleware('throttle:5,1')->name('register.store');
});

Route::middleware('auth')->group(function (): void {
    Route::view('/home', 'home')->name('home');
    Route::view('/tags', 'tags')->name('tags');
    Route::view('/transactions', 'transactions')->name('transactions');
    Route::view('/statistics', 'statistics')->name('statistics');
    Route::view('/contacts', 'contacts')->name('contacts');
    Route::get('/contacts/{contact}', [ContactController::class, 'show'])->name('contacts.show');
    Route::get('/contacts/{contact}/loans', [ContactController::class, 'loans'])->name('contacts.loans');
    Route::get('/contacts/{contact}/debts', [ContactController::class, 'debts'])->name('contacts.debts');
    Route::get('/contacts/{contact}/photo', ContactPhotoController::class)->name('contacts.photo');
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
});
