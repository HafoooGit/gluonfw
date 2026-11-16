<?php
namespace App\Controllers;

use App\Core\Controller;
use App\Core\Response;

class GluonfwController extends Controller {
    public function index(): Response {
        return $this->view('gluonfw', [
            'current_route'  => $this->request->path(),
            'controller'     => static::class . '::index',
            'is_https'       => \App\Core\Request::isSecure(),
            'session_active' => session_status() === PHP_SESSION_ACTIVE,
        ], 'blank');
    }
}