<?php
use Screenart\Musedock\Route;
Route::get('/members/login','MuseDockMembers\Controller@login');
Route::post('/members/login','MuseDockMembers\Controller@authenticate');
Route::post('/members/logout','MuseDockMembers\Controller@logout');
Route::get('/members/account','MuseDockMembers\Controller@account');
Route::post('/members/account','MuseDockMembers\Controller@update');
Route::get('/members/register','MuseDockMembers\Controller@register');
Route::post('/members/register','MuseDockMembers\Controller@create');
Route::get('/members/directory','MuseDockMembers\Controller@directory');
Route::get('/members/reset','MuseDockMembers\Controller@reset');
Route::post('/members/reset','MuseDockMembers\Controller@requestReset');
Route::post('/members/reset-password','MuseDockMembers\Controller@resetPassword');
// Gestión dentro del panel del sitio; las direcciones antiguas redirigen.
if((int)(tenant_id()??0)>0){
    Route::get('/'.trim(admin_path(),'/').'/members','MuseDockMembers\Controller@admin')->middleware('auth');
    Route::get('/'.trim(admin_path(),'/').'/members/{id}','MuseDockMembers\Controller@detail')->middleware('auth');
    Route::get('/members/manage','MuseDockMembers\Controller@legacy')->middleware('auth');
    Route::get('/members/manage/{id}','MuseDockMembers\Controller@legacy')->middleware('auth');
}else{
    Route::get('/members/manage','MuseDockMembers\Controller@admin')->middleware('auth');
}
Route::post('/members/review/{id}','MuseDockMembers\Controller@review')->middleware('auth');

Route::get('/members/photo/{id}','MuseDockMembers\Controller@photo');
// Direcciones antiguas (/md-members/...): redirección permanente a /members/...
foreach(['login','register','account','reset','directory','manage'] as $__legacy)
    Route::get('/md-members/'.$__legacy,static function() use($__legacy){header('Location: /members/'.$__legacy,true,301);return '';});
