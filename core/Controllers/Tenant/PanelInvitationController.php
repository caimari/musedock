<?php
namespace Screenart\Musedock\Controllers\Tenant;

use Screenart\Musedock\Database;
use Screenart\Musedock\View;
use Screenart\Musedock\Security\SessionSecurity;
use Screenart\Musedock\Security\Content\Access;
use Screenart\Musedock\Services\Panel\PanelAccounts;

final class PanelInvitationController
{
    public function capture($token): never
    {
        SessionSecurity::startSession();header('Referrer-Policy: no-referrer');header('Cache-Control: private, no-store');
        if(!is_string($token)||!preg_match('/^[a-f0-9]{64}$/D',$token)) Access::deny(404);
        $_SESSION['panel_invitation']=['token'=>$token,'tenant'=>(int)tenant_id(),'expires'=>time()+1800];
        header('Location: '.admin_url('invitation'));exit;
    }
    public function form()
    {
        SessionSecurity::startSession();header('Cache-Control: private, no-store');header('Referrer-Policy: no-referrer');
        return View::renderTenantAdmin('auth.invitation',['title'=>__('panel.invitation.title')]);
    }
    public function accept(): never
    {
        SessionSecurity::startSession();Access::csrf();$pending=$_SESSION['panel_invitation']??[];
        if(($pending['tenant']??0)!==(int)tenant_id()||($pending['expires']??0)<time()) Access::deny(403);
        try {
            (new PanelAccounts(Database::connect()))->accept((int)tenant_id(),$pending['token'],$_POST['password']??null,$_POST['password_confirmation']??null);
            unset($_SESSION['panel_invitation']);flash('success',__('panel.invitation.accepted'));header('Location: '.admin_url('login'));exit;
        } catch(\InvalidArgumentException $e) { flash('error',__($e->getMessage()));header('Location: '.admin_url('invitation'));exit; }
    }
}
