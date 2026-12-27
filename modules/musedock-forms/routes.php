<?php
use Screenart\Musedock\Route;
Route::get('/md-forms/form/{slug}','MuseDockForms\Controller@show');
Route::post('/md-forms/submit/{slug}','MuseDockForms\Controller@submit');
// Gestión dentro del panel del sitio; las direcciones antiguas redirigen.
if((int)(tenant_id()??0)>0){
    Route::get('/'.trim(admin_path(),'/').'/forms','MuseDockForms\Controller@admin')->middleware('auth');
    Route::post('/'.trim(admin_path(),'/').'/forms/save','MuseDockForms\Controller@save')->middleware('auth');
    Route::get('/'.trim(admin_path(),'/').'/forms/export/{id}','MuseDockForms\Controller@export')->middleware('auth');
    Route::get('/'.trim(admin_path(),'/').'/forms/{id}','MuseDockForms\Controller@detail')->middleware('auth');
    Route::get('/md-forms/manage','MuseDockForms\Controller@legacy')->middleware('auth');
    Route::get('/md-forms/manage/{id}','MuseDockForms\Controller@legacy')->middleware('auth');
}else{
    Route::get('/md-forms/manage','MuseDockForms\Controller@admin')->middleware('auth');
}

