<?php

namespace Modules\InstagramGallery\Controllers\Superadmin;

/** Diseño de láminas desde el superadmin: cualquier medio (?site=). */
class CardDesignController extends \Modules\InstagramGallery\Controllers\Tenant\CardDesignController
{
    public function __construct()
    {
        parent::__construct();
        $this->basePath = 'musedock';
        $this->tenants = null;
    }

    // La comprobación de permisos tiene que leerse en cada acción (EnforcePermissionMiddleware)
    public function index()
    {
        $this->checkPermission('instagram.view');

        return parent::index();
    }

    public function save()
    {
        $this->checkPermission('instagram.edit');

        return parent::save();
    }

    public function preview()
    {
        $this->checkPermission('instagram.view');

        return parent::preview();
    }
}
